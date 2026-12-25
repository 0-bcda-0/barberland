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
parser.add_argument('--serve', action='store_true', help='Open the disposable sites for manual testing')
parser.add_argument('--hpos', action='store_true', help='Use WooCommerce HPOS on both peers')
parser.add_argument('--erp-replay', action='store_true', help='Check a stale ERP write using synthetic Woo stock')
parser.add_argument('--erp-guard', action='store_true', help='Use real Woo REST requests to verify guarded ERP stock observations')
parser.add_argument('--cod-remittance', action='store_true', help='Validate a synthetic COD deposit across deliveries')
parser.add_argument('--invoice-boundary', action='store_true', help='Compare the buyer and supplier orders in the five-unit pilot')
parser.add_argument('--split-suppliers', action='store_true', help='Use a separate Woo database and HTTP endpoint per supplier')
parser.add_argument('--pilot-rc', action='store_true', help='Run the pilot candidate supplier desk, package cancellation and settlement flow')
parser.add_argument('--selected-catalogue', action='store_true', help='Test actual imported Woo products and variations on separate peers')
args = parser.parse_args()
if args.selected_catalogue and (not args.split_suppliers or args.serve):
    parser.error('Selected catalogue tests require --split-suppliers and automated mode.')
# Woo, PHP and the tests print Croatian text; keep every child Python in UTF-8 mode on Windows too.
os.environ['PYTHONUTF8'] = '1'
if args.erp_replay and args.erp_guard:
    parser.error('Use either --erp-replay for the unprotected baseline or --erp-guard.')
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
            for filename in (name, name + '.exe') if os.name == 'nt' else (name,):
                candidate = args.mariadb_base.resolve() / folder / filename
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
subprocess.run([sys.executable, repo / 'tools/prepare-peers.py', args.source.resolve(), peer_root, '--native',
                *(['--split-suppliers'] if args.split_suppliers else [])], check=True)
if os.name == 'nt':
    # The Windows mariadb-install-db has its own option set; root stays local and passwordless
    # because the server below listens only on loopback for this disposable run.
    install_command = [install, '--datadir=' + str(db_root), '--silent']
else:
    install_command = [
        install, '--no-defaults', *base, '--datadir=' + str(db_root),
        '--auth-root-authentication-method=normal', '--skip-test-db', '--skip-name-resolve',
    ]
subprocess.run(install_command, check=True, stdout=subprocess.DEVNULL)
with socket.socket() as available_port:
    available_port.bind(('127.0.0.1', 0))
    port = available_port.getsockname()[1]
