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
parser.add_argument('--erp-guard', action='store_true', help='Exercise Woo REST stock reconciliation on a synthetic product')
parser.add_argument('--cod-remittance', action='store_true', help='Exercise financial reconciliation separately from package tracking')
parser.add_argument('--invoice-boundary', action='store_true', help='Inspect the stored buyer order and two operational suborders')
parser.add_argument('--pilot-rc', action='store_true', help='Supplier label desk, handover lock, package cancellation and monthly statement')
parser.add_argument('--selected-catalogue', action='store_true')
args = parser.parse_args()
if (args.race_barrier or args.invoice_boundary or args.erp_guard or args.pilot_rc) and not os.getenv('BARBERLAND_NATIVE_PHP'):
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


class Forms(HTMLParser):
    """Form ownership as an HTML5 browser builds it.

    A <form> start tag inside an open form is dropped, and the next </form> closes the outer form.
    Controls belong to the form named by their form attribute, otherwise to the open form.
    """

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.forms, self.controls, self.open, self.select, self.button = [], [], None, None, None

    def handle_starttag(self, tag, attributes):
        a = {key: value if value is not None else '' for key, value in attributes}
        if tag == 'form':
            if self.open is None:
                self.open = {'attrs': a, 'index': len(self.forms)}
                self.forms.append(self.open)
            return
        if tag in ('input', 'select', 'textarea', 'button'):
            control = {'tag': tag, 'attrs': a, 'owner': self.open, 'text': '', 'options': []}
            self.controls.append(control)
            if tag == 'select':
                self.select = control
            if tag in ('button', 'textarea'):
                self.button = control
        elif tag == 'option' and self.select is not None:
            self.select['options'].append(a)

    def handle_endtag(self, tag):
        if tag == 'form':
            self.open = None
        elif tag == 'select':
            self.select = None
        elif tag in ('button', 'textarea'):
            self.button = None

    def handle_data(self, data):
        if self.button is not None:
            self.button['text'] += data

    def owner(self, control):
        name = control['attrs'].get('form')
        if name is not None:
            return next((form for form in self.forms if form['attrs'].get('id') == name), None)
        return control['owner']

    def submission(self, clicked):
        form = self.owner(clicked)
        if form is None:
            raise AssertionError('The button belongs to no form')
        fields = []
        for control in self.controls:
            a = control['attrs']
            if self.owner(control) is not form or not a.get('name') or 'disabled' in a:
                continue
            kind = a.get('type', 'submit' if control['tag'] == 'button' else 'text').lower()
            if control['tag'] == 'button' or kind in ('submit', 'image', 'reset'):
                if control is clicked:
                    fields.append((a['name'], a.get('value', '')))
                continue
            if kind in ('checkbox', 'radio') and 'checked' not in a or kind == 'file':
                continue
            if control['tag'] == 'select':
                options = control['options']
                chosen = next((o for o in options if 'selected' in o), options[0] if options else None)
                if chosen is not None:
                    fields.append((a['name'], chosen.get('value', '')))
            elif control['tag'] == 'textarea':
                fields.append((a['name'], control['text']))
            else:
                fields.append((a['name'], a.get('value', '')))
        return form, fields

    def click(self, session, page_url, text, **overrides):
        """Submit the form a browser would submit when the button with this text is clicked."""
        clicked = next(c for c in self.controls if c['tag'] in ('button', 'input')
                       and (c['text'].strip() == text or c['attrs'].get('value') == text
                            or text.startswith('name=') and c['attrs'].get('name') == text[5:]))
        form, fields = self.submission(clicked)
        fields = [(k, overrides.pop(k)) if k in overrides else (k, v) for k, v in fields] + list(overrides.items())
        action = urllib.parse.urljoin(page_url, form['attrs'].get('action') or page_url)
        return session.open(urllib.request.Request(action, urllib.parse.urlencode(fields).encode(), method='POST'), timeout=60)

    @classmethod
    def parse(cls, html):
        p = cls()
        p.feed(html)
        p.close()
        return p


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


def api(role, endpoint, payload=None, *, signer=None, key_id='local-peer', signing_key=None, nonce=None):
    namespace = 'hub' if role == 'hub' else 'supplier'
    route = f'/barberland-{namespace}/v1/{endpoint}'
    body = json.dumps(payload).encode() if payload is not None else b''
    method = 'POST' if payload is not None else 'GET'
    stamp = str(int(time.time()))
    nonce = nonce or secrets.token_hex(16)
    canonical = '\n'.join([method, route, hashlib.sha256(body).hexdigest(), stamp, nonce, key_id])
    secret = signing_key or config[signer or role]['secret']
    signature = hmac.new(secret.encode(), canonical.encode(), hashlib.sha256).hexdigest()
    headers = {'Cookie': 'playground_auto_login_already_happened=1', 'Content-Type': 'application/json',
               'X-BL-Key-Id': key_id, 'X-BL-Timestamp': stamp, 'X-BL-Nonce': nonce, 'X-BL-Signature': signature}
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
    ], text=True, encoding='utf-8', timeout=30))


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


def desk(supplier, action, order_id, *extra):
    return json.loads(subprocess.check_output([
        os.environ['BARBERLAND_NATIVE_PHP'], repo / 'tests/supplier-desk.php',
        config[source_peer(supplier)]['site'], action, str(order_id), *map(str, extra),
    ], text=True, encoding='utf-8', timeout=30))


def refused(fn, status, message, *, reason=None):
    try:
        fn()
    except urllib.error.HTTPError as error:
        check(error.code == status, message)
        if reason is not None:
            check(json.load(error)['data']['reason'] == reason, message + ' exposes the structured reason')
    else:
        raise AssertionError(message)


