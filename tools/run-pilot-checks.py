"""Run every pilot-candidate check on isolated local copies, build both ZIPs and write the report.

Usage: python tools/run-pilot-checks.py <work dir> --php <php binary> --mariadb-base <MariaDB root>
The work dir receives the public WordPress/WooCommerce source and the disposable test runs.
"""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
parser.add_argument('work', type=Path)
parser.add_argument('--php', required=True)
parser.add_argument('--mariadb-base', required=True)
args = parser.parse_args()
repo = Path(__file__).resolve().parent.parent
work = args.work.resolve()
work.mkdir(parents=True, exist_ok=True)
env = {**os.environ, 'BARBERLAND_NATIVE_PHP': args.php, 'PYTHONUTF8': '1'}


seen = {}


def last_json(command, key=None):
    """Run a check, stream its output and return its last JSON summary line."""
    print('$', ' '.join(map(str, command)), flush=True)
    process = subprocess.Popen(command, cwd=repo, env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                               text=True, encoding='utf-8', errors='replace')
    found = None
    for line in process.stdout:
        print(line, end='', flush=True)
        if line.startswith('{'):
            try:
                value = json.loads(line)
            except json.JSONDecodeError:
                continue
            if isinstance(value, dict) and 'wp' in value and 'woo' in value:
                seen.setdefault('stack', line.strip())
            if key is None or key in value:
                found = line.strip()
    if process.wait():
        raise SystemExit(f'Check failed: {command[1] if len(command) > 1 else command[0]}')
    if found is None:
        raise SystemExit(f'No summary from {command}')
    return found


node = shutil.which('node') or 'node'
domain = last_json([node, 'tools/run-php.mjs', 'tests/domain.php'], 'passed')
mygls = last_json([node, 'tools/run-php.mjs', 'tests/mygls-pilot.php'], 'passed')
for test in ['catalogue-contract', 'selected-catalogue', 'selected-transport', 'selected-admin', 'tracking-safety']:
    last_json([node, 'tools/run-php.mjs', 'tests/' + test + '.php'], 'passed')
last_json([sys.executable, 'tests/reproducible-build.py'], 'passed')
source = work / 'src'
if not (source / 'wp-config.php').is_file():
    subprocess.run([sys.executable, 'tools/prepare-public-source.py', source, '--cache', work / 'cache'], cwd=repo, check=True)
flags = ['--split-suppliers', '--invoice-boundary', '--erp-guard', '--cod-remittance', '--pilot-rc']
runs = {}
for mode in ['legacy', 'hpos']:
    target = work / mode
    if target.exists():
        shutil.rmtree(target)
    last_json([sys.executable, 'tools/test-local-mariadb.py', source, target, '--php', args.php,
               '--mariadb-base', args.mariadb_base, *flags, *(['--hpos'] if mode == 'hpos' else [])],
              'persisted_nonnegative_woo_stock')
    runs[mode] = target
for mode in ['legacy', 'hpos']:
    target = work / ('selected-' + mode)
    if target.exists():
        shutil.rmtree(target)
    last_json([sys.executable, 'tools/test-local-mariadb.py', source, target, '--php', args.php,
               '--mariadb-base', args.mariadb_base, '--split-suppliers', '--selected-catalogue',
               *(['--hpos'] if mode == 'hpos' else [])], 'selected_catalogue')
catalog = last_json([sys.executable, 'tools/test-catalog-bridge.py', runs['legacy'], '--php', args.php,
                     '--mariadb-base', args.mariadb_base], 'catalog_bridge')
subprocess.run([sys.executable, 'tools/build-plugins.py'], cwd=repo, check=True)
subprocess.run([sys.executable, 'tools/collect-report.py', '--legacy', runs['legacy'], '--hpos', runs['hpos'],
                '--selected-legacy', work / 'selected-legacy', '--selected-hpos', work / 'selected-hpos',
                '--domain', domain, '--mygls', mygls, '--catalog', catalog, '--stack', seen['stack']], cwd=repo, check=True)
