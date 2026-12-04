"""Checks the Extended Service Rates extension through a running Fleetbase API.

Usage: python3 api_smoke.py <api base url> <extension checkout> <credentials out file>

Run after api/deploy.sh. It signs up the first user (who becomes the administrator), then uses
the extension's console endpoints the way the Rating page does: the form, saving a profile, a
refused save, the profile list and a quote preview, whose lines must match the worked example in
server/tests/WorkedExamplesTest.php. Then it makes the profile the company's default, creates an order
without a quote and waits for the queued automatic rating (see check_automatic_rating). It writes the user's email and password for the console
check. Python's standard library only.
"""

import json
import os
import secrets
import shlex
import subprocess
import sys
import time
import urllib.error
import urllib.request

PREFIX = "/extended-service-rates/int/v1/admin"


def call(base, method, path, body=None, token=None):
    """Sends a JSON request and returns the status and the decoded body."""
    data = None if body is None else json.dumps(body).encode()
    request = urllib.request.Request(base + path, data=data, method=method)
    request.add_header("Accept", "application/json")
    request.add_header("Content-Type", "application/json")
    if token:
        request.add_header("Authorization", "Bearer " + token)
    try:
        with urllib.request.urlopen(request, timeout=60) as response:
            status, raw = response.status, response.read()
    except urllib.error.HTTPError as error:
        status, raw = error.code, error.read()
    try:
        return status, json.loads(raw or b"null")
    except ValueError:
        return status, raw.decode(errors="replace")[:2000]


def expect(condition, message, detail=None):
    """Prints ok, or prints the failure and its detail and exits."""
    if not condition:
        print("FAIL: " + message)
        if detail is not None:
            print(json.dumps(detail, indent=2)[:4000] if not isinstance(detail, str) else detail)
        sys.exit(1)
    print("ok   " + message)


def find_all(value, key):
    """Returns every value stored under key anywhere in decoded JSON."""
    found = []
    if isinstance(value, dict):
        for name, child in value.items():
            if name == key:
                found.append(child)
            found += find_all(child, key)
    elif isinstance(value, list):
        for child in value:
            found += find_all(child, key)
    return found


def drain_queue():
    """Runs the command in SMOKE_QUEUE_DRAIN, if set, so a missing worker cannot stall the check."""
    command = os.environ.get("SMOKE_QUEUE_DRAIN")
    if command:
        subprocess.run(shlex.split(command), check=False, timeout=120)


def check_automatic_rating(base, token):
    """Puts a customer on the default profile, creates an order with no quote and checks what the queue made.

    The order must get a purchase rate whose quote carries meta.extended_service_rates and items
    adding up to its amount. When Ledger is installed (its invoice route answers) the order's
    invoice items must carry meta.billing_code.
    """
    # Settings and the customer take the profile's key, not its uuid (Admin/Settings.php, CustomerController@save).
    status, body = call(base, "PUT", PREFIX + "/settings", {
        "default_profile": "ci-example", "order_rating_enabled": True,
    }, token=token)
    expect(status == 200, "the default profile is set and automatic rating is on", [status, body])

    status, body = call(base, "POST", "/int/v1/contacts", {
        "name": "CI customer", "type": "customer", "email": "rating-ci-customer@unchartedwaters.dev", "phone": "+14155552672",
    }, token=token)
    contacts = find_all(body, "public_id")
    contact_uuid = (find_all(body, "uuid") or [None])[0]
    expect(status in (200, 201) and contacts and contact_uuid, "a customer contact is created", [status, body])

    status, body = call(base, "PUT", PREFIX + "/customers/" + contact_uuid, {"profile": "ci-example"}, token=token)
    expect(status == 200, "the customer is put on the profile", [status, body])

    # Public API (Fleet-Ops v1 POST /orders): customer is the contact's public_id. The profile has two
    # service rates, so the order names one in meta.extended_service_rates.service_rate.
    place = lambda lat, lng: {"name": "CI place", "latitude": lat, "longitude": lng, "country": "US"}
    status, body = call(base, "POST", "/v1/orders", {
        "type": "transport",
        "customer": contacts[0],
        "payload": {"pickup": place(40.7128, -74.0060), "dropoff": place(40.7306, -73.9352),
                    "entities": [{"name": "Parcel", "weight": 5, "weight_unit": "kg"}]},
        "meta": {"extended_service_rates": {"service_rate": "distance"}},
    }, token=token)
    public_id = body.get("id") if isinstance(body, dict) else None
    expect(status in (200, 201) and public_id, "an order is created without a quote", [status, body])
    # The public resource hides uuid; the internal one finds an order by uuid or public_id.
    status, body = call(base, "GET", "/int/v1/orders/" + public_id, token=token)
    order_uuid = (find_all(body, "uuid") or [None])[0]
    expect(status == 200 and order_uuid, "the order is found for its uuid", [status, body])

    purchase, deadline = None, time.time() + 120
    while time.time() < deadline:
        drain_queue()
        status, body = call(base, "GET", "/int/v1/orders/" + order_uuid, token=token)
        rate = next((r for r in find_all(body, "purchase_rate") if isinstance(r, dict) and r.get("uuid")), None)
        if rate:
            purchase = rate
            break
        time.sleep(5)
    expect(purchase is not None, "the order gets a purchase rate from the queue", [status, body])

    quote = purchase.get("service_quote") or {}
    meta = quote.get("meta") or {}
    # Fleet-Ops 0.9 serialises item amounts as strings; compare them as integers.
    amounts = [int(item.get("amount")) for item in quote.get("items") or []]
    expect(isinstance(meta, dict) and "extended_service_rates" in meta,
           "the purchased quote carries meta.extended_service_rates", quote)
    expect(amounts and sum(amounts) == quote.get("amount") == purchase.get("amount"),
           "the quote's items add up to the amount", quote)

    status, body = call(base, "GET", "/ledger/int/v1/invoices?order_uuid=" + order_uuid, token=token)
    if status == 200:
        invoices = body.get("invoices", []) if isinstance(body, dict) else []
        items = [item for invoice in invoices for item in invoice.get("items") or []]
        expect(items and all(isinstance(item.get("meta"), dict) and item["meta"].get("billing_code")
                             for item in items),
               "the invoice's items carry meta.billing_code", invoices)
    else:
        print("skip Ledger invoice check (the invoice route answered %s)" % status)


