"""Exercise both local Woo guest checkouts, orders, releases and source stock."""
import argparse
import hashlib
import hmac
from html.parser import HTMLParser
import http.cookiejar
import json
from pathlib import Path
import queue
import re
import secrets
import subprocess
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser()
parser.add_argument('config', type=Path)
parser.add_argument('output', type=Path)
args = parser.parse_args()
config = json.loads(args.config.read_text())
origins = {'hub': 'http://127.0.0.1:9447', 'supplier': 'http://127.0.0.1:9448'}
if any(config[role]['url'] != url for role, url in origins.items()):
    raise SystemExit('Only prepared loopback peers are supported.')
repo = Path(__file__).resolve().parent.parent
args.output.mkdir(parents=True, exist_ok=True)
events = queue.Queue()
log = []
checks = 0


class Inputs(HTMLParser):
    def __init__(self):
        super().__init__()
        self.fields = {}

    def handle_starttag(self, tag, attributes):
        a = dict(attributes)
        if tag == 'input' and a.get('name'):
            self.fields[a['name']] = a.get('value', '')

    @classmethod
    def parse(cls, html):
        p = cls()
        p.feed(html)
        return p.fields


class LocalRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if urllib.parse.urlsplit(newurl).netloc not in ('127.0.0.1:9447', '127.0.0.1:9448'):
            raise RuntimeError('External redirect blocked')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def browser():
    return urllib.request.build_opener(
        urllib.request.ProxyHandler({}), LocalRedirect(),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
    )


def check(value, label):
    global checks
    if not value:
        raise AssertionError(label)
    checks += 1
    print(json.dumps({'check': label}, ensure_ascii=False), flush=True)


def api(role, endpoint, payload=None):
    route = f'/barberland-{role}/v1/{endpoint}'
    body = json.dumps(payload).encode() if payload is not None else b''
    method = 'POST' if payload is not None else 'GET'
    stamp = str(int(time.time()))
    nonce = secrets.token_hex(16)
    canonical = '\n'.join([method, route, hashlib.sha256(body).hexdigest(), stamp, nonce, 'local-peer'])
    signature = hmac.new(config[role]['secret'].encode(), canonical.encode(), hashlib.sha256).hexdigest()
    headers = {'Cookie': 'playground_auto_login_already_happened=1', 'Content-Type': 'application/json',
               'X-BL-Key-Id': 'local-peer', 'X-BL-Timestamp': stamp, 'X-BL-Nonce': nonce, 'X-BL-Signature': signature}
    request = urllib.request.Request(origins[role] + '/wp-json' + route, body if payload is not None else None, headers, method=method)
    return json.load(browser().open(request, timeout=40))


def until(fn, timeout=90):
    end = time.monotonic() + timeout
    while time.monotonic() < end:
        value = fn()
        if value:
            return value
        time.sleep(1)
    raise AssertionError('The expected checkout state was not reached')


def prepared(role, products):
    client = browser()
    origin = origins[role]
    shop_url = origin + '/?bl_demo_shop=1'
    for product_id in products:
        with client.open(shop_url + '&add-to-cart=' + str(product_id), timeout=40) as response:
            response.read()
    html = client.open(shop_url, timeout=40).read().decode()
    url = re.search(r'href="([^"]+)">Na blagajnu', html).group(1).replace('&amp;', '&')
    response = client.open(url, timeout=40)
    checkout = response.read().decode()
    fields = Inputs.parse(checkout)
    if 'woocommerce-process-checkout-nonce' not in fields:
        (args.output / (role + '-checkout.html')).write_text(checkout)
        raise AssertionError(f'{role} did not render the classic checkout form: {response.url}')
    return client, checkout, fields


def buy(role, client, fields):
    data = {
        'billing_first_name': 'Lokalni', 'billing_last_name': 'Tester',
        'billing_address_1': 'Probna ulica 1', 'billing_city': 'Zagreb',
        'billing_postcode': '10000', 'billing_country': 'HR', 'billing_state': 'HR-21',
        'billing_phone': '0910000000', 'billing_email': 'buyer@example.invalid',
        'payment_method': 'barberland_poc_cod' if role == 'hub' else 'cod',
        'woocommerce-process-checkout-nonce': fields['woocommerce-process-checkout-nonce'],
        'shipping_method[0]': 'barberland_poc', 'terms': '1',
    }
    for field in ('bl_offer', 'bl_attempt'):
        if field in fields:
            data[field] = fields[field]
    response = client.open(origins[role] + '/?wc-ajax=checkout', urllib.parse.urlencode(data).encode(), timeout=45)
    return json.load(response)


def reserve(reference):
    return api('supplier', 'reserve', {
        'reference': reference, 'cart': {'POC-A-CLIPPER': 1}, 'expected_costs': {'POC-A-CLIPPER': 7000},
    })


def supplier_stock():
    return api('supplier', 'catalog')['items']['POC-A-CLIPPER']['quantity']


def wait_job(ref, status):
    def matching():
        job = api('hub', 'jobs/' + ref)
        if job['status'] == status:
            return job
        if status == 'committed' and job['status'] in ['cancelled', 'failed', 'creating']:
            raise AssertionError('Unexpected checkout job status ' + job['status'])
        return None
    return until(matching)