def pilot_candidate(projection):
    """Two direct suppliers: labels on the supplier desk, one package cancelled, the other handed over and settled."""
    clipper, dryer = 'POC-B-CLIPPER', 'POC-C-DRYER'
    before = {sku: source_item(sku)['quantity'] for sku in (clipper, dryer)}
    buyer, html, fields = prepared('hub', [projection[clipper]['id'], projection[dryer]['id']])
    check('Izravna dostava' in html and '190.00' in html, 'Two direct packages are previewed with free shipping')
    purchase = buy('hub', buyer, fields)
    check(purchase.get('result') == 'success', 'Two-supplier checkout succeeds')
    job = wait_job('checkout-' + fields['bl_attempt'], 'committed')
    check(job['plan']['mode'] == 'multi_direct' and len(job['shipments']) == 2, 'Each supplier ships its own package')
    by_supplier = {line['supplier_id']: package['reference_suffix']
                   for package in job['plan']['packages'] for line in package['lines']}
    ref = job['reference']
    job = until(lambda: (lambda current: current if all(part.get('label') for part in current['parts'].values()) else None)(
        api('hub', 'jobs/' + ref)))
    check(all(job['parts'][s]['label'] == job['shipments'][by_supplier[s]]['client_reference'] for s in ('mock-b', 'mock-c')),
          'Hub delivers each centrally created label to its supplier')
    orders = job['supplier_orders']
    panel = desk('mock-c', 'panel', orders['mock-c'])['html']
    reference_c = job['shipments'][by_supplier['mock-c']]['client_reference']
    check('Ispiši GLS naljepnicu' in panel and reference_c in panel and 'Predano GLS-u' in panel and '100.00 €' in panel,
          'Supplier Woo order shows what to pack, the label and the handover button')
    first = base64.b64decode(desk('mock-c', 'label', orders['mock-c'], 1)['pdf_base64'])
    fourth = base64.b64decode(desk('mock-c', 'label', orders['mock-c'], 4)['pdf_base64'])
    check(first.startswith(b'%PDF-') and reference_c.encode() in first and b'SIMULACIJA - NE SLATI' in first,
          'Supplier prints the simulated GLS label with the client reference')
    check(first != fourth and reference_c.encode() in fourth and first == base64.b64decode(desk('mock-c', 'label', orders['mock-c'], 1)['pdf_base64']),
          'A4 start positions differ and a reprint is identical')
    other = desk('mock-b', 'panel', orders['mock-b'])['html']
    check(reference_c not in other and 'Pouzeće na naljepnici: <strong>90.00 €' in other, 'A supplier never sees another supplier’s label')
    (args.output / 'sample-supplier-label.pdf').write_bytes(first)
    browser_desk = os.environ.get('BARBERLAND_NATIVE_ADMIN_PASSWORDS')

    receipt = buyer.open(purchase['redirect'], timeout=40).read().decode()
    suffix_b = by_supplier['mock-b']
    check(f'Otkaži paket {suffix_b}' in receipt, 'Buyer can cancel one package before handover')
    form = receipt.split(f'name="bl_package" value="{suffix_b}"', 1)[1].split('</form>', 1)[0]
    nonce = Inputs.parse('<input name="bl_package_nonce"' + form.split('name="bl_package_nonce"', 1)[1])['bl_package_nonce']
    status_url = purchase['redirect']
    refused(lambda: buyer.open(status_url, urllib.parse.urlencode({'bl_package': suffix_b, 'bl_package_nonce': 'bad'}).encode(), timeout=40),
            403, 'Package cancellation needs a valid nonce')
    preview = buyer.open(status_url, urllib.parse.urlencode({'bl_package': suffix_b, 'bl_package_nonce': nonce}).encode(), timeout=40).read().decode()
    check('Potvrdi otkaz paketa' in preview and 'Novo ukupno pouzeće: <strong>100.00 €' in preview,
          'Buyer previews the remaining COD before confirming')
    check(api('hub', 'jobs/' + ref).get('package_cancellations') is None, 'Preview changes nothing')
    confirm = Inputs.parse(preview)
    fault_dir = os.getenv('BARBERLAND_POC_FAULT_DIR')
    refund_fault = Path(fault_dir) / 'refund.armed' if fault_dir else None
    if refund_fault:
        refund_fault.touch()
    buyer.open(status_url, urllib.parse.urlencode({**confirm, 'bl_confirm': '1'}).encode(), timeout=40).close()
    done = until(lambda: (lambda current: current if current.get('package_cancellations', {}).get(suffix_b, {}).get('refund_id') else None)(
        api('hub', 'jobs/' + ref)))
    if refund_fault:
        check(Path(fault_dir, 'refund.armed.fired').exists(), 'The Hub was interrupted after Woo saved the package refund')
        time.sleep(3)
        refunds = inspect_order('hub', done['woo_order_id'])['refunds']
        check(len(refunds) == 1 and refunds[0]['amount_minor'] == 9000 and refunds[0]['package'] == f'{ref}/{suffix_b}'
              and refunds[0]['id'] == done['package_cancellations'][suffix_b]['refund_id'],
              'The retry finds the saved Woo refund and records it, so the package is refunded once')
    check(done['package_cancellations'][suffix_b]['status'] == 'cancelled' and done['shipments'][suffix_b]['status'] == 'void',
          'Package cancellation completes after the supplier releases its order')
    supplier_b = inspect_order(source_peer('mock-b'), orders['mock-b'])
    check(supplier_b['status'] == 'cancelled' and source_item(clipper)['quantity'] == before[clipper],
          'Supplier B order is cancelled and its Woo stock restored exactly')
    check(source_item(dryer)['quantity'] == before[dryer] - 1, 'Supplier C keeps its committed stock')
    customer = inspect_order('hub', done['woo_order_id'])
    check(customer['total_minor'] == 19000 and customer['refunded_minor'] == 9000 and suffix_b in customer['package_refunds'],
          'Customer Woo order keeps its original total and records the cancelled package as a refund')
    check('refused' in desk('mock-b', 'label', orders['mock-b'], 1) and 'otkazao' in desk('mock-b', 'panel', orders['mock-b'])['html'],
          'Cancelled supplier order can no longer print a label')
    check('otkazan' in desk('mock-b', 'handover', orders['mock-b']).get('refused', ''),
          'Cancelled supplier order refuses a late handover, so cancellation wins the race')
    after_race = api('hub', 'jobs/' + ref)
    check(after_race['package_cancellations'][suffix_b]['status'] == 'cancelled'
          and not after_race['parts']['mock-b'].get('handover') and after_race['shipments'][suffix_b]['status'] == 'void',
          'Hub keeps the package cancelled without a handover')
    receipt = buyer.open(purchase['redirect'], timeout=40).read().decode()
    check(f'Paket {suffix_b} je otkazan.' in receipt, 'Buyer sees the cancelled package')
    reference_b = after_race['shipments'][suffix_b]['client_reference']
    sheet = base64.b64decode(api('hub', 'shipment-labels', {'reference': ref, 'position': 1})['pdf_base64'])
    check(reference_c.encode() in sheet and reference_b.encode() not in sheet
          and after_race['shipments'][suffix_b]['number'].encode() not in sheet,
          'The Hub A4 PDF leaves out the cancelled package label')
    stock_b = source_item(clipper)['quantity']
    late = api('hub', 'shipment-event', {'reference': ref, 'package': suffix_b, 'status': 'in_transit', 'event_id': ref + '-late-scan'})
    flagged = api('hub', 'jobs/' + ref)['package_cancellations'][suffix_b]
    check(late['status'] == 'void' and flagged['status'] == 'cancelled' and flagged['late_scan']['status'] == 'in_transit'
          and source_item(clipper)['quantity'] == stock_b,
          'A GLS scan after the completed cancellation is kept as a conflict for manual review')
    page = hub_admin('/wp-admin/admin.php?page=barberland-gls-simulation')
    check('SUKOB: GLS je skenirao otkazani paket' in page, 'Hub administration shows the late-scan conflict')

    suffix_c = by_supplier['mock-c']
    if browser_desk:
        supplier_desk_in_browser('mock-c', orders['mock-c'], fourth)
    handed = desk('mock-c', 'handover', orders['mock-c'])
    check(handed['record']['handover']['mode'] == 'DIRECT_TO_CUSTOMER', 'Supplier confirms handover from its Woo order')
    check(desk('mock-c', 'handover', orders['mock-c'])['record']['handover'] == handed['record']['handover'], 'Repeated handover is idempotent')
    job = until(lambda: (lambda current: current if current['shipments'][suffix_c]['status'] == 'in_transit' else None)(api('hub', 'jobs/' + ref)))
    check(job['parts']['mock-c']['handover']['at'] == handed['record']['handover']['at'], 'Hub reads the handover and marks the parcel in transit')
    refused(lambda: api('hub', 'package-cancel', {'reference': ref, 'package': suffix_c, 'request_id': 'late-' + ref}), 409,
            'A handed-over package cannot be cancelled')
    refused(lambda: api('hub', 'event', {'reference': ref, 'event': 'cancelling'}), 409, 'The whole order cannot be cancelled after handover')
    refused(lambda: api(source_peer('mock-c'), 'cancel', {'reference': job['parts']['mock-c']['reference']}), 409,
            'Supplier refuses a late cancel for goods already handed over')
    parcel = api('hub', 'shipment-event', {'reference': ref, 'package': suffix_c, 'status': 'delivered', 'event_id': ref + '-delivered'})
    check(parcel['status'] == 'delivered', 'Carrier delivers the remaining package')

    period = '2030-01'
    deposit = {'reference': ref + '-deposit', 'received_on': period + '-15', 'net_minor': 9950,
               'entries': [{'parcel_number': parcel['number'], 'gross_minor': 10000, 'fee_minor': 50, 'net_minor': 9950}]}
    api('hub', 'cod-remittances', deposit)
    options = {'common_costs': [{'label': 'Hosting', 'amount_minor': 300}], 'jan_fee_minor': 100}
    # Months 2027-01 … 2029-11 are skipped. Closing 2029-12 takes every older remittance still outside a
    # closed statement (the earlier checks post one in 2026-12), so 2030-01 holds only this package.
    earlier = api('hub', 'settlement', {'period': '2029-12', 'options': {}, 'close': True})
    check(all(line['carried_from'] and line['carried_from'] < '2029-12' for line in earlier['packages'])
          and ref not in {line['key'].split('/')[0] for line in earlier['packages']},
          'Closing a later month carries every older remittance from the skipped months, and nothing newer')
    statement = api('hub', 'settlement', {'period': period, 'options': options})
    check([line['client_reference'] for line in statement['packages']] == [reference_c] and list(statement['suppliers']) == ['mock-c'],
          'The statement holds only the remitted package and its supplier')
    check(statement['suppliers']['mock-c']['payable_minor'] == 8300 and statement['totals']['contribution_minor'] == 10000 - 50 - 8300 - 700,
          'Supplier obligation is the purchase price; the 7 EUR standard and COD fee are deducted once')
    check(statement['totals']['distributable_minor'] == 650 and statement['shares']['ivan_minor'] == 325
          and statement['shares']['jan_after_fee_minor'] == 225, 'Common costs come before 50/50 and the Hogar fee only from Jan')
    csv = api('hub', 'supplier-statement', {'period': period, 'supplier_id': 'mock-c', 'options': options})['csv']
    check(reference_c in csv and '"83.00"' in csv and 'mock-b' not in csv and 'Lokalni' not in csv, 'Supplier export lists only its own lines')
    closed = api('hub', 'settlement', {'period': period, 'options': options, 'close': True})
    check(closed['status'] == 'closed' and closed == api('hub', 'settlement', {'period': period, 'options': options, 'close': True}),
          'Closing a month is repeatable and returns the same snapshot')
    refused(lambda: api('hub', 'settlement-corrections', {'id': 'credit-' + ref, 'period': period, 'type': 'supplier_credit', 'amount_minor': 8300,
                                                          'reason': 'Povrat', 'job': ref, 'package': suffix_c, 'supplier_id': 'mock-c'}),
            409, 'A closed month accepts no corrections')
    api('hub', 'settlement-corrections', {'id': 'credit-' + ref, 'period': '2030-02', 'type': 'supplier_credit', 'amount_minor': 8300,
                                         'reason': 'Povrat neoštećene robe', 'job': ref, 'package': suffix_c, 'supplier_id': 'mock-c'})
    february = api('hub', 'settlement', {'period': '2030-02', 'options': {}})
    check(february['corrections'][0]['corrects'] == f"BL-{job['woo_order_id']}/{suffix_c}" and february['suppliers']['mock-c']['payable_minor'] == -8300,
          'A later supplier credit links to the original package without changing the closed month')
    return {'reference': ref, 'cancelled_package': suffix_b, 'delivered_package': suffix_c,
            'statement_period': period, 'contribution_minor': statement['totals']['contribution_minor'],
            'supplier_payable_minor': statement['suppliers']['mock-c']['payable_minor'], 'closed_hash': closed['hash']}


