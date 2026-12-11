"""Build a sanitized local source from public WordPress and WooCommerce releases.

The result replaces the private 9.12 ZIP for native test peers: tools/prepare-peers.py
--native copies only WordPress core, WooCommerce and Twenty Twenty-Five from it, so a
public distribution with the same versions as the Barberland inventory is enough.
No Barberland content, customer data or production configuration is involved.
"""
import argparse
import hashlib
from pathlib import Path
import secrets
import shutil
import urllib.request
from zipfile import ZipFile

RELEASES = {
    'wordpress': ('https://wordpress.org/wordpress-7.1.5.zip',
                  'cd44160a3fcce179fe170331132fcfc05e84e2f9284e2aad38df2aea6edaeab1'),
    'woocommerce': ('https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip',
                    '1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09'),
}

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('destination', type=Path, help='New directory outside the Git repository')
parser.add_argument('--cache', type=Path, help='Directory with already downloaded release ZIPs')
args = parser.parse_args()
repo = Path(__file__).resolve().parent.parent
destination = args.destination.resolve()
if destination.exists() or repo == destination or repo in destination.parents:
    raise SystemExit('Choose a new directory outside the Git repository.')
cache = (args.cache or destination.parent / 'barberland-public-cache').resolve()
cache.mkdir(parents=True, exist_ok=True)


def fetch(name):
    url, digest = RELEASES[name]
    archive = cache / url.rsplit('/', 1)[1]
    if not archive.is_file():
        request = urllib.request.Request(url, headers={'User-Agent': 'barberland-local-poc'})
        with urllib.request.urlopen(request, timeout=120) as response, archive.open('wb') as target:
            shutil.copyfileobj(response, target)
    actual = hashlib.sha256(archive.read_bytes()).hexdigest()
    if actual != digest:
        archive.unlink()
        raise SystemExit(f'{archive.name}: unexpected SHA-256 {actual}')
    return archive


def extract(archive, target, strip):
    with ZipFile(archive) as bundle:
        for member in bundle.infolist():
            name = member.filename
            if not name.startswith(strip + '/') or '..' in Path(name).parts:
                continue
            path = target / name[len(strip) + 1:]
            if member.is_dir():
                path.mkdir(parents=True, exist_ok=True)
            else:
                path.parent.mkdir(parents=True, exist_ok=True)
                with bundle.open(member) as source, path.open('wb') as copy:
                    shutil.copyfileobj(source, copy)


destination.mkdir(parents=True)
extract(fetch('wordpress'), destination, 'wordpress')
extract(fetch('woocommerce'), destination / 'wp-content/plugins/woocommerce', 'woocommerce')
if not (destination / 'wp-content/themes/twentytwentyfive/style.css').is_file():
    raise SystemExit('WordPress release is missing Twenty Twenty-Five.')
salts = '\n'.join(
    f"define('{key}', '{secrets.token_hex(32)}');" for key in [
        'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
        'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
    ])
(destination / 'wp-config.php').write_text(f"""<?php
/* Sanitized public source for disposable Barberland test peers. Never deploy. */
define('DB_NAME', 'barberland_local');
define('DB_USER', 'barberland_local');
define('DB_PASSWORD', 'replaced-per-peer');
define('DB_HOST', '127.0.0.1:3306');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
{salts}
$table_prefix = 'wp_';
define('WP_DEBUG', false);
define('BARBERLAND_LOCAL_POC', true);
define('WP_ENVIRONMENT_TYPE', 'local');
define('WP_HOME', 'http://127.0.0.1:9447');
define('WP_SITEURL', 'http://127.0.0.1:9447');
define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);
define('DISALLOW_FILE_MODS', true);
if (!defined('ABSPATH')) {{
    define('ABSPATH', __DIR__ . '/');
}}
require_once ABSPATH . 'wp-settings.php';
""")
print(f'{{"source": "{destination.as_posix()}", "wordpress": "7.1.5", "woocommerce": "11.3.1"}}')