def run():
    deadline = time.monotonic() + 80
    while time.monotonic() < deadline:
        try:
            if 'Automatski radnik je pokrenut' in events.get(timeout=1):
                break
        except queue.Empty:
            pass
    else:
        raise AssertionError('Local sites did not start')

    source = api('supplier', 'catalog')['items']
    projection = until(lambda: api('hub', 'projection')['products'])
    sku = 'POC-A-CLIPPER'
    admin_paths = [line for line in log if 'Probna kupnja' in line]
    check(len(admin_paths) == 2, 'The pair launcher publishes both local storefront URLs')
    ref = 'stock-test-' + secrets.token_hex(6)

    # Prepare a real guest cart before the source receives an external hold.
    api('supplier', 'fixture-adjust', {'reference': ref + '-stock', 'sku': sku, 'delta': 1 - source[sku]['quantity']})
    native, native_html, native_fields = prepared('supplier', [source[sku]['product_id']])
    check('buyer@example.invalid' not in native_html and 'Lokalna dobavljačeva kupnja' in native_html, 'Supplier guest sees native Woo COD')
    held = reserve(ref + '-hold')
    check(held['status'] == 'reserved' and supplier_stock() == 0, 'Barberland reservation holds the last Woo unit')
    blocked = buy('supplier', native, native_fields)
    check(blocked['result'] == 'failure', 'Native supplier checkout cannot sell Barberland’s reserved unit')
    api('supplier', 'cancel', {'reference': ref + '-hold'})
    check(supplier_stock() == 1, 'Cancelling an uncommitted reservation releases the native hold')

    native, _, native_fields = prepared('supplier', [source[sku]['product_id']])
    sale = buy('supplier', native, native_fields)
    check(sale['result'] == 'success' and 'order-received' in sale['redirect'], 'Native supplier guest actually buys the last unit through Woo')
    check(supplier_stock() == 0, 'The supplier’s native Woo checkout reduces source stock')
    try:
        reserve(ref + '-sold-out')
    except urllib.error.HTTPError as error:
        check(error.code == 409, 'Barberland cannot reserve a unit sold by native Woo checkout')
    else:
        raise AssertionError('Remote reservation oversold the source')
    until(lambda: api('hub', 'projection')['products'][sku]['quantity'] == 0)
    check(True, 'Hub storefront reflects the native supplier sale')

    wax, brush = 'POC-A-WAX', 'POC-B-BRUSH'
    client, html, fields = prepared('hub', [projection[wax]['id'], projection[brush]['id']])
    check('Objedinjena dostava' in html and '41.00' in html and '4–5' in html, 'Public Hub checkout previews COD 41 € and 4–5 business days')
    check('bl_offer' in fields and 'bl_attempt' in fields, 'Checkout carries a snapshot of the shown offer')
    rejected = buy('hub', client, dict(fields, bl_offer='0' * 64))
    check(rejected['result'] == 'failure', 'A different offer cannot be silently confirmed')
    result = buy('hub', client, fields)
    if result.get('result') != 'success':
        raise AssertionError('Hub checkout failed: ' + json.dumps(result, ensure_ascii=False))
    check('bl_checkout=' in result['redirect'] and 'order-received' not in result['redirect'], 'Checkout directs to availability check before order confirmation')
    job = wait_job('checkout-' + fields['bl_attempt'], 'committed')
    check(job['woo_order_id'] == result['order_id'] and job['plan']['total_minor'] == 4100 and len(job['supplier_orders']) == 2, 'Both suppliers commit and the original Woo customer order is used')
    receipt = client.open(result['redirect'], timeout=40)
    receipt_html = receipt.read().decode()
    check('order-received' in receipt.url and 'Isporuka i pouzeće po paketu' in receipt_html, 'Woo receipt appears after source confirmation and includes delivery plan')
    bad = result['redirect'].split('&key=')[0] + '&key=wrong'
    try:
        client.open(bad, timeout=40)
    except urllib.error.HTTPError as error:
        check(error.code == 404, 'Another visitor cannot open order status using only the order ID')
    else:
        raise AssertionError('Wrong order key accepted')
    for item in (wax, brush):
        check(api('supplier', 'catalog')['items'][item]['quantity'] == source[item]['quantity'] - 1, f'{item} source stock reduced once')
    api('hub', 'event', {'reference': job['reference'], 'event': 'cancelling'})
    wait_job(job['reference'], 'cancelled')
    check(all(api('supplier', 'catalog')['items'][item]['quantity'] == source[item]['quantity'] for item in (wax, brush)), 'Cancelling the Hub purchase restores only its own Woo source stock')
    check(supplier_stock() == 0, 'The independent native purchase remains deducted')
    report = {'passed': checks, 'wordpress_checkout': 'classic guest checkout on two local peers', 'native_stock': True, 'production_requests': 0}
    (args.output / 'classic-checkout.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report), flush=True)


process = subprocess.Popen(
    ['node', 'tools/start-peers.mjs', str(args.config.resolve())], cwd=repo,
    stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True,
)
def read_log():
    for line in process.stdout:
        log.append(line)
        events.put(line)

threading.Thread(target=read_log, daemon=True).start()
try:
    run()
except Exception:
    print(''.join(log[-30:]), flush=True)
    raise
finally:
    process.terminate()
    try:
        process.wait(timeout=15)
    except subprocess.TimeoutExpired:
        process.kill()