def scan_during_cancellation(projection):
    """A GLS scan that lands while the supplier release is still pending becomes a visible conflict."""
    hold = Path(os.environ['BARBERLAND_POC_FAULT_DIR']) / 'cancel-hold.armed'
    clipper, dryer = 'POC-B-CLIPPER', 'POC-C-DRYER'
    before = source_item(clipper)['quantity']
    buyer, _, fields = prepared('hub', [projection[clipper]['id'], projection[dryer]['id']])
    check(buy('hub', buyer, fields).get('result') == 'success', 'Second two-supplier checkout succeeds')
    job = wait_job('checkout-' + fields['bl_attempt'], 'committed')
    ref = job['reference']
    suffix = next(package['reference_suffix'] for package in job['plan']['packages']
                  if package['lines'][0]['supplier_id'] == 'mock-b')
    until(lambda: all(part.get('label') for part in api('hub', 'jobs/' + ref)['parts'].values()))
    hold.touch()
    try:
        requested = api('hub', 'package-cancel', {'reference': ref, 'package': suffix, 'request_id': 'scan-' + ref})
        check(requested['status'] == 'cancelling', 'Package cancellation is pending while the supplier release is held')
        time.sleep(3)
        check(api('hub', 'jobs/' + ref)['package_cancellations'][suffix]['status'] == 'cancelling',
              'A failed supplier release keeps the cancellation pending for retry')
        scanned = api('hub', 'shipment-event', {'reference': ref, 'package': suffix, 'status': 'in_transit', 'event_id': ref + '-scan'})
        check(scanned['status'] == 'in_transit', 'GLS scan is recorded while the cancellation is pending')
    finally:
        hold.unlink(missing_ok=True)
    job = until(lambda: (lambda current: current if current['package_cancellations'][suffix]['status'] != 'cancelling' else None)(
        api('hub', 'jobs/' + ref)))
    cancellation = job['package_cancellations'][suffix]
    check(cancellation['status'] == 'conflict' and job['shipments'][suffix]['status'] == 'in_transit',
          'The scanned package becomes a visible conflict instead of a silent void')
    check(cancellation['released'] == [] and not job['parts']['mock-b'].get('cancelled'),
          'Hub does not release the supplier order once the scan is confirmed')
    time.sleep(3)
    supplier_order = inspect_order(source_peer('mock-b'), job['supplier_orders']['mock-b'])
    check(supplier_order['status'] != 'cancelled' and source_item(clipper)['quantity'] == before - 1,
          'Supplier Woo order stays active and its stock stays deducted after the scan')
    customer = inspect_order('hub', job['woo_order_id'])
    check(customer['refunded_minor'] == 0 and not customer['package_refunds'] and customer['refunds'] == [],
          'No customer refund is written for a package in conflict')
    page = hub_admin('/wp-admin/admin.php?page=barberland-gls-simulation')
    check('SUKOB: skeniran tijekom otkaza' in page and 'dobavljačev nalog ostaje aktivan' in page,
          'Hub administration shows the conflict for manual review')
    return {'reference': ref, 'package': suffix, 'status': cancellation['status'],
            'supplier_order_status': supplier_order['status'], 'stock_kept': True}