db_log = (destination / 'mariadb.log').open('w')
db = subprocess.Popen([
    mariadbd, '--no-defaults', *base, '--datadir=' + str(db_root), '--socket=',
    '--bind-address=127.0.0.1', '--port=' + str(port), '--pid-file=' + str(destination / 'mariadb.pid'),
    '--skip-name-resolve', '--innodb-buffer-pool-size=64M',
    # Disposable data: keep InnoDB transactions and locks, skip the per-commit disk flush.
    '--innodb-flush-log-at-trx-commit=2',
], stdout=db_log, stderr=subprocess.STDOUT)
client = [mariadb, '--no-defaults', '--protocol=TCP', '--host=127.0.0.1', f'--port={port}', '--user=root']
env = {**os.environ, 'BARBERLAND_NATIVE_PHP': php, 'BARBERLAND_NATIVE_HPOS': '1' if args.hpos else '0'}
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
    rotated_supplier_key = secrets.token_hex(32) if args.selected_catalogue else None

    config_path = peer_root / 'local-peers.json'
    peers = json.loads(config_path.read_text())
    local_admin = {}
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
        marker = "require_once ABSPATH . 'wp-settings.php';"
        if source.count(marker) != 1:
            raise RuntimeError('Unexpected local WordPress bootstrap.')
        queue_settings = "define('BARBERLAND_POC_WP_QUEUE', true);\n"
        if args.selected_catalogue:
            queue_settings += "define('BARBERLAND_POC_SELECTED_CATALOGUE', true);\n"
            queue_settings += f"define('BARBERLAND_CATALOG_ROLE', '{'import' if role == 'hub' else 'export'}');\n"
            shutil.copytree(repo / 'plugins/barberland-catalog-bridge', site / 'wp-content/plugins/barberland-catalog-bridge')
            if role == 'hub':
                queue_settings += "define('BARBERLAND_POC_SUPPLIER_ORIGINS', ['mock-a'=>'http://127.0.0.1:9448','mock-b'=>'http://127.0.0.1:9449','mock-c'=>'http://127.0.0.1:9450']);\n"
            if role == 'supplier':
                previous = peers[role]['secret']
                queue_settings += (
                    "define('BARBERLAND_POC_INCOMING_KEYS', ["
                    f"'local-peer' => ['secret' => '{previous}', 'expires_at' => {int(time.time()) + 1800}], "
                    f"'rotated-a' => ['secret' => '{rotated_supplier_key}', 'expires_at' => null]]);\n"
                )
                env['BL_TEST_ROTATED_SUPPLIER_KEY'] = rotated_supplier_key

        if args.erp_guard and role == ('supplier_b' if args.split_suppliers else 'supplier'):
            queue_settings += "define('BARBERLAND_POC_ERP_SKU', 'POC-B-CLIPPER');\n"
        if role == 'hub':
            if args.split_suppliers:
                pairs = [f"'{supplier}' => '{peers[peer]['secret']}'" for supplier, peer in
                         [('mock-a', 'supplier'), ('mock-b', 'supplier_b'), ('mock-c', 'supplier_c')]]
                if rotated_supplier_key is not None:
                    pairs[0] = f"'mock-a' => ['key_id' => 'rotated-a', 'secret' => '{rotated_supplier_key}']"
                queue_settings += f"define('BARBERLAND_POC_SUPPLIER_KEYS', [{', '.join(pairs)}]);\n"
            else:
                queue_settings += f"define('BARBERLAND_POC_SUPPLIER_SECRET', '{peers['supplier']['secret']}');\n"
        wp_config.write_text(source.replace(marker, queue_settings + marker))
        wp_config.chmod(0o600)
        local_admin[role] = {'username': 'barberland_poc', 'password': secrets.token_urlsafe(24), 'url': record['url'] + '/wp-admin/'}
        peer_env = {**env, 'BARBERLAND_NATIVE_ADMIN_PASSWORD': local_admin[role]['password']}
        for phase in ['wordpress', 'commerce']:
            subprocess.run([php, repo / 'tools/install-native-peer.php', site, phase], check=True, env=peer_env)
        if not args.serve:
            shutil.copyfile(repo / 'tests/native-recovery-faults.php', site / 'wp-content/mu-plugins/102-recovery-faults.php')
    if not args.serve:
        shutil.copyfile(repo / 'tests/native-stock-barrier.php', peer_root / 'supplier/wp-content/mu-plugins/100-stock-race.php')
    engines = subprocess.check_output(client + [
        '-N', '-e', "SELECT table_schema,engine FROM information_schema.tables "
        "WHERE table_schema IN ('barberland_hub','barberland_supplier','barberland_supplier_b','barberland_supplier_c') "
        "AND table_type='BASE TABLE' AND engine <> 'InnoDB' ORDER BY table_schema",
    ], text=True).splitlines()
    if engines:
        raise RuntimeError(f'Unexpected Woo reservation storage engines: {engines}')
    print(json.dumps({'non_transactional_tables': engines}), flush=True)
    if args.serve:
        credentials = destination / 'local-admin.json'
        with os.fdopen(os.open(credentials, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600), 'w') as private:
            json.dump(local_admin, private, indent=2)
        print(f'Lokalne prijave: {credentials}', flush=True)
        launcher = subprocess.Popen(['node', 'tools/start-peers.mjs', config_path], cwd=repo, env=env)
        try:
            if launcher.wait() != 0:
                raise RuntimeError('Local WordPress launcher stopped.')
        except KeyboardInterrupt:
            launcher.terminate()
            launcher.wait(timeout=15)
        sys.exit(0)
    subprocess.run([
        sys.executable, repo / 'tests/classic-checkout.py', config_path, destination / 'results',
        '--race-barrier', destination / 'race-barrier',
        *(['--erp-replay'] if args.erp_replay else []),
        *(['--erp-guard'] if args.erp_guard else []),
        *(['--cod-remittance'] if args.cod_remittance else []),
        *(['--invoice-boundary'] if args.invoice_boundary else []),
        *(['--pilot-rc'] if args.pilot_rc else []),
        *(['--selected-catalogue'] if args.selected_catalogue else []),
    ], check=True, cwd=repo, env={**env, 'BARBERLAND_NATIVE_ADMIN_PASSWORD': local_admin['hub']['password'],
                                  'BARBERLAND_NATIVE_ADMIN_PASSWORDS': json.dumps({role: admin['password'] for role, admin in local_admin.items()})})
    if args.selected_catalogue:
        sys.exit(0)
    # Catalogue availability clamps at zero, so verify the persisted quantity too.
    quantities = {}
    for role in peers.keys() - {'hub'}:
        db_name = f'barberland_{role}'
        table = subprocess.check_output(client + ['-N', '-D', db_name, '-e', "SHOW TABLES LIKE '%postmeta'"], text=True).strip()
        if not re.fullmatch(r'[A-Za-z0-9_]+', table):
            raise RuntimeError('Expected one Woo product metadata table.')
        rows = subprocess.check_output(client + [
            '-N', '-D', db_name, '-e',
            f"SELECT sku.meta_value, stock.meta_value FROM `{table}` AS sku "
            f"JOIN `{table}` AS stock ON stock.post_id=sku.post_id AND stock.meta_key='_stock' "
            "WHERE sku.meta_key='_sku' AND sku.meta_value LIKE 'SOURCE-POC-%' ORDER BY sku.meta_value",
        ], text=True).splitlines()
        for row in rows:
            sku, quantity = row.split('\t')
            if sku in quantities:
                raise RuntimeError(f'Synthetic SKU exists at more than one supplier: {sku}')
            quantities[sku] = int(quantity)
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
