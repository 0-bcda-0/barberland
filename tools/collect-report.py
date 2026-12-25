"""Assemble reports/pilot-<version>.json from finished local runs, without private paths or secrets."""
import argparse
from datetime import datetime, timezone
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError
import hashlib
import json
from pathlib import Path
import platform

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--legacy', type=Path, required=True, help='Destination of the legacy-storage test run')
parser.add_argument('--hpos', type=Path, required=True, help='Destination of the HPOS test run')
parser.add_argument('--domain', required=True, help='JSON line printed by npm test')
parser.add_argument('--mygls', required=True, help='JSON line printed by npm run test:mygls')
parser.add_argument('--catalog', help='JSON summary printed by tools/test-catalog-bridge.py')
parser.add_argument('--selected-legacy', type=Path)
parser.add_argument('--selected-hpos', type=Path)
parser.add_argument('--stack', required=True, help='JSON line printed by tools/install-native-peer.php')
args = parser.parse_args()
repo = Path(__file__).resolve().parent.parent
version = json.loads((repo / 'package.json').read_text(encoding='utf-8'))['version']
artifacts = {}
for name in ['barberland-hub', 'barberland-supplier']:
    archive = repo / 'artifacts' / f'{name}-poc-{version}.zip'
    artifacts[archive.name] = {'bytes': archive.stat().st_size, 'sha256': hashlib.sha256(archive.read_bytes()).hexdigest()}
try:
    date = datetime.now(ZoneInfo('Europe/Zagreb')).date().isoformat()
except ZoneInfoNotFoundError:
    date = datetime.now(timezone.utc).date().isoformat()
report = {
    'date': date,
    'release_ready': False,
    'scope': 'disposable local Woo peers; technical and external gates remain',
    'hub_supplier_version': version,
    'host': platform.system(),
    'native_stack': {key: value for key, value in json.loads(args.stack).items() if key != 'hpos'},
    'artifacts': artifacts,
    'domain': json.loads(args.domain),
    'mygls_adapter': json.loads(args.mygls),
    'catalog_bridge': (lambda value: value.get('catalog_bridge', value))(json.loads(args.catalog)) if args.catalog else None,
    'native_end_to_end': {
        'legacy': json.loads((args.legacy / 'results/classic-checkout.json').read_text(encoding='utf-8')),
        'hpos': json.loads((args.hpos / 'results/classic-checkout.json').read_text(encoding='utf-8')),
    },
    'selected_catalogue_end_to_end': {
        mode: json.loads((path / 'results/selected-catalogue.json').read_text(encoding='utf-8'))
        for mode, path in [('legacy', args.selected_legacy), ('hpos', args.selected_hpos)] if path
    },
    'technical_pending': [
        'Production runtime and authenticated HTTPS partner profiles',
        'Actual order-label integration and confirmed withdrawal',
        'Selected catalogue shared-stock/ERP concurrency and larger catalogues/carts',
        'Versioned storage migration, scalability and operations',
    ],
    'external_pending': [
        'MyGLS: stvarna adresnica s Referencom klijenta na Hogarovu računu i povrat kroz SearchExport',
        'Stvarni izvještaj doznake i veza sa zbirnim bankovnim priljevom (O12)',
        'Stvarni profili partnera, katalog i HTTPS transport po partneru',
        'Povratni trošak, dan obračuna i dospijeće (O05, O10); računi u Synesisu',
    ],
    'production_requests': 0,
}
target = repo / 'reports' / f'pilot-{version}.json'
target.write_text(json.dumps(report, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')
print(target.name)
