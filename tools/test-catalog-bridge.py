"""Test the catalogue bridge over HTTP on a disposable copy of a native Woo peer pair."""
import argparse
from contextlib import ExitStack
import json
import urllib.error
import urllib.request
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('source', help='Stopped native peer pair created by test-local-mariadb.py')
parser.add_argument('--php', required=True)
parser.add_argument('--mariadb-base', required=True)
args = parser.parse_args()
repo = Path(__file__).resolve().parents[1]
source = Path(args.source).resolve()
php = str(Path(args.php).resolve())
root = Path(args.mariadb_base).resolve()
subprocess.run([sys.executable, repo / 'tools/build-plugins.py'], check=True, stdout=subprocess.DEVNULL)
archive = max((repo / 'artifacts').glob('barberland-catalog-bridge-*.zip'), key=lambda p: p.stat().st_mtime)
key = secrets.token_hex(32)


def stop(process):
    if process.poll() is None:
        process.terminate()
        try:
            process.wait(timeout=15)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()


def probe_database(port, db):
    command = [root / 'bin/mariadb', '--no-defaults', '--protocol=TCP', '--host=127.0.0.1',
               f'--port={port}', '--user=root', '-e', 'SELECT 1']
    for _ in range(120):
        if subprocess.run(command, capture_output=True).returncode == 0:
            return
        if db.poll() is not None:
            break
        time.sleep(0.25)
    raise RuntimeError('Disposable MariaDB did not start.')


configs = {}
for role, port in [('hub', 9447), ('supplier', 9448)]:
    config = (source / 'peers' / role / 'wp-config.php').read_text()
    if "define('BARBERLAND_LOCAL_POC', true)" not in config or "define('WP_ENVIRONMENT_TYPE', 'local')" not in config:
        raise SystemExit('Only prepared local copies can be used.')
    if f"define('WP_HOME', 'http://127.0.0.1:{port}')" not in config:
        raise SystemExit('Unexpected test URL.')
    configs[role] = config

with tempfile.TemporaryDirectory(prefix='catalog-bridge-', dir=source.parent) as temp, ExitStack() as stack:
    temp = Path(temp)
    data = temp / 'db'
    shutil.copytree(source / 'db', data, ignore=shutil.ignore_patterns('*.pid', '*.sock'))
    with socket.socket() as available:
        available.bind(('127.0.0.1', 0))
        port = available.getsockname()[1]

    sites = {}
    for role, connection_role in [('hub', 'import'), ('supplier', 'export')]:
        site = sites[role] = temp / role
        shutil.copytree(source / 'peers' / role, site, copy_function=os.link,
                        ignore=shutil.ignore_patterns('wp-config.php', 'mu-plugins', 'uploads'))
        shutil.unpack_archive(archive, site / 'wp-content/plugins')
        mu = site / 'wp-content/mu-plugins'
        mu.mkdir()
        (mu / 'catalog-local.php').write_text("""<?php
add_filter('pre_option_active_plugins', static function () {
    return ['woocommerce/woocommerce.php', 'barberland-catalog-bridge/barberland-catalog-bridge.php'];
});
add_filter('pre_http_request', static function ($value, $options, $url) {
    return preg_match('~^http://127\\.0\\.0\\.1:9448/wp-json/barberland-catalog/v1/(?:stock|products(?:\\?product=1)?)$~D', $url)
        ? $value : new WP_Error('bl_catalog_test_offline');
}, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
""")
        cfg, count = re.subn(r"define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)", f"define('DB_HOST', '127.0.0.1:{port}')", configs[role])
        if count != 1:
            raise RuntimeError('Unexpected local database address.')
        cfg = cfg.replace("require_once ABSPATH . 'wp-settings.php';",
                          f"define('BARBERLAND_CATALOG_ROLE', '{connection_role}');\nrequire_once ABSPATH . 'wp-settings.php';")
        cfg = re.sub(r"define\(\s*'WP_DEBUG(?:_LOG|_DISPLAY)?'.*?;", '', cfg)
        cfg = cfg.replace("require_once ABSPATH . 'wp-settings.php';",
                          "define('WP_DEBUG', true);\ndefine('WP_DEBUG_LOG', false);\nrequire_once ABSPATH . 'wp-settings.php';")
        (site / 'wp-config.php').write_text(cfg)
        (site / 'wp-config.php').chmod(0o600)

    log = stack.enter_context((temp / 'database.log').open('w'))
    server_binary = next((root / folder / name for folder in ('sbin', 'bin') for name in ('mariadbd', 'mariadbd.exe')
                          if (root / folder / name).is_file()), None)
    if server_binary is None:
        raise SystemExit('MariaDB server binary not found.')
    db = subprocess.Popen([server_binary, '--no-defaults', f'--basedir={root}', f'--datadir={data}', '--socket=',
                           '--bind-address=127.0.0.1', f'--port={port}', f'--pid-file={temp / "mariadb.pid"}',
                           '--skip-name-resolve', '--innodb-buffer-pool-size=64M', '--innodb-flush-log-at-trx-commit=2'],
                          stdout=log, stderr=subprocess.STDOUT)
    stack.callback(stop, db)
    probe_database(port, db)
    environment = {**os.environ, 'BL_CATALOG_TEST_KEY': key}
    fixture = json.loads(subprocess.check_output([php, repo / 'tests/catalog-bridge.php', sites['supplier'], 'export'],
                                                env=environment, text=True))
    with socket.socket() as endpoint:
        endpoint.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        endpoint.bind(('127.0.0.1', 9448))
    supplier_log = stack.enter_context((temp / 'supplier.log').open('w'))
    server = subprocess.Popen([php, '-d', 'log_errors=1', '-S', '127.0.0.1:9448', '-t', sites['supplier'], repo / 'tools/native-router.php'],
                              stdout=supplier_log, stderr=subprocess.STDOUT)
    stack.callback(stop, server)
    for _ in range(50):
        if server.poll() is not None:
            raise RuntimeError('Disposable supplier HTTP server exited.')
        try:
            with socket.create_connection(('127.0.0.1', 9448), 0.1):
                break
        except OSError:
            time.sleep(0.1)
    else:
        raise RuntimeError('Disposable supplier did not start.')
    # The first WordPress boot of a fresh copy can exceed WordPress' 5 s HTTP timeout on Windows;
    # warm it up so the security checks below measure the response, not the cold start.
    try:
        urllib.request.build_opener(urllib.request.ProxyHandler({})).open('http://127.0.0.1:9448/wp-json/', timeout=120).read()
    except urllib.error.HTTPError:
        pass
    phases = {}
    for role, operation in [('hub', 'import'), ('supplier', 'update'), ('hub', 'refresh')]:
        result = subprocess.run([php, repo / 'tests/catalog-bridge.php', sites[role], operation],
                                env={**environment, 'BL_CATALOG_TEST_ITEMS': fixture['lines']},
                                stdout=subprocess.PIPE, text=True, encoding='utf-8')
        print(result.stdout, end='', flush=True)
        if result.returncode:
            print('\n'.join((temp / 'supplier.log').read_text().splitlines()[-20:]))
            result.check_returncode()
        lines = [json.loads(line) for line in result.stdout.splitlines() if line.startswith('{"passed"')]
        phases[operation] = lines[-1]['passed'] if lines else 0
    print(json.dumps({'catalog_bridge': {'passed': sum(phases.values()), 'phases': phases,
                                         'wordpress_peers': 2, 'production_requests': 0}}), flush=True)
