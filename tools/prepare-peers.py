"""Prepare two isolated local copies. Reads only the explicit sanitized source directory."""
import argparse,json,re,secrets,shutil,sqlite3,os
from pathlib import Path
parser=argparse.ArgumentParser();parser.add_argument('source',type=Path);parser.add_argument('destination',type=Path);parser.add_argument('--native', action='store_true', help='Copy only the software for fresh local MariaDB peers')
parser.add_argument('--split-suppliers', action='store_true', help='Give each synthetic supplier its own local Woo site')
args=parser.parse_args()
if args.split_suppliers and not args.native:
 raise SystemExit('Separate suppliers require native Woo peers.')
source=args.source.resolve();dest=args.destination.resolve();repo=Path(__file__).resolve().parent.parent
config=(source/'wp-config.php').read_text(encoding='utf-8')
if not re.search(r"define\(\s*['\"]BARBERLAND_LOCAL_POC['\"]\s*,\s*true\s*\)",config) or not re.search(r"define\(\s*['\"]WP_ENVIRONMENT_TYPE['\"]\s*,\s*['\"]local['\"]",config):raise SystemExit('Refusing non-local source')
if "define('WP_HOME', 'http://127.0.0.1:9447')" not in config or "define('WP_SITEURL', 'http://127.0.0.1:9447')" not in config:raise SystemExit('Use the prepared 0.1.0 local source, not another configuration')
if any(p.is_symlink() for p in source.rglob('*')):raise SystemExit('Source must not contain symlinks outside the local copy')
if dest.exists():raise SystemExit('Destination already exists; choose an empty new directory')
if source==dest or source in dest.parents:raise SystemExit('Destination must be outside source')
dest.mkdir(parents=True);result={}
peers = [('hub', 9447, None), ('supplier', 9448, 'mock-a' if args.split_suppliers else None)]
if args.split_suppliers:
 peers.extend([('supplier_b', 9449, 'mock-b'), ('supplier_c', 9450, 'mock-c')])
for role,port,supplier_id in peers:
 target=dest/role
 if args.native:
  target.mkdir()
  for path in source.iterdir():
   if path.is_file() and (path.name == 'index.php' or re.fullmatch(r'wp-(?!config).*\.php', path.name)):
    shutil.copyfile(path, target/path.name)
  for directory in ['wp-admin', 'wp-includes', 'wp-content/plugins/woocommerce', 'wp-content/themes/twentytwentyfive']:
   shutil.copytree(source/directory, target/directory)
  (target/'wp-content/mu-plugins').mkdir()
 else:
  shutil.copytree(source,target,ignore=shutil.ignore_patterns('debug.log','*.sqlite-wal','*.sqlite-shm','.ht.sqlite.lock'))
  for db in (source/'wp-content/database').rglob('.ht.sqlite'):
   targetdb=target/db.relative_to(source)
   with sqlite3.connect('file:'+str(db)+'?mode=ro',uri=True) as original, sqlite3.connect(targetdb) as copied:original.backup(copied)
 secret=secrets.token_hex(32)
 newconfig=re.sub(r'http://127\.0\.0\.1:9447',f'http://127.0.0.1:{port}',config)
 wp_role = 'hub' if role == 'hub' else 'supplier'
 newconfig=newconfig.replace("define('BARBERLAND_LOCAL_POC', true);",f"define('BARBERLAND_LOCAL_POC', true);\ndefine('BARBERLAND_POC_ROLE', '{wp_role}');\ndefine('BARBERLAND_POC_SHARED_SECRET', '{secret}');")
 if supplier_id:
  newconfig = newconfig.replace("require_once ABSPATH . 'wp-settings.php';",
      f"define('BARBERLAND_POC_SUPPLIER_ID', '{supplier_id}');\nrequire_once ABSPATH . 'wp-settings.php';")
 (target/'wp-config.php').write_text(newconfig);os.chmod(target/'wp-config.php',0o600)
 for name in ['barberland-supplier','barberland-hub']:
  shutil.rmtree(target/'wp-content/plugins'/name,ignore_errors=True);shutil.copytree(repo/'plugins'/name,target/'wp-content/plugins'/name)
 shutil.copyfile(repo/'tools/local-isolation.php',target/'wp-content/mu-plugins/000-barberland-isolation.php')
 result[role]={'url':f'http://127.0.0.1:{port}','secret':secret,'site':str(target)}
file=dest/'local-peers.json';file.write_text(json.dumps(result,indent=2));os.chmod(file,0o600)
print(json.dumps({'prepared':list(result),'private_config':str(file),'source_modified':False}))