def tracking_checks(reference):
    skus = ['POC-A-WAX', 'POC-B-BRUSH', 'POC-C-DRYER']
    if args.cod_remittance:
        products = api('hub', 'projection')['products']
        buyer, _, fields = prepared('hub', [products[sku]['id'] for sku in skus])
        purchase = buy('hub', buyer, fields)
        check(purchase['result'] == 'success', 'Hybrid parcels start from a real local Woo guest checkout')
        reference = 'checkout-' + fields['bl_attempt']
    else:
        api('hub', 'jobs', {'reference': reference, 'cart': dict.fromkeys(skus, 1)})
    job = wait_job(reference, 'committed')
    parcels = api('hub', 'shipments', {'reference': reference})
    check(parcels == job['shipments'], 'Order confirmation allocates package references and a retry preserves them')
    check(job['plan']['mode'] == 'hybrid' and len(parcels) == 2, 'The hybrid route prepares two independently tracked parcels')
    check(sum(p['cod_minor'] for p in parcels.values()) == job['plan']['total_minor'] == 13400,
          'Hybrid parcel COD adds to 134 EUR on the Hub order')
    result = api('hub', 'shipment-labels', {'reference': reference, 'position': 4})
    pdf = base64.b64decode(result['pdf_base64'], validate=True)
    check(b'/Count 2' in pdf, 'Starting two labels at A4 position four spans two sheets')
    check(all(parcel['client_reference'].encode() in pdf for parcel in parcels.values()),
          'The printable A4 simulation carries the same GLS client references')
    (args.output / 'sample-hybrid-local-labels.pdf').write_bytes(pdf)
    package = next(iter(parcels))
    event = {'reference': reference, 'package': package, 'event_id': reference + '-handover', 'status': 'in_transit'}
    first = api('hub', 'shipment-event', event)
    check(first == api('hub', 'shipment-event', event), 'The same tracking event is idempotent')
    if args.cod_remittance and os.getenv('BARBERLAND_NATIVE_ADMIN_PASSWORD'):
        parcels = mygls_admin_import(reference, parcels)
        delivered = parcels[package]
    else:
        delivered = api('hub', 'shipment-event', {**event, 'event_id': reference + '-delivered', 'status': 'delivered'})
    check(delivered['status'] == 'delivered' and delivered['cod_minor'] == parcels[package]['cod_minor'], 'Tracking changes parcel status and preserves COD')
    check(api('hub', 'shipment-event', event)['status'] == 'delivered', 'Late retry cannot regress delivered tracking')
    try:
        api('hub', 'event', {'reference': reference, 'event': 'cancelling'})
    except urllib.error.HTTPError as error:
        check(error.code == 409, 'Whole-order cancellation is blocked after simulated handover')
    else:
        raise AssertionError('The coordinator could cancel a handed-over shipment.')
    if args.cod_remittance:
        confirmation = buyer.open(purchase['redirect'], timeout=40).read().decode()
        check('Dostavljeno 1 od 2 paketa.' in confirmation and 'Otkaži cijelu narudžbu' not in confirmation,
              'The buyer sees a partially delivered checkout and can no longer cancel the entire order')
        reconcile_cod(reference, parcels)
        confirmation = buyer.open(purchase['redirect'], timeout=40).read().decode()
        check('Dostavljeno 1 od 2 paketa.' in confirmation and 'Vraćeno' in confirmation
              and reference + '-deposit' not in confirmation, 'Buyer tracking reflects the returned parcel and excludes financial evidence')


def reconcile_cod(reference, parcels):
    def shipments():
        return api('hub', 'jobs/' + reference)['shipments']

    def rejected(payload, status, message):
        try:
            api('hub', 'cod-remittances', payload)
        except urllib.error.HTTPError as error:
            check(error.code == status, message)
        else:
            raise AssertionError(message)

    entries = []
    for index, parcel in enumerate(parcels.values()):
        fee = 125 if index == 0 else 0
        entries.append({'parcel_number': parcel.get('gls_parcel_number', parcel['number']), 'gross_minor': parcel['cod_minor'],
                        'fee_minor': fee, 'net_minor': parcel['cod_minor'] - fee})
    payload = {'reference': reference + '-deposit', 'received_on': '2026-12-10', 'net_minor': 13275, 'entries': entries}
    check(all('remittance' not in parcel for parcel in shipments().values()), 'Delivered tracking does not post a deposit')
    rejected(payload, 409, 'A batch containing an undelivered parcel is refused')
    check(all('remittance' not in parcel for parcel in shipments().values()), 'Refused batch leaves every parcel unpaid')
    suffix = list(parcels)[1]
    for status in ('in_transit', 'delivered'):
        api('hub', 'shipment-event', {'reference': reference, 'package': suffix, 'status': status,
                                     'event_id': reference + '-other-' + status})
    rejected({**payload, 'net_minor': 13274}, 400, 'Bank total must match net entries exactly')
    rejected({**payload, 'entries': [{**entries[0], 'gross_minor': entries[0]['gross_minor'] + 1,
                                     'fee_minor': entries[0]['fee_minor'] + 1}, entries[1]]}, 409,
             'A balanced batch with unexpected gross COD is refused')
    if first_gls := next(iter(parcels.values())).get('gls_parcel_number'):
        check(entries[0]['parcel_number'] == first_gls, 'The independent remittance can resolve a GLS number from tracking')
        duplicate = {**entries[0], 'parcel_number': next(iter(parcels.values()))['number']}
        rejected({**payload, 'net_minor': payload['net_minor'] + duplicate['net_minor'], 'entries': [*entries, duplicate]}, 409,
                 'Internal and GLS numbers cannot book the same parcel twice in one deposit')
    registered = api('hub', 'cod-remittances', payload)
    check(registered == api('hub', 'cod-remittances', {**payload, 'entries': list(reversed(entries))}),
          'Retrying the same deposit in a different row order does not post again')
    check(sum(p['remittance']['net_minor'] for p in shipments().values()) == 13275
          and sum(p['remittance']['fee_minor'] for p in shipments().values()) == 125
          and all(p['status'] == 'delivered' for p in shipments().values()), 'Gross, net and fees are recorded independently of package status')
    rejected({**payload, 'received_on': '2026-12-11'}, 409, 'A posted deposit cannot be changed under the same reference')
    rejected({**payload, 'reference': reference + '-other-deposit'}, 409, 'A different deposit cannot double-book paid parcels')
    returned = api('hub', 'shipment-event', {'reference': reference, 'package': suffix, 'status': 'returned',
                                             'event_id': reference + '-other-returned'})
    check(returned['status'] == 'returned' and returned['remittance']['reference'] == payload['reference'],
          'A return preserves original remittance evidence for a later correction')


def admin_session(role):
    """Sign in to a local peer's wp-admin as its local administrator."""
    passwords = json.loads(os.environ.get('BARBERLAND_NATIVE_ADMIN_PASSWORDS') or '{}')
    password = passwords.get(role) or (os.environ['BARBERLAND_NATIVE_ADMIN_PASSWORD'] if role == 'hub' else None)
    if not password:
        raise AssertionError('No local administrator password for ' + role)
    session = browser()
    login = origins[role] + '/wp-login.php'
    with session.open(login, timeout=40):
        pass
    fields = {'log': 'barberland_poc', 'pwd': password, 'redirect_to': origins[role] + '/wp-admin/', 'testcookie': '1'}
    html = session.open(login, urllib.parse.urlencode(fields).encode(), timeout=40).read().decode()
    if 'wp-admin-bar' not in html and 'adminmenu' not in html:
        raise AssertionError('Local administrator could not sign in to ' + role)
    return session


_sessions = {}


def admin(role):
    return _sessions.get(role) or _sessions.setdefault(role, admin_session(role))


def order_edit_url(role, order_id):
    if os.environ.get('BARBERLAND_NATIVE_HPOS') == '1':
        return f'{origins[role]}/wp-admin/admin.php?page=wc-orders&action=edit&id={order_id}'
    return f'{origins[role]}/wp-admin/post.php?post={order_id}&action=edit'


