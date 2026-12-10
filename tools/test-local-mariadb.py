"""Run the native checkout suite on two fresh, disposable Woo instances."""
import argparse
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import sys
import time

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('source', type=Path, help='Sanitized local source from prepare-peers.py')
parser.add_argument('destination', type=Path, help='New directory outside the source and Git repository')
parser.add_argument('--php', default='php', help='Native PHP CLI with mysqli, DOM and mbstring')
parser.add_argument('--mariadb-base', type=Path, help='Optional prefix of an extracted MariaDB installation')
args = parser.parse_args()
repo = Path(__file__).resolve().parent.parent
destination = args.destination.resolve()
if repo in destination.parents or repo == destination or destination.exists():
    raise SystemExit('Choose a new test directory outside the Git repository.')
php = shutil.which(args.php)
if not php:
    raise SystemExit('Native PHP CLI is required.')
php = str(Path(php).resolve())


def binary(name, *paths):
    if args.mariadb_base:
        for folder in paths:
            candidate = args.mariadb_base.resolve() / folder / name
            if candidate.is_file():
                return str(candidate)
    match = shutil.which(name)
    if not match:
        raise SystemExit(f'Missing executable {name}.')
    return match


mariadbd = binary('mariadbd', 'sbin', 'bin')
mariadb = binary('mariadb', 'bin')
install = binary('mariadb-install-db', 'bin', 'scripts')
base = ['--basedir=' + str(args.mariadb_base.resolve())] if args.mariadb_base else []
destination.mkdir(mode=0o700, parents=True)
peer_root = destination / 'peers'
db_root = destination / 'db'
subprocess.run([sys.executable, repo / 'tools/prepare-peers.py', args.source.resolve(), peer_root], check=True)
subprocess.run([
    install, '--no-defaults', *base, '--datadir=' + str(db_root),
    '--auth-root-authentication-method=normal', '--skip-test-db', '--skip-name-resolve',
], check=True, stdout=subprocess.DEVNULL)
with socket.socket() as available_port:
    available_port.bind(('127.0.0.1', 0))
    port = available_port.getsockname()[1]
db_log = (destination / 'mariadb.log').open('w')
db = subprocess.Popen([
    mariadbd, '--no-defaults', *base, '--datadir=' + str(db_root), '--socket=',
    '--bind-address=127.0.0.1', '--port=' + str(port), '--pid-file=' + str(destination / 'mariadb.pid'),
    '--skip-name-resolve', '--innodb-buffer-pool-size=64M',
], stdout=db_log, stderr=subprocess.STDOUT)
client = [mariadb, '--no-defaults', '--protocol=TCP', '--host=127.0.0.1', f'--port={port}', '--user=root']
env = {**os.environ, 'BARBERLAND_NATIVE_PHP': php}
fault_directory = destination / 'faults'
fault_directory.mkdir(mode=0o700)
env['BARBERLAND_POC_FAULT_DIR'] = str(fault_directory)
try:
    deadline = time.monotonic() + 30
    while time.monotonic() < deadline and db.poll() is None:
        probe = subprocess.run(client + ['-e', 'SELECT 1'], capture_output=True)
        if probe.returncode == 0:
            break
        time.sleep(0.2)
    else:
        raise RuntimeError(f'MariaDB startup failed. See {db_log.name}.')

    config_path = peer_root / 'local-peers.json'
    peers = json.loads(config_path.read_text())
    for role, record in peers.items():
        name = f'barberland_{role}'
        password = secrets.token_hex(24)
        sql = (
            f'CREATE DATABASE {name} CHARACTER SET utf8mb4; '
            f"CREATE USER '{name}'@'127.0.0.1' IDENTIFIED BY '{password}'; "
            f"GRANT ALL ON {name}.* TO '{name}'@'127.0.0.1';"
        )
        subprocess.run(client, input=sql, text=True, check=True, stdout=subprocess.DEVNULL)
        site = Path(record['site'])
        wp_config = site / 'wp-config.php'
        source = wp_config.read_text()
        for key, value in {
            'DB_HOST': f'127.0.0.1:{port}', 'DB_NAME': name, 'DB_USER': name, 'DB_PASSWORD': password,
        }.items():
            pattern = rf"define\(\s*'{key}'\s*,\s*'[^']*'\s*\)"
            source, replacements = re.subn(pattern, f"define('{key}', '{value}')", source)
            if replacements != 1:
                raise RuntimeError(f'Unexpected sanitized source setting {key}.')
        wp_config.write_text(source)
        sqlite_drop_in = site / 'wp-content/db.php'
        if sqlite_drop_in.exists():
            sqlite_drop_in.rename(site / 'wp-content/db.php.sqlite-disabled')
        for phase in ['wordpress', 'commerce']:
            subprocess.run([php, repo / 'tools/install-native-peer.php', site, phase], check=True, env=env)
        shutil.copyfile(repo / 'tests/native-recovery-faults.php', site / 'wp-content/mu-plugins/102-recovery-faults.php')
    shutil.copyfile(repo / 'tests/native-stock-barrier.php', peer_root / 'supplier/wp-content/mu-plugins/100-stock-race.php')
    engines = subprocess.check_output(client + [
        '-N', '-e', "SELECT table_schema,engine FROM information_schema.tables "
        "WHERE table_schema IN ('barberland_hub','barberland_supplier') AND table_name LIKE '%wc_reserved_stock' ORDER BY table_schema",
    ], text=True).splitlines()
    if engines != ['barberland_hub\tInnoDB', 'barberland_supplier\tInnoDB']:
        raise RuntimeError(f'Unexpected Woo reservation storage engines: {engines}')
    print(json.dumps({'woocommerce_reservation_tables': engines}), flush=True)
    subprocess.run([
        sys.executable, repo / 'tests/classic-checkout.py', config_path, destination / 'results',
        '--race-barrier', destination / 'race-barrier',
    ], check=True, cwd=repo, env=env)
    # Catalogue availability clamps at zero, so verify the persisted quantity too.
    table = subprocess.check_output(client + ['-N', '-D', 'barberland_supplier', '-e', "SHOW TABLES LIKE '%postmeta'"], text=True).strip()
    if not re.fullmatch(r'[A-Za-z0-9_]+', table):
        raise RuntimeError('Expected one Woo product metadata table.')
    rows = subprocess.check_output(client + [
        '-N', '-D', 'barberland_supplier', '-e',
        f"SELECT sku.meta_value, stock.meta_value FROM `{table}` AS sku "
        f"JOIN `{table}` AS stock ON stock.post_id=sku.post_id AND stock.meta_key='_stock' "
        "WHERE sku.meta_key='_sku' AND sku.meta_value LIKE 'SOURCE-POC-%' ORDER BY sku.meta_value",
    ], text=True).splitlines()
    quantities = {sku: int(quantity) for sku, quantity in (row.split('\t') for row in rows)}
    if len(quantities) != 5 or any(quantity < 0 for quantity in quantities.values()):
        raise RuntimeError(f'Unexpected Woo source stock: {quantities}')
    print(json.dumps({'persisted_nonnegative_woo_stock': quantities}), flush=True)
    (destination / 'results/stock-on-hand.json').write_text(json.dumps(quantities, indent=2) + '\n')
finally:
    if db.poll() is None:
        db.terminate()
        try:
            db.wait(timeout=20)
        except subprocess.TimeoutExpired:
            db.kill()
            db.wait()
    db_log.close()
