"""Package the local POC and the Barberland site pilot from repository sources."""
from pathlib import Path
import json
import re
from zipfile import ZipFile, ZipInfo, ZIP_STORED

def add(archive, name, data):
    # No ambient timestamps, permissions or compressor version in the artifact.
    info = ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
    info.create_system = 3
    info.external_attr = 0o100644 << 16
    info.compress_type = ZIP_STORED
    archive.writestr(info, data)

def source_bytes(path):
    if path.suffix == '.php':
        return path.read_text(encoding='utf-8').encode('utf-8')
    return path.read_bytes()


root = Path(__file__).resolve().parents[1]
version = json.loads((root / 'package.json').read_text(encoding='utf-8'))['version']
output = root / 'artifacts'
output.mkdir(exist_ok=True)
for name in ['barberland-supplier', 'barberland-hub']:
    source = root / 'plugins' / name
    target = output / f'{name}-poc-{version}.zip'
    with ZipFile(target, 'w', compression=ZIP_STORED) as archive:
        for path in sorted(source.rglob('*')):
            if path.is_file() and not path.is_symlink():
                add(archive, name + '/' + path.relative_to(source).as_posix(), source_bytes(path))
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
with ZipFile(target, 'w', compression=ZIP_STORED) as archive:
    for path in sorted(source.rglob('*.php')):
        if path.is_file() and not path.is_symlink():
            add(archive, pilot + '/' + path.relative_to(source).as_posix(), source_bytes(path))
    for filename, plugin in shared.items():
        text = (root / 'plugins' / plugin / 'includes' / filename).read_text(encoding='utf-8')
        text = text.replace('namespace Barberland\\Poc;', 'namespace Barberland\\SitePilot;', 1)
        text = text.replace('local_only()', 'pilot_site_allowed()')
        add(archive, f'{pilot}/includes/{filename}', text.encode('utf-8'))
print(f'{target.name}: {target.stat().st_size} bytes')

bridge = 'barberland-catalog-bridge'
source = root / 'plugins' / bridge
header = (source / f'{bridge}.php').read_text(encoding='utf-8')
bridge_version = re.search(r'^ \* Version: (\d+\.\d+\.\d+)$', header, re.MULTILINE).group(1)
target = output / f'{bridge}-{bridge_version}.zip'
with ZipFile(target, 'w', compression=ZIP_STORED) as archive:
    for path in sorted(source.rglob('*.php')):
        if path.is_file() and not path.is_symlink():
            add(archive, bridge + '/' + path.relative_to(source).as_posix(), source_bytes(path))
print(f'{target.name}: {target.stat().st_size} bytes')
