"""Package the local POC and the Barberland site pilot from repository sources."""
from pathlib import Path
import json
import re
from zipfile import ZipFile, ZIP_DEFLATED

root = Path(__file__).resolve().parents[1]
version = json.loads((root / 'package.json').read_text(encoding='utf-8'))['version']
output = root / 'artifacts'
output.mkdir(exist_ok=True)
for name in ['barberland-supplier', 'barberland-hub']:
    source = root / 'plugins' / name
    target = output / f'{name}-poc-{version}.zip'
    with ZipFile(target, 'w', compression=ZIP_DEFLATED) as archive:
        for path in sorted(source.rglob('*')):
            if path.is_file() and not path.is_symlink():
                archive.write(path, name + '/' + path.relative_to(source).as_posix())
    print(f'{target.name}: {target.stat().st_size} bytes')

pilot = 'barberland-site-pilot'
source = root / 'plugins' / pilot
version_header = (source / f'{pilot}.php').read_text(encoding='utf-8')
pilot_version = re.search(r'^ \* Version: (\d+\.\d+\.\d+)$', version_header, re.MULTILINE).group(1)
target = output / f'{pilot}-{pilot_version}.zip'
shared = {
    'Domain.php': 'barberland-supplier',
    'Repository.php': 'barberland-supplier',
    'Workflow.php': 'barberland-hub',
}
with ZipFile(target, 'w', compression=ZIP_DEFLATED) as archive:
    for path in sorted(source.rglob('*.php')):
        if path.is_file() and not path.is_symlink():
            archive.write(path, pilot + '/' + path.relative_to(source).as_posix())
    for filename, plugin in shared.items():
        text = (root / 'plugins' / plugin / 'includes' / filename).read_text(encoding='utf-8')
        text = text.replace('namespace Barberland\\Poc;', 'namespace Barberland\\SitePilot;', 1)
        text = text.replace('local_only()', 'pilot_site_allowed()')
        archive.writestr(f'{pilot}/includes/{filename}', text)
print(f'{target.name}: {target.stat().st_size} bytes')

bridge = 'barberland-catalog-bridge'
source = root / 'plugins' / bridge
header = (source / f'{bridge}.php').read_text(encoding='utf-8')
bridge_version = re.search(r'^ \* Version: (\d+\.\d+\.\d+)$', header, re.MULTILINE).group(1)
target = output / f'{bridge}-{bridge_version}.zip'
with ZipFile(target, 'w', compression=ZIP_DEFLATED) as archive:
    for path in sorted(source.rglob('*.php')):
        if path.is_file() and not path.is_symlink():
            archive.write(path, bridge + '/' + path.relative_to(source).as_posix())
print(f'{target.name}: {target.stat().st_size} bytes')
