"""Package only our two local POC plugins; never read a WordPress installation."""
from pathlib import Path
import json
from zipfile import ZipFile, ZIP_DEFLATED

root = Path(__file__).resolve().parents[1]
version = json.loads((root / 'package.json').read_text())['version']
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