def supplier_desk_in_browser(supplier, order_id, expected_pdf):
    """Click the real buttons of the supplier's Woo order screen, as a browser builds its forms."""
    role = source_peer(supplier)
    session = admin(role)
    url = order_edit_url(role, order_id)
    forms = Forms.parse(session.open(url, timeout=60).read().decode())
    label = next(c for c in forms.controls if c['text'].strip() == 'Ispiši GLS naljepnicu')
    owner = forms.owner(label)
    check(owner is not None and owner['attrs'].get('action', '').endswith('/wp-admin/admin-post.php')
          and sum(1 for c in forms.controls if forms.owner(c) is owner and c['attrs'].get('name') == 'action') == 1,
          'The print button belongs to its own admin-post form, not to the Woo order form')
    response = forms.click(session, url, 'Ispiši GLS naljepnicu', position='4')
    body = response.read()
    check(urllib.parse.urlsplit(response.url).path.endswith('/wp-admin/admin-post.php')
          and response.headers.get_content_type() == 'application/pdf' and body == expected_pdf,
          'Clicking „Ispiši GLS naljepnicu” in the Woo order screen downloads the label PDF from admin-post.php')
    before = inspect_order(role, order_id)
    note = 'BL provjera spremanja ' + secrets.token_hex(4)
    forms = Forms.parse(session.open(url, timeout=60).read().decode())
    saved = forms.click(session, url, 'name=save', customer_note=note)
    saved_page = saved.read().decode(errors='replace')
    after = inspect_order(role, order_id)
    if after['customer_note'] != note or after['status'] != before['status']:
        (args.output / 'woo-save-debug.json').write_text(json.dumps(
            {'url': saved.url, 'before': before, 'after': after}, ensure_ascii=False, indent=1, default=str))
        (args.output / 'woo-save-response.html').write_text(saved_page, encoding='utf-8')
    check(after['customer_note'] == note and after['status'] == before['status'] and after['lines'] == before['lines']
          and after['total_minor'] == before['total_minor'],
          'Woo still saves the supplier order from the same screen, with status and lines unchanged')
    forms = Forms.parse(session.open(url, timeout=60).read().decode())
    handed = forms.click(session, url, 'Predano GLS-u')
    page = handed.read().decode()
    check('Predano ' in page and 'Predano GLS-u</button>' not in page,
          'Clicking „Predano GLS-u” in the Woo order screen confirms the handover and returns to the order')


def hub_admin(path):
    return admin('hub').open(origins['hub'] + path, timeout=60).read().decode()


def mygls_api_tracking(reference):
    """Automatic MyGLS tracking from the Hub's own GLS page, against a synthetic MyGLS on this machine."""
    fault_dir = Path(os.environ['BARBERLAND_POC_FAULT_DIR'])
    fake, log_file = fault_dir / 'mygls-fake.json', fault_dir / 'mygls-requests.jsonl'
    api('hub', 'jobs', {'reference': reference, 'cart': dict.fromkeys(['POC-A-WAX', 'POC-B-BRUSH', 'POC-C-DRYER'], 1)})
    wait_job(reference, 'committed')
    parcels = api('hub', 'shipments', {'reference': reference})
    (first, a), (second, b) = list(parcels.items())
    page_url = origins['hub'] + '/wp-admin/admin.php?page=barberland-gls-simulation'
    session = admin('hub')
    page = lambda: session.open(page_url, timeout=60).read().decode()
    password = 'synthetic-' + secrets.token_hex(8)
    saved = Forms.parse(page()).click(session, page_url, 'Spremi MyGLS postavke', mygls_client='3311',
                                      mygls_username='api@example.invalid', mygls_password=password, mygls_environment='test')
    html = saved.read().decode()
    check('MyGLS postavke su spremljene' in html and password not in html and 'Sljedeća provjera: nije zakazana' not in html,
          'Hub admin saves the MyGLS API user server-side, never shows the password, and schedules the 30-minute check')
    log_file.unlink(missing_ok=True)
    fake.write_text(json.dumps({'error': 31}))
    html = Forms.parse(html).click(session, page_url, 'Provjeri MyGLS sada').read().decode()
    job = api('hub', 'jobs/' + reference)
    if 'MyGLS je odbio isti upit' not in html or any(s['status'] != 'prepared' for s in job['shipments'].values()):
        (args.output / 'mygls-api-debug.html').write_text(html, encoding='utf-8')
        (args.output / 'mygls-api-debug.json').write_text(json.dumps(job, indent=1, ensure_ascii=False), encoding='utf-8')
    check('MyGLS je odbio isti upit' in html, 'A MyGLS rate-limit answer is shown in Hub admin')
    check(all(s['status'] == 'prepared' for s in job['shipments'].values()), 'A MyGLS error leaves every package unchanged')
    numbers = {first: 51000001, second: 51000002}
    fake.write_text(json.dumps({'client': 3311,
        'list': [{'ClientReference': a['client_reference'], 'ParcelNumber': numbers[first]},
                 {'ClientReference': b['client_reference'], 'ParcelNumber': numbers[second]},
                 {'ClientReference': 'N-8321-1', 'ParcelNumber': 51000999}],
        'statuses': {str(numbers[first]): {'reference': a['client_reference'], 'codes': ['51', '1', '4']},
                     str(numbers[second]): {'reference': b['client_reference'], 'codes': ['1', '2', '5']}}}))
    log_file.unlink(missing_ok=True)
    html = Forms.parse(html).click(session, page_url, 'Provjeri MyGLS sada').read().decode()
    job = api('hub', 'jobs/' + reference)
    shipments = job['shipments']
    requests = [json.loads(line) for line in log_file.read_text().splitlines()]
    check(shipments[first]['status'] == 'in_transit' and shipments[second]['status'] == 'delivered'
          and shipments[first]['gls_parcel_number'] == str(numbers[first])
          and shipments[second]['cod_minor'] == b['cod_minor'],
          'One MyGLS check binds both BL- references to GLS numbers, hands one over and delivers the other')
    check([r['method'] for r in requests[:2]] == ['GetParcelList', 'GetParcelListStatuses']
          and all(r['host'] == 'api.test.mygls.hr' and password not in r['body'] for r in requests),
          'The Hub asks the MyGLS test host by print date, then for statuses, with only the hashed password')
    check('MyGLS API: povezano 2 · promijenjeno 2' in html, 'Hub admin shows the result of the last MyGLS check')
    log_file.unlink(missing_ok=True)
    Forms.parse(html).click(session, page_url, 'Provjeri MyGLS sada').read()
    asked = [json.loads(json.loads(line)['body'])['ParcelNumberList'] for line in log_file.read_text().splitlines()
             if json.loads(line)['method'] == 'GetParcelListStatuses']
    check(api('hub', 'jobs/' + reference)['shipments'] == shipments and asked
          and numbers[first] in asked[0] and numbers[second] in asked[0],
          'A repeated check changes nothing; the parcel in transit is asked again, the delivered one remains observable for returns')
    html = Forms.parse(page()).click(session, page_url, 'Spremi MyGLS postavke', mygls_clear='1').read().decode()
    check('Praćenje je isključeno' in html and 'Provjeri MyGLS sada' not in html,
          'Clearing the settings removes the API user and stops the scheduled check')
    fake.unlink()
    return {'reference': reference, 'in_transit': first, 'delivered': second, 'requests': len(requests), 'mygls_production_requests': 0}


