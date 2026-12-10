"""End-to-end HTTP smoke tests. Use against a fresh disposable demo database."""
from concurrent.futures import ThreadPoolExecutor
from http.cookiejar import CookieJar
import re
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, Request, build_opener

base = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8000").rstrip("/")

def client():
    return build_opener(HTTPCookieProcessor(CookieJar()))

def get(c, route="/"):
    with c.open(base + route, timeout=10) as response:
        return response.read().decode()

def token(html):
    return re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)

def post(c, **fields):
    with c.open(Request(base + "/", data=urlencode(fields).encode()), timeout=10) as response:
        return response.read().decode()

def count(page, name):
    return int(re.search(r'data-total="' + name + r'">(\d+)', page).group(1))

c = client()
page = get(c)
key = token(page)
assert count(page, "issued") == 6 and count(page, "admitted") == 2
page = post(c, csrf=key, action="check", code=" garba-001 ")
assert "Guest checked in" in page and count(page, "admitted") == 3
page = post(c, csrf=key, action="check", code="GARBA-001")
assert "Pass already used" in page and count(page, "admitted") == 3
assert "Pass not found" in post(c, csrf=key, action="check", code="GARBA-FFF")
assert "Check the pass code" in post(c, csrf=key, action="check", code="garbage")
assert "Check the guest details" in post(c, csrf=key, action="create", guest="Example Guest", tier="Other")
try:
    post(c, csrf="not-a-token", action="check", code="GARBA-006")
    raise AssertionError("Missing CSRF rejection")
except HTTPError as error:
    assert error.code == 403
page = post(c, csrf=key, action="create", guest="Demo <Guest>", tier="VIP")
assert "Pass created" in page and "Demo &lt;Guest&gt;" in page and count(page, "issued") == 7
code = re.search(r'GARBA-[0-9A-F]{8}', page).group()
assert "Demo &lt;Guest&gt;" in get(c, "/?" + urlencode({"q": code, "status": "waiting"}))
assert "No guests match" in get(c, "/?" + urlencode({"q": code, "status": "admitted"}))

def attempt(_):
    browser = client()
    return post(browser, csrf=token(get(browser)), action="check", code=code)

with ThreadPoolExecutor(max_workers=2) as pool:
    outcomes = list(pool.map(attempt, range(2)))
assert sum("Guest checked in" in x for x in outcomes) == 1
assert sum("Pass already used" in x for x in outcomes) == 1
assert count(get(c), "admitted") == 4
assert "Demo &lt;Guest&gt;" in get(c, "/?" + urlencode({"q": code, "status": "admitted"}))
print("PASS: seeding, check-in, duplicate rejection, invalid/unknown codes, pass creation, escaping, CSRF, filtering, and one admission across two clients.")
