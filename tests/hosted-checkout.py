"""Verify three distinct guest invitations against the authorized Barberland test checkout."""
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
import http.cookiejar
import json
import sys
from threading import Barrier
from time import monotonic
from urllib.parse import urlencode, urlsplit
from urllib.request import build_opener, HTTPCookieProcessor, HTTPRedirectHandler, Request


ORIGIN = "https://barberland.hr"
CHECKOUT = ORIGIN + "/?wc-ajax=checkout"
RECEIPT = ORIGIN + "/?bl_test_receipt=1"


class SameSiteRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        require_origin(newurl)
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def require_origin(url):
    parsed = urlsplit(url)
    if (parsed.scheme, parsed.netloc) != ("https", "barberland.hr"):
        raise ValueError("Unexpected checkout origin.")


class HiddenInputs(HTMLParser):
    def __init__(self, source):
        super().__init__()
        self.values = {}
        self.feed(source)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "input" and attrs.get("type") == "hidden" and attrs.get("name"):
            self.values[attrs["name"]] = attrs.get("value", "")


def call(client, url, fields=None):
    require_origin(url)
    payload = urlencode(fields).encode() if fields is not None else None
    with client.open(Request(url, data=payload, headers={"User-Agent": "Barberland checkout verification"}), timeout=70) as response:
        return response.read().decode()


def prepare(url):
    client = build_opener(SameSiteRedirect(), HTTPCookieProcessor(http.cookiejar.CookieJar()))
    html = call(client, url)
    fields = HiddenInputs(html).values
    if "woocommerce-process-checkout-nonce" not in fields:
        raise AssertionError("Native WooCommerce classic checkout nonce not found.")
    return client, {
        "woocommerce-process-checkout-nonce": fields["woocommerce-process-checkout-nonce"],
        "payment_method": "barberland_hosted_test_cod",
        "terms": "1",
    }


def buy(buyer, barrier=None):
    if barrier is not None:
        barrier.wait(timeout=10)
    started = monotonic()
    result = json.loads(call(buyer[0], CHECKOUT, buyer[1]))
    return result, [started, monotonic()]


def cancel(buyer, response):
    redirect = response.get("redirect")
    if redirect != RECEIPT:
        raise AssertionError("Unexpected checkout redirect.")
    html = call(buyer[0], redirect)
    if "checkout_confirmed" not in html:
        raise AssertionError("Checkout receipt did not confirm the remote order.")
    nonce = HiddenInputs(html).values["_wpnonce"]
    cancelled = call(buyer[0], redirect, {"_wpnonce": nonce, "bl_cancel": "1"})
    assert "cancelled" in cancelled and "Zaliha nakon otkaza: 1" in cancelled
    return html


invitations = [line.strip() for line in sys.stdin if line.strip()]
if len(invitations) != 3 or len(set(invitations)) != 3:
    raise SystemExit("Supply three distinct private staging invitations on standard input.")

first, second = [prepare(url) for url in invitations[:2]]
barrier = Barrier(2)
with ThreadPoolExecutor(max_workers=2) as pool:
    requests = [pool.submit(buy, buyer, barrier) for buyer in (first, second)]
    outcomes = [request.result() for request in requests]
accepted = [i for i, (result, _) in enumerate(outcomes) if result.get("result") == "success"]
if len(accepted) != 1:
    print(json.dumps({"race": [
        {"result": result.get("result"), "pilot_receipt": result.get("redirect") == RECEIPT,
         "messages": result.get("messages", "")[:400]} for result, _ in outcomes
    ]}, ensure_ascii=False))
    raise AssertionError("Exactly one purchase should be accepted.")
winner = accepted[0]
try:
    blocked = outcomes[1 - winner][0]
    assert blocked.get("result") == "failure" and "Zadnji komad više nije raspoloživ" in blocked.get("messages", "")
    assert max(times[0] for _, times in outcomes) < min(times[1] for _, times in outcomes)
finally:
    cancel([first, second][winner], outcomes[winner][0])
print(json.dumps({"simultaneous_last_unit": "one accepted, one unavailable", "stock_after_cancellation": 1}), flush=True)

retry = prepare(invitations[2])
interrupted, _ = buy(retry)
assert interrupted.get("result") == "failure" and "Simuliran prekid" in interrupted.get("messages", "")
recovered, _ = buy(retry)
assert recovered.get("result") == "success"
cancel(retry, recovered)
print(json.dumps({"after_interruption": "same invitation confirmed and cancelled", "stock_after_cancellation": 1}), flush=True)
