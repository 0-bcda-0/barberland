"""Rebuilding identical input after filesystem timestamp changes must yield identical archives."""
import hashlib
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import os

repo = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as work:
    root = Path(work)
    shutil.copytree(repo / 'plugins', root / 'plugins')
    shutil.copytree(repo / 'tools', root / 'tools')
    shutil.copy2(repo / 'package.json', root / 'package.json')
    def build():
        subprocess.run([sys.executable, root / 'tools/build-plugins.py'], check=True, stdout=subprocess.DEVNULL)
        return {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in (root / 'artifacts').glob('*.zip')}
    first = build()
    for path in (root / 'plugins').rglob('*'):
        if path.is_file():
            os.utime(path, (1700000000, 1700000000))
            path.chmod(0o600)
    second = build()
    if len(first) != 4 or first != second:
        raise AssertionError('Identical contents produced different packages')
    print('{"passed": 4, "scope": "reproducible plugin packages"}')
