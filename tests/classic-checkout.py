"""Exercise both local Woo guest checkouts, orders, releases and source stock."""
import argparse
import base64
from concurrent.futures import ThreadPoolExecutor
import os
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
parser.add_argument('--race-barrier', type=Path, help='Native MariaDB only, with the supplied test MU plugin')
parser.add_argument('--erp-replay', action='store_true', help='Model a stale absolute ERP write on one synthetic source SKU')
parser.add_argument('--invoice-boundary', action='store_true', help='Inspect the stored buyer order and two operational suborders')
args = parser.parse_args()
if (args.race_barrier or args.invoice_boundary) and not os.getenv('BARBERLAND_NATIVE_PHP'):
    raise SystemExit('The parallel checkout and invoice checks require native PHP and MariaDB.')
config = json.loads(args.config.read_text())
origins = {'hub': 'http://127.0.0.1:9447', 'supplier': 'http://127.0.0.1:9448'}
split = 'supplier_b' in config
if split:
    origins.update(supplier_b='http://127.0.0.1:9449', supplier_c='http://127.0.0.1:9450')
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
        if urllib.parse.urlsplit(newurl).netloc not in {urllib.parse.urlsplit(url).netloc for url in origins.values()}:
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


def api(role, endpoint, payload=None, *, signer=None):
    namespace = 'hub' if role == 'hub' else 'supplier'
    route = f'/barberland-{namespace}/v1/{endpoint}'
    body = json.dumps(payload).encode() if payload is not None else b''
    method = 'POST' if payload is not None else 'GET'
    stamp = str(int(time.time()))
    nonce = secrets.token_hex(16)
    canonical = '\n'.join([method, route, hashlib.sha256(body).hexdigest(), stamp, nonce, 'local-peer'])
    signature = hmac.new(config[signer or role]['secret'].encode(), canonical.encode(), hashlib.sha256).hexdigest()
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


def source_peer(supplier_id):
    return {'mock-b': 'supplier_b', 'mock-c': 'supplier_c'}.get(supplier_id, 'supplier') if split else 'supplier'


def source_item(sku):
    return api(source_peer('mock-' + sku.split('-')[1].lower()), 'catalog')['items'][sku]


def check_supplier_isolation():
    expected = {
        'mock-a': {'POC-A-WAX', 'POC-A-CLIPPER'},
        'mock-b': {'POC-B-BRUSH', 'POC-B-CLIPPER'},
        'mock-c': {'POC-C-DRYER'},
    }
    for supplier, skus in expected.items():
        snapshot = api(source_peer(supplier), 'catalog')
        check(snapshot['source_id'] == supplier and set(snapshot['items']) == skus, f'{supplier} exposes only its own Woo products')
    try:
        api('supplier_b', 'catalog', signer='supplier')
    except urllib.error.HTTPError as error:
        check(error.code == 401, 'Supplier A key cannot access supplier B')
    else:
        raise AssertionError('Supplier B accepted a different key.')
    try:
        api('supplier_b', 'reserve', {'reference': 'wrong-local-supplier', 'cart': {'POC-A-WAX': 1},
                                    'expected_costs': {'POC-A-WAX': 1190}})
    except urllib.error.HTTPError as error:
        check(error.code == 400, 'Supplier B rejects a reservation for a product owned by A')
    else:
        raise AssertionError('Supplier B accepted a product from A.')
    state = api('hub', 'jobs')
    stale = dict(state['source_revisions'])
    stale['mock-b'] -= 1
    stale['mock-a'] += 2
    try:
        api('hub', 'sync', {'source_id': 'local-supplier', 'revision': sum(stale.values()),
                           'source_revisions': stale, 'items': state['catalogue']})
    except urllib.error.HTTPError as error:
        check(error.code == 409, 'A fresher supplier cannot mask the stale revision of another supplier')
    else:
        raise AssertionError('Hub accepted a mixed stale snapshot.')