def main():
    """Runs the checks in order; each one needs the ones before it."""
    base, repo, credentials_path = sys.argv[1].rstrip("/"), sys.argv[2], sys.argv[3]
    with open(repo + "/server/tests/Fixtures/example-profile.json", encoding="utf-8") as handle:
        definition = json.load(handle)

    status, body = call(base, "GET", PREFIX + "/profiles")
    expect(status == 401, "the profile list refuses a request without a session", [status, body])

    email = "rating-ci@unchartedwaters.dev"
    password = secrets.token_urlsafe(18) + "Aa1!"
    status, body = call(base, "POST", "/int/v1/onboard/create-account", {
        "name": "Rating CI",
        "email": email,
        "phone": "+14155552671",
        "password": password,
        "password_confirmation": password,
        "organization_name": "Rating CI Co",
    })
    token = body.get("token") if isinstance(body, dict) else None
    expect(status == 200 and token,
           "the first sign-up returns an administrator's token", [status, body])
    with open(credentials_path, "w", encoding="utf-8") as handle:
        json.dump({"email": email, "password": password}, handle)

    status, body = call(base, "GET", PREFIX + "/form", token=token)
    expect(status == 200 and isinstance(body, dict) and body,
           "the profile form loads", [status, body])

    status, body = call(base, "POST", PREFIX + "/profiles", {
        "key": "ci-example", "name": "CI example", "definition": {"currency": "USD"},
    }, token=token)
    expect(status == 422, "an incomplete profile is refused", [status, body])

    status, body = call(base, "POST", PREFIX + "/profiles", {
        "key": "ci-example", "name": "CI example", "definition": definition,
    }, token=token)
    expect(status == 201 and isinstance(body, dict) and body.get("key") == "ci-example",
           "the example profile is saved", [status, body])

    status, body = call(base, "GET", PREFIX + "/profiles", token=token)
    keys = json.dumps(body)
    expect(status == 200 and '"ci-example"' in keys,
           "the profile list shows the saved profile", [status, body])

    status, body = call(base, "GET", PREFIX + "/profiles/ci-example", token=token)
    expect(status == 200, "the saved profile opens", [status, body])

    # WorkedExamplesTest: 'a distance order raised to the minimum distance'.
    status, body = call(base, "POST", PREFIX + "/preview", {
        "profile": "ci-example",
        "service_rate": "distance",
        "pickup_at": "2027-03-03T10:00:00",
        "timezone": "UTC",
        "distance_meters": 7000,
        "attributes": {},
        "entities": [{"type": None, "weight": 42, "weight_unit": "kg"}],
        "manual_charges": [],
    }, token=token)
    quote = body.get("quote") if isinstance(body, dict) else None
    expect(status == 200 and isinstance(quote, dict), "the preview returns a quote", [status, body])
    lines = [[line["product"], line["name"], line["quantity"], line["unit_amount"], line["amount"]]
             for line in quote["lines"]]
    worked_example = [
        ["DISTANCE", "Distance (10 km)", 1, 3500, 3500],
        ["PARCEL", "Parcel fee (12 kg)", 1, 480, 480],
        ["PERCENT", "Percentage subtotal fee (11% of 4.80)", 1, 53, 53],
    ]
    matches = lines == worked_example and quote["total"] == 4033 and quote["currency"] == "USD"
    expect(matches, "the quote matches the worked example (USD 40.33)", quote)

    check_automatic_rating(base, token)

    print("API checks passed.")


main()