def mygls_admin_import(reference, parcels):
    admin = browser()
    origin = origins['hub']
    login = origin + '/wp-login.php'
    page = origin + '/wp-admin/admin.php?page=barberland-gls-simulation'
    with admin.open(login, timeout=40):
        pass
    fields = {'log': 'barberland_poc', 'pwd': os.environ['BARBERLAND_NATIVE_ADMIN_PASSWORD'],
              'redirect_to': page, 'testcookie': '1'}
    html = admin.open(login, urllib.parse.urlencode(fields).encode(), timeout=40).read().decode()
    marker = '<h2>Pregled MyGLS popisa paketa</h2>'
    nonce = Inputs.parse(html.split(marker, 1)[1].split('</form>', 1)[0])['_wpnonce']
    numbers = ['0000123041', '1230123042']
    references = [parcel['client_reference'] for parcel in parcels.values()]
    check(len(set(references)) == 2 and all(value.startswith('BL-') and len(value) <= 20 for value in references)
          and all(value in html for value in references), 'Both package references are unique and visible in Woo administration')

    def csv(statuses, bad_cod=False):
        header = 'Broj paketa;Status;Ime primatelja;Datum isporuke;Iznos pouzeća;Valuta pouzeća;Referenca pouzeća;Referenca klijenta;Ime pošiljatelja;'
        rows = []
        for index, parcel in enumerate(parcels.values()):
            minor = parcel['cod_minor'] + int(bad_cod and index == 1)
            rows.append(f'{numbers[index]};{statuses[index]};Izmišljeni kupac;;{minor // 100},{minor % 100:02d};EUR;;{references[index]};Hogar;')
        rows.append(f'0000999000;Delivered;Tuđi kupac;;1,00;EUR;{references[0]};;Barberland;')
        rows.append('0000999001;Delivered;Nepovezani kupac;;1,00;EUR;;BL-987654321-1;Hogar;')
        return '\r\n'.join([header, *rows]).encode('cp1250')

    def upload(contents, operation, *, use_nonce=True):
        boundary = 'barberland-' + secrets.token_hex(12)
        parts = [
            f'Content-Disposition: form-data; name="bl_search_export"\r\n\r\n{operation}'.encode(),
            b'Content-Disposition: form-data; name="bl_gls_csv"; filename="synthetic.csv"\r\n'
            b'Content-Type: text/csv\r\n\r\n' + contents,
        ]
        if use_nonce:
            parts.insert(0, f'Content-Disposition: form-data; name="_wpnonce"\r\n\r\n{nonce}'.encode())
        body = b''.join(f'--{boundary}\r\n'.encode() + part + b'\r\n' for part in parts) + f'--{boundary}--\r\n'.encode()
        request = urllib.request.Request(page, body, {'Content-Type': f'multipart/form-data; boundary={boundary}'})
        return admin.open(request, timeout=40).read().decode()

    def stored():
        return api('hub', 'jobs/' + reference)['shipments']

    statuses = ['Delivered', 'BeforeDelivery']
    contents = csv(statuses)
    before = stored()
    try:
        upload(contents, 'apply', use_nonce=False)
    except urllib.error.HTTPError as error:
        check(error.code == 403 and stored() == before,
              'A signed-in WordPress administrator cannot apply an upload without the form nonce')
    else:
        raise AssertionError('The upload form accepted an update without its nonce')
    html = upload(contents, 'preview')
    check('Pronađeno 3 jedinstvenih paketa u 4 redaka.' in html and '0000999000' not in html
          and 'Izmišljeni kupac' not in html and stored() == before,
          'WordPress preview accepts Windows-1250, ignores other channels and leaves shipments unchanged')
    html = upload(csv(statuses, bad_cod=True), 'apply')
    check('Provjeri broj paketa, status i planirano pouzeće' in html and stored() == before,
          'A COD mismatch on the second row rolls back the full tracking import')
    html = upload(contents, 'apply')
    after = stored()
    check('Povezano 2 · promijenjeno 2 · bez pripremljenog paketa 1' in html
          and list(after.values())[0]['status'] == 'delivered' and list(after.values())[1]['status'] == 'prepared'
          and [shipment['gls_parcel_number'] for shipment in after.values()] == numbers
          and all('remittance' not in shipment for shipment in after.values()),
          'Windows-1250 apply binds both package numbers, records partial delivery and never posts a remittance')
    html = upload(csv(['DeliveryInProgress', 'BeforeDelivery']), 'apply')
    check('Povezano 2 · promijenjeno 0' in html and stored() == after,
          'A repeated stale GLS export leaves the stored delivery and bindings intact')
    return after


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


def guarded_erp_stock(reference):
    sku = 'POC-B-CLIPPER'
    peer = source_peer('mock-b')
    php = os.environ['BARBERLAND_NATIVE_PHP']

    def request(kind, data=None, *, target=sku, guest=False, version=3):
        body = {'type': kind, 'sku': target, 'data': data, 'guest': guest, 'version': version}
        return json.loads(subprocess.check_output(
            [php, repo / 'tests/erp-stock-rest.php', config[peer]['site'], json.dumps(body)], text=True,
        ))

    def adjust(suffix, delta):
        api(peer, 'fixture-adjust', {'reference': reference + suffix, 'sku': sku, 'delta': delta})

    original = source_item(sku)['quantity']
    adjust('-seed', 1 - original)
    until(lambda: api('hub', 'projection')['products'][sku]['quantity'] == 1)
    matched = request('woo-update', {'stock_quantity': 1, 'sku': 'SOURCE-' + sku, 'manage_stock': True})
    check(matched['status'] == 200 and matched['stored_quantity'] == 1 and matched['available'],
          'A matching report uses the standard Woo REST path without changing availability')
    for version in (1, 2):
        match = request('woo-update', {'stock_quantity': 1, 'sku': 'SOURCE-' + sku}, version=version)
        check(match['status'] == 200 and match['stored_quantity'] == 1, f'Woo REST v{version} accepts the matching observation')
    api('hub', 'jobs', {'reference': reference, 'cart': {sku: 1}})
    wait_job(reference, 'committed')
    check(source_item(sku)['quantity'] == 0, 'A real Hub order consumed the last guarded Woo unit')

    rejected = request('woo-update', {'stock_quantity': 1, 'stock_status': 'instock'})
    incident = rejected['response']['data']['incident']
    check(rejected['status'] == 409 and rejected['stored_quantity'] == 0 and not rejected['available'],
          'A stale absolute Woo REST quantity cannot put the sold unit back on sale')
    for version in (1, 2):
        stale = request('woo-update', {'stock_quantity': 1, 'sku': 'SOURCE-' + sku}, version=version)
        check(stale['status'] == 409 and stale['stored_quantity'] == 0 and stale['response']['data']['incident'] == incident,
              f'Woo REST v{version} cannot overwrite guarded stock')
    batch = request('woo-batch', {'stock_quantity': 1})
    check(batch['response']['update'][0]['error']['code'] == 'bl_erp_stock_mismatch' and batch['stored_quantity'] == 0,
          'A Woo batch update is also blocked for the guarded SKU')
    check(request('woo-update', {'stock_quantity': 1})['response']['data']['incident'] == incident,
          'Repeating an identical stale report preserves the incident reference')
    check(request('view', guest=True)['status'] in (401, 403), 'An unauthenticated caller cannot inspect a discrepancy')
    check(request('reconcile', {'incident': incident, 'verified_quantity': 0, 'verification_ref': 'test-ack'}, guest=True)['status']
          in (401, 403), 'An unauthenticated caller cannot reconcile stock')
    check(request('woo-update', {'stock_quantity': 0})['status'] == 409,
          'A matching report does not silently clear an existing discrepancy')
    other_initial = source_item('POC-B-BRUSH')['quantity']
    other = request('woo-update', {'stock_quantity': other_initial + 3}, target='POC-B-BRUSH')
    check(other['status'] == 200 and other['stored_quantity'] == other_initial + 3,
          'Normal Woo inventory updates still work for other source products')
    request('woo-update', {'stock_quantity': other_initial}, target='POC-B-BRUSH')

    api('hub', 'event', {'reference': reference, 'event': 'cancelling'})
    wait_job(reference, 'cancelled')
    view = request('view')
    check(view['stored_quantity'] == 1 and not view['available'] and view['response']['reconciliation']['state'] == 'pending',
          'Cancellation restores its own Woo unit while the discrepancy keeps the product paused')
    screen = request('admin-page')['html']
    check('Prodaja artikla pauzirana je do usklađivanja' in screen and 'name="_wpnonce"' in screen and incident in screen,
          'Woo admin shows the discrepancy and a protected reconciliation form')
    check(source_item(sku).get('inventory_paused') and source_item(sku)['quantity'] == 0,
          'The signed catalogue publishes a restricted availability without changing Woo stock')
    try:
        api(peer, 'reserve', {'reference': reference + '-blocked', 'cart': {sku: 1}, 'expected_costs': {sku: 6300}})
    except urllib.error.HTTPError as error:
        check(error.code == 409, 'Supplier reserve refuses a physically stocked but paused product')
    else:
        raise AssertionError('Supplier accepted a paused product.')
    shop = browser().open(origins[peer] + '/?bl_demo_shop=1', timeout=30).read().decode()
    before_product = source_item(sku)
    check(f'add-to-cart={before_product["product_id"]}"' not in shop, 'The paused unit is unavailable in the supplier storefront')

    newer = request('woo-update', {'stock_quantity': 0})
    current = newer['response']['data']['incident']
    check(newer['status'] == 409 and current != incident and newer['stored_quantity'] == 1,
          'An inconsistent lower number also remains an observation and replaces the incident reference')
    check(request('reconcile', {'incident': incident, 'verified_quantity': 1, 'verification_ref': 'old-ack'})['status'] == 409,
          'A stale incident cannot reopen the SKU')
    evidence = {'incident': current, 'verified_quantity': 1, 'verification_ref': 'TEST-ERP-REPORT'}
    check(request('reconcile', {**evidence, 'verified_quantity': 0})['status'] == 409,
          'A verified count which differs from current Woo inventory does not reopen the SKU')
    cleared = request('reconcile', evidence)
    check(cleared['status'] == 200 and cleared['response']['state'] == 'resolved' and cleared['available'],
          'An authorised reconciliation reopens only a SKU that matches the verified count')
    check(request('reconcile', evidence) == cleared, 'Retrying the same reconciliation is idempotent')
    until(lambda: api('hub', 'projection')['products'][sku]['quantity'] == 1)
    check(True, 'Barberland resumes offering stock after the resolved state propagates')
    adjust('-restore', original - 1)
    return 'unversioned_woo_stock_observation_keeps_woo_quantity_and_pauses_until_reconciled'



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