def wait_job(ref, status):
    def matching():
        job = api('hub', 'jobs/' + ref)
        if job['status'] == status:
            return job
        if status == 'committed' and job['status'] in ['cancelled', 'failed']:
            raise AssertionError('Unexpected checkout job status ' + job['status'])
        return None
    return until(matching)


def label_checks(job):
    reference = job['reference']
    packages = api('hub', 'shipments', {'reference': reference})
    check(len(packages) == 1 and sum(p['cod_minor'] for p in packages.values()) == 4100,
          'Consolidated shipment COD matches the Woo checkout')
    check(api('hub', 'shipments', {'reference': reference}) == packages, 'Preparing the same labels preserves parcel references')
    print_command = {'reference': reference, 'position': 4}
    pdf = base64.b64decode(api('hub', 'shipment-labels', print_command)['pdf_base64'], validate=True)
    check(pdf.startswith(b'%PDF-1.4') and b'SIMULACIJA - NE SLATI' in pdf, 'Printable PDF is explicitly marked as simulation')
    check(pdf == base64.b64decode(api('hub', 'shipment-labels', print_command)['pdf_base64']), 'Reprinting produces the same PDF and parcel number')
    (args.output / 'sample-local-label.pdf').write_bytes(pdf)


def inspect_order(role, order_id, *options):
    return json.loads(subprocess.check_output([
        os.environ['BARBERLAND_NATIVE_PHP'], repo / 'tests/pilot-order-snapshot.php',
        config[role]['site'], str(order_id), *options,
    ], text=True, timeout=30))


def invoice_rest_view(order_id, wax, brush):
    orders = inspect_order('hub', order_id, 'rest')
    check(orders['processing'] == [] and len(orders['on-hold']) == 1,
          'Woo REST processing excludes the confirmed Hub order and on-hold includes it')
    order, = orders['on-hold']
    check(order['id'] == order_id and order['status'] == 'on-hold'
          and order['total'] == '41.00' and order['shipping_total'] == '7.00',
          'Woo REST gives the original customer total and separately exposes the 7 EUR shipping charge')
    skus = sorted((item['sku'], item['quantity']) for item in order['line_items'])
    check(skus == sorted([(f'REMOTE-{wax}', 1), (f'REMOTE-{brush}', 1)]),
          'Woo REST exposes the Hub fixture SKUs, which will need Synesis article mapping')
    return {'status': order['status'], 'shipping': order['shipping_total'], 'total': order['total'],
            'sku_prefix': 'REMOTE-', 'excluded_by_processing_filter': True}


def invoice_boundary(projection):
    wax, brush = 'POC-A-WAX', 'POC-B-BRUSH'
    products = [projection[wax]['id']] * 3 + [projection[brush]['id']] * 2
    cart_client, _, fields = prepared('hub', products)
    result = buy('hub', cart_client, fields)
    check(result.get('result') == 'success', 'Five-unit checkout succeeds on the local Hub')
    job = wait_job('checkout-' + fields['bl_attempt'], 'committed')
    customer = inspect_order('hub', job['woo_order_id'])
    check(job['woo_order_id'] == result['order_id'] and customer['role'] == 'customer'
          and customer['reference'] == job['reference'] and customer['status'] == 'on-hold',
          'The original buyer checkout is the single customer record')
    check(customer['lines'] == {
        wax: {'quantity': 3, 'total_minor': 5100}, brush: {'quantity': 2, 'total_minor': 3400},
    } and customer['total_minor'] == 8500, 'Customer Woo order retains all five items at 85 EUR retail')
    check(customer['supplier_orders'] == job['supplier_orders'] and len(job['supplier_orders']) == 2,
          'One confirmed customer order points to two supplier Woo orders')
    supplier_totals = {}
    for supplier, sku, quantity, total in [('mock-a', wax, 3, 3570), ('mock-b', brush, 2, 2380)]:
        order = inspect_order(source_peer(supplier), job['supplier_orders'][supplier])
        check(order['role'] == 'supplier' and order['status'] == 'bl-poc'
              and order['reference'] == job['parts'][supplier]['reference'],
              'Supplier record retains its separate operational type and reference')
        check(order['total_minor'] == total and order['lines'] == {sku: {'quantity': quantity, 'total_minor': total}},
              'Supplier sees only its items at the synthetic purchase price')
        check(order['instruction']['mode'] == 'DIRECT_TO_CUSTOMER'
              and order['shipping']['address_1'] == 'Probna ulica 1'
              and order['shipping']['phone'] == '0910000000'
              and order['billing_company'] == 'Hogar — lokalni POC' and order['billing_email'] == '',
              'Direct supplier receives only the shipping contact, separate from Hogar billing')
        supplier_totals[supplier] = order['total_minor']
    parcels = api('hub', 'shipments', {'reference': job['reference']})
    check(len(parcels) == 2 and sorted(parcel['cod_minor'] for parcel in parcels.values()) == [3400, 5100]
          and sum(parcel['cod_minor'] for parcel in parcels.values()) == customer['total_minor'],
          'The two parcel CODs add up to the customer total, separately from internal amounts')
    api('hub', 'event', {'reference': job['reference'], 'event': 'cancelling'})
    wait_job(job['reference'], 'cancelled')
    return {
        'verified': 'Woo order records only',
        'buyer_total_minor': customer['total_minor'],
        'supplier_work_totals_minor': supplier_totals,
        'parcel_cod_minor': sorted(parcel['cod_minor'] for parcel in parcels.values()),
    }


def tracking_checks(reference):
    api('hub', 'jobs', {'reference': reference, 'cart': {'POC-A-WAX': 1, 'POC-B-BRUSH': 1, 'POC-C-DRYER': 1}})
    job = wait_job(reference, 'committed')
    parcels = api('hub', 'shipments', {'reference': reference})
    check(job['plan']['mode'] == 'hybrid' and len(parcels) == 2, 'The hybrid route prepares two independently tracked parcels')
    check(sum(p['cod_minor'] for p in parcels.values()) == job['plan']['total_minor'] == 13400,
          'Hybrid parcel COD adds to 134 EUR on the Hub order')
    result = api('hub', 'shipment-labels', {'reference': reference, 'position': 4})
    pdf = base64.b64decode(result['pdf_base64'], validate=True)
    check(b'/Count 2' in pdf, 'Starting two labels at A4 position four spans two sheets')
    (args.output / 'sample-hybrid-local-labels.pdf').write_bytes(pdf)
    package = next(iter(parcels))
    event = {'reference': reference, 'package': package, 'event_id': reference + '-handover', 'status': 'in_transit'}
    first = api('hub', 'shipment-event', event)
    check(first == api('hub', 'shipment-event', event), 'The same tracking event is idempotent')
    delivered = api('hub', 'shipment-event', {**event, 'event_id': reference + '-delivered', 'status': 'delivered'})
    check(delivered['status'] == 'delivered' and delivered['cod_minor'] == parcels[package]['cod_minor'], 'Tracking changes parcel status and preserves COD')
    check(api('hub', 'shipment-event', event)['status'] == 'delivered', 'Late retry cannot regress delivered tracking')
    try:
        api('hub', 'event', {'reference': reference, 'event': 'cancelling'})
    except urllib.error.HTTPError as error:
        check(error.code == 409, 'Whole-order cancellation is blocked after simulated handover')
    else:
        raise AssertionError('The coordinator could cancel a handed-over shipment.')