def selected_catalogue():
    current = {'key_id': 'rotated-a', 'signing_key': os.environ['BL_TEST_ROTATED_SUPPLIER_KEY']}
    nonce = secrets.token_hex(16)
    check(api('supplier', 'health', nonce=nonce, **current)['role'] == 'supplier', 'Supplier accepts active rotation key')
    refused(lambda: api('supplier', 'health', nonce=nonce), 409, 'Nonce is shared between active and retiring keys')
    check(api('supplier', 'health')['role'] == 'supplier', 'Supplier accepts retiring key within overlap')
    refused(lambda: api('supplier_b', 'health', **current), 401, 'Rotated key grants no access to another supplier')
    with ThreadPoolExecutor(max_workers=2) as workers:
        snapshots = [workers.submit(api, 'supplier', 'catalog', **current) for _ in range(2)]
        revisions = [snapshot.result()['revision'] for snapshot in snapshots]
    check(len(set(revisions)) == len(revisions), 'Concurrent catalogue requests receive distinct inventory revisions')

    key = secrets.token_hex(32)
    php = os.environ['BARBERLAND_NATIVE_PHP']
    def phase(role, phase, **extra):
        result = subprocess.check_output([php, repo / 'tests/selected-native.php', config[role]['site'], phase],
                                         env={**os.environ, 'BL_SELECTED_KEY': key, **extra}, text=True)
        return json.loads(result.splitlines()[-1])
    def configure(role, seed):
        session = admin(role)
        url = origins[role] + '/wp-admin/admin.php?page=barberland-selected-catalogue'
        page = session.open(url,timeout=60).read().decode()
        invalid = Forms.parse(page).click(session,url,'Spremi odabir',bl_selected_items='0;INVALID;63.00;zg;yes').read().decode()
        check('notice-error' in invalid and not api(role,'catalog')['items'], 'Invalid selection leaves source catalogue empty')
        saved = Forms.parse(invalid).click(session,url,'Spremi odabir',bl_selected_items=seed['selection']).read().decode()
        check('Odabir spremljen.' in saved and len(api(role,'catalog')['items'])==2, 'Woo administrator approves explicit products and costs with a protected form')
    seed = phase('supplier', 'seed')
    configure('supplier',seed)
    imported = phase('hub', 'import', BL_SELECTED_ITEMS=seed['lines'])
    keys = ['BLITEM-mock-a-' + str(id) for id in seed['ids']]
    projection = until(lambda: (p if all(k in p for k in keys) else None)
                       if (p := api('hub','projection')['products']) else None, timeout=180)
    check(all(projection[k]['id'] == imported['ids'][str(id)] for k, id in zip(keys,seed['ids'])), 'Hub binds the actual imported Woo products, not duplicate fixtures')
    check(all(projection[k]['price'] in ('90','90.00') and projection[k]['description']=='Barberland editable description' for k in keys),
          'Selected catalogue preserves local sale price and description')
    source = api('supplier','catalog')['items']
    check(all(k in source for k in keys) and [source[k]['quantity'] for k in keys] == [8,4], 'Supplier exports managed simple and variation stock')
    bulk = 'bulk-quantity-' + secrets.token_hex(5)
    held = api('supplier', 'reserve', {'reference': bulk, 'cart': {keys[0]: 6}, 'expected_costs': {keys[0]: 6300}})
    check(held['status'] == 'reserved' and api('supplier', 'catalog')['items'][keys[0]]['quantity'] == 2,
          'Selected Woo inventory can hold more than five units when available')
    refused(lambda: api('supplier', 'reserve', {'reference': bulk + '-over', 'cart': {keys[0]: 3},
                                                'expected_costs': {keys[0]: 6300}}),
            409, 'Selected stock check includes existing Woo holds', reason='insufficient_stock')
    check(api('supplier', 'cancel', {'reference': bulk})['status'] == 'cancelled'
          and api('supplier', 'catalog')['items'][keys[0]]['quantity'] == 8,
          'Cancelling the larger Woo hold restores availability')
    refused(lambda: api('supplier_b','reserve',{'reference':'wrong-peer-' + secrets.token_hex(5),'cart':{keys[0]:1},'expected_costs':{keys[0]:6300}}), 400, 'Other peer cannot reserve selected product')
    refused(lambda: api('supplier','reserve',{'reference':'wrong-cost-' + secrets.token_hex(5),'cart':{keys[0]:1},'expected_costs':{keys[0]:1}}),
            409, 'Changed wholesale price rejected', reason='purchase_price_changed')
    client, html, fields = prepared('hub',[projection[keys[0]]['id'],projection[keys[1]]['id']])
    check('bl_offer' in fields and '180.00' in html, 'Actual Woo guest checkout previews imported articles')
    result = buy('hub',client,fields)
    check(result.get('result')=='success', 'Selected guest purchase accepted: ' + json.dumps(result))
    job = wait_job('checkout-'+fields['bl_attempt'],'committed')
    check(job['woo_order_id']==result['order_id'] and job['plan']['total_minor']==18000 and len(job['supplier_orders'])==1,
          'Selected products commit on correct supplier and customer order')
    part = job['parts']['mock-a']
    refused(lambda: api('supplier', 'reserve', {'reference': part['reference'], 'cart': {**part['cart'], keys[0]: 2},
                                                'expected_costs': part['expected_costs']}),
            409, 'Same reservation reference with changed quantity is rejected', reason='reservation_reference_conflict')
    check(api('supplier', 'reservation/' + part['reference'])['status'] == 'committed',
          'A conflicting retry leaves the original reservation committed')
    check([api('supplier','catalog')['items'][k]['quantity'] for k in keys] == [7,3], 'Both actual source Woo stocks reduce once')
    response = client.open(result['redirect'],timeout=40)
    nonce = Inputs.parse(response.read().decode())['bl_cancel']
    client.open(result['redirect'],urllib.parse.urlencode({'bl_cancel':nonce}).encode(),timeout=40).close()
    wait_job(job['reference'],'cancelled')
    check([api('supplier','catalog')['items'][k]['quantity'] for k in keys] == [8,4], 'Cancelling restores both actual source stocks')
    seed_b = phase('supplier_b', 'seed')
    configure('supplier_b',seed_b)
    imported_b = phase('hub', 'import', BL_SELECTED_ITEMS=seed_b['lines'], BL_SELECTED_ORIGIN=origins['supplier_b'])
    key_b = 'BLITEM-mock-b-' + str(seed_b['ids'][0])
    projection = until(lambda: (p if key_b in p else None) if (p := api('hub','projection')['products']) else None)
    check(projection[key_b]['id'] == imported_b['ids'][str(seed_b['ids'][0])] and projection[key_b]['id'] != projection[keys[0]]['id'],
          'Equal source IDs and SKU on different peers remain distinct Woo products')
    client, html, fields = prepared('hub',[projection[keys[0]]['id'],projection[key_b]['id']])
    result = buy('hub',client,fields)
    check(result.get('result')=='success', 'Selected products from two peers can be purchased together')
    job = wait_job('checkout-'+fields['bl_attempt'],'committed')
    check(set(job['supplier_orders'])=={'mock-a','mock-b'} and len(job['plan']['packages'])==2
          and sum(p['cod_minor'] for p in job['plan']['packages'])==18000,
          'Equal location names never merge independent suppliers or duplicate COD')
    check(api('supplier','catalog')['items'][keys[0]]['quantity']==7 and api('supplier_b','catalog')['items'][key_b]['quantity']==7,
          'Both different source databases deduct exactly one unit')
    receipt = client.open(result['redirect'],timeout=40).read().decode()
    nonce = Inputs.parse(receipt)['bl_cancel']
    client.open(result['redirect'],urllib.parse.urlencode({'bl_cancel':nonce}).encode(),timeout=40).close()
    wait_job(job['reference'],'cancelled')
    check(api('supplier','catalog')['items'][keys[0]]['quantity']==8 and api('supplier_b','catalog')['items'][key_b]['quantity']==8,
          'Cancellation restores stock on both separate suppliers')
    phase('supplier','sku',BL_SELECTED_ID=str(seed['ids'][0]),BL_SELECTED_SKU='SEL-CHANGED')
    until(lambda: api('hub','jobs').get('source_sync_failed'))
    check(True, 'A source identity change makes the selected catalogue fail closed')
    refused(lambda: api('hub','jobs',{'reference':'stale-catalogue-'+secrets.token_hex(5),'cart':{keys[0]:1}}),409,
            'No new reservation is queued from a failed catalogue snapshot')
    phase('supplier','sku',BL_SELECTED_ID=str(seed['ids'][0]),BL_SELECTED_SKU='SEL-WAX')
    until(lambda: api('hub','jobs').get('source_sync_failed') is None)
    check(True, 'A fresh verified snapshot reopens the catalogue')
    session = admin('supplier_b')
    url = origins['supplier_b'] + '/wp-admin/admin.php?page=barberland-selected-catalogue'
    html = session.open(url,timeout=60).read().decode()
    Forms.parse(html).click(session,url,'Spremi odabir',bl_selected_items='').read()
    until(lambda: key_b not in api('hub','jobs')['catalogue'])
    check(api('hub','projection')['products'][key_b]['quantity']==0 and api('hub','jobs/'+job['reference'])['status']=='cancelled',
          'Delisting removes the product from sale, sets local stock zero, and retains order history')
    report={'passed':checks,'selected_catalogue':True,'hpos':os.getenv('BARBERLAND_NATIVE_HPOS')=='1','production_requests':0}
    (args.output/'selected-catalogue.json').write_text(json.dumps(report,indent=2)+'\n')
    print(json.dumps(report),flush=True)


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

    if args.selected_catalogue:
        selected_catalogue()
        return

    def first_projection():
        # Freshly started local PHP workers can stall briefly on Windows; only the first read retries.
        try:
            return api('hub', 'projection')['products']
        except (TimeoutError, urllib.error.URLError):
            return None

    projection = until(first_projection, timeout=240)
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
    candidate = pilot_candidate(projection) if args.pilot_rc else None
    scan_conflict = scan_during_cancellation(projection) if args.pilot_rc and os.getenv('BARBERLAND_POC_FAULT_DIR') else None
    api_tracking = (mygls_api_tracking(ref + '-mygls-api') if args.pilot_rc and os.getenv('BARBERLAND_POC_FAULT_DIR')
                    and os.getenv('BARBERLAND_NATIVE_ADMIN_PASSWORDS') else None)
    erp_replay = replay_stale_erp_stock(ref + '-erp-replay') if args.erp_replay else None
    erp_guard = guarded_erp_stock(ref + '-erp-guard') if args.erp_guard else None
    report = {'pilot_candidate': candidate, 'scan_during_cancellation': scan_conflict, 'mygls_api_tracking': api_tracking, 'race_winner': race_winner, 'erp_replay': erp_replay, 'erp_guard': erp_guard, 'cod_remittance': args.cod_remittance, 'invoice_boundary': pilot, 'invoice_rest': invoice_rest, 'passed': checks, 'wordpress_checkout': 'classic guest checkout using loopback', 'wordpress_peers': len(origins), 'native_stock': True, 'hpos': os.getenv('BARBERLAND_NATIVE_HPOS') == '1', 'production_requests': 0}
    (args.output / 'classic-checkout.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps(report), flush=True)


process = subprocess.Popen(
    ['node', 'tools/start-peers.mjs', str(args.config.resolve())], cwd=repo,
    env={**os.environ, **({'BARBERLAND_STOCK_BARRIER': str(args.race_barrier.resolve())} if args.race_barrier else {})},
    stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, encoding='utf-8', errors='replace',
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
    if os.name == 'nt':
        # Windows has no process groups for the launcher's PHP servers; end the whole tree.
        subprocess.run(['taskkill', '/T', '/F', '/PID', str(process.pid)], capture_output=True)
    process.terminate()
    try:
        process.wait(timeout=15)
    except subprocess.TimeoutExpired:
        process.kill()