def replay_stale_erp_stock(reference):
    # The fixture hook takes a delta. Compute the delta from the current Woo
    # quantity so it models setting a known old absolute value on this SKU.
    sku = 'POC-B-CLIPPER'
    peer = source_peer('mock-b')

    def quantity():
        return api(peer, 'catalog')['items'][sku]['quantity']

    def adjust(suffix, delta):
        if delta:
            api(peer, 'fixture-adjust', {'reference': reference + suffix, 'sku': sku, 'delta': delta})

    initial = quantity()
    adjust('-seed', 1 - initial)
    until(lambda: api('hub', 'projection')['products'][sku]['quantity'] == 1)
    api('hub', 'jobs', {'reference': reference, 'cart': {sku: 1}})
    wait_job(reference, 'committed')
    check(quantity() == 0, 'Confirmed Barberland order consumes the only Woo unit')
    adjust('-stale-write', 1 - quantity())
    check(quantity() == 1, 'Simulated stale absolute ERP write makes the sold unit available again')
    until(lambda: api('hub', 'projection')['products'][sku]['quantity'] == 1)
    check(True, 'Hub copy would also advertise the stale unit without ERP-aware stock authority')
    adjust('-restore-db', -quantity())
    api('hub', 'event', {'reference': reference, 'event': 'cancelling'})
    wait_job(reference, 'cancelled')
    check(quantity() == 1, 'With the stale write undone, Woo cancellation restores only the test unit')
    adjust('-restore-seed', initial - quantity())
    check(quantity() == initial, 'ERP risk test restores this disposable fixture')
    return 'stale_absolute_value_makes_sold_unit_sellable'


def native_race(ref, product_id):
    api('supplier', 'fixture-adjust', {'reference': ref + '-race-last', 'sku': 'POC-A-CLIPPER', 'delta': 1})

    def last_unit():
        product = api('hub', 'projection')['products']['POC-A-CLIPPER']
        return product if product['quantity'] == 1 else None

    projection = until(last_unit)
    native, _, native_fields = prepared('supplier', [product_id])
    customer, _, hub_fields = prepared('hub', [projection['id']])
    args.race_barrier.write_text('')
    try:
        with ThreadPoolExecutor(max_workers=2) as pool:
            native_pending = pool.submit(buy, 'supplier', native, native_fields)
            hub_pending = pool.submit(buy, 'hub', customer, hub_fields)
            native_result = native_pending.result(timeout=45)
            hub_result = hub_pending.result(timeout=45)
        check(hub_result['result'] == 'success', 'Hub checkout entered sourcing while supplier checkout was active')
        hub_ref = 'checkout-' + hub_fields['bl_attempt']

        def finished():
            job = api('hub', 'jobs/' + hub_ref)
            return job if job['status'] in ['committed', 'cancelled'] else None

        job = until(finished)
        visits = {channel: pid for channel, pid in (line.split() for line in args.race_barrier.read_text().splitlines())}
        check(set(visits) == {'checkout', 'barberland-remote-poc'} and len(set(visits.values())) == 2,
              'Both channels reached the same Woo stock hold in separate PHP processes')
        won_native = native_result['result'] == 'success'
        check(won_native != (job['status'] == 'committed'),
              f"Exactly one checkout won the last MariaDB unit (native={native_result['result']}, hub={job['status']})")
        check(supplier_stock() == 0, 'No additional unit is sellable after the race')
        if won_native:
            response = customer.open(hub_result['redirect'], timeout=40)
            check('Kupnja nije potvrđena' in response.read().decode(), 'The lost Hub race shows a refusal without a Woo receipt')
        else:
            api('hub', 'event', {'reference': hub_ref, 'event': 'cancelling'})
            wait_job(hub_ref, 'cancelled')
            check(supplier_stock() == 1, 'Cancelling the winning Hub checkout releases exactly one unit')
        return 'supplier' if won_native else 'hub'
    finally:
        args.race_barrier.unlink(missing_ok=True)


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

    projection = until(lambda: api('hub', 'projection')['products'])
    source = {sku: source_item(sku) for sku in projection}
    sku = 'POC-A-CLIPPER'
    admin_paths = [line for line in log if 'Probna kupnja' in line]
    check(len(admin_paths) == len(origins), 'The launcher publishes only the prepared local storefront URLs')
    if split:
        check_supplier_isolation()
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
    fault_dir = os.getenv('BARBERLAND_POC_FAULT_DIR')
    if fault_dir:
        for role in ['hub', 'supplier', 'stock']:
            (Path(fault_dir) / (role + '.armed')).touch()
    result = buy('hub', client, fields)
    if result.get('result') != 'success':
        raise AssertionError('Hub checkout failed: ' + json.dumps(result, ensure_ascii=False))
    check('bl_checkout=' in result['redirect'] and 'order-received' not in result['redirect'], 'Checkout directs to availability check before order confirmation')
    job = wait_job('checkout-' + fields['bl_attempt'], 'committed')
    check(job['woo_order_id'] == result['order_id'] and job['plan']['total_minor'] == 4100 and len(job['supplier_orders']) == 2, 'Both suppliers commit and the original Woo customer order is used')
    if fault_dir:
        check(all((Path(fault_dir) / (role + '.armed.fired')).exists() for role in ['hub', 'supplier', 'stock']),
              'Both journals recovered after real Woo writes returned a failure')
        check(job['queue']['attempts'] >= 3 and not job['queue']['paused'],
              'Woo Action Scheduler retried the same job after both failures')
        check({supplier: part['woo_order_id'] for supplier, part in job['queue']['parts'].items()} == job['supplier_orders'],
              'The worker recorded the same Woo ID for every part it committed')
    if args.invoice_boundary:
        for supplier, supplier_order_id in job['supplier_orders'].items():
            order = inspect_order(source_peer(supplier), supplier_order_id)
            check(order['instruction']['mode'] == 'HOLD_FOR_BARBERLAND_PICKUP'
                  and order['instruction']['cod_minor'] == 0 and not any(order['shipping'].values()),
                  'A supplier preparing store pickup has neither customer contact nor COD')
    invoice_rest = invoice_rest_view(job['woo_order_id'], wax, brush) if args.invoice_boundary else None
    label_checks(job)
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
        check(source_item(item)['quantity'] == source[item]['quantity'] - 1, f'{item} source stock reduced once')
    nonce = Inputs.parse(receipt_html)['bl_cancel']
    cancel_url = result['redirect']
    try:
        client.open(cancel_url, urllib.parse.urlencode({'bl_cancel': 'bad'}).encode(), timeout=40)
    except urllib.error.HTTPError as error:
        check(error.code == 403, 'The same order key still requires a valid cancellation nonce')
    else:
        raise AssertionError('Cancellation accepted without a valid nonce')
    client.open(cancel_url, urllib.parse.urlencode({'bl_cancel': nonce}).encode(), timeout=40).close()
    cancelled = wait_job(job['reference'], 'cancelled')
    check(cancelled['cancelled_by_customer'] and 'Narudžba je otkazana' in client.open(cancel_url, timeout=40).read().decode(),
          'The guest cancels from the original Woo receipt and sees the result')
    check(all(source_item(item)['quantity'] == source[item]['quantity'] for item in (wax, brush)), 'Cancelling the Hub purchase restores only its own Woo source stock')
    check(supplier_stock() == 0, 'The independent native purchase remains deducted')
    voided = api('hub', 'jobs/' + job['reference'])['shipments']
    check(all(parcel['status'] == 'void' for parcel in voided.values()), 'Pre-handover cancellation voids its prepared label')
    race_winner = native_race(ref, source[sku]['product_id']) if args.race_barrier else None
    tracking_checks(ref + '-tracking')
    pilot = invoice_boundary(projection) if args.invoice_boundary else None
    erp_replay = replay_stale_erp_stock(ref + '-erp-replay') if args.erp_replay else None
    report = {'race_winner': race_winner, 'erp_replay': erp_replay, 'invoice_boundary': pilot, 'invoice_rest': invoice_rest, 'passed': checks, 'wordpress_checkout': 'classic guest checkout using loopback', 'wordpress_peers': len(origins), 'native_stock': True, 'hpos': os.getenv('BARBERLAND_NATIVE_HPOS') == '1', 'production_requests': 0}
    (args.output / 'classic-checkout.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report), flush=True)


process = subprocess.Popen(
    ['node', 'tools/start-peers.mjs', str(args.config.resolve())], cwd=repo,
    env={**os.environ, **({'BARBERLAND_STOCK_BARRIER': str(args.race_barrier.resolve())} if args.race_barrier else {})},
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
