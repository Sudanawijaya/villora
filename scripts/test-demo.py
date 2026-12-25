"""HTTP regression for the isolated Villora demo server (loopback only)."""
import json
import uuid
from http.cookiejar import CookieJar
from urllib.error import HTTPError
from urllib.parse import unquote, urlencode
from urllib.request import HTTPCookieProcessor, Request, build_opener

BASE = "http://127.0.0.1:8888"
APP = "/app/aruna-demo/"
API = "/api/v1/reservations"


class Tour:
    def __init__(self):
        self.cookies = CookieJar()
        self.http = build_opener(HTTPCookieProcessor(self.cookies))
        self.send("/demo")
        self.control("start")

    def send(self, path, data=None, method=None, form=False):
        headers = {"Accept": "text/html" if form else "application/json"}
        body = None
        if data is not None:
            token = next(c.value for c in self.cookies if c.name == "XSRF-TOKEN")
            headers["X-XSRF-TOKEN"] = unquote(token)
            headers["Idempotency-Key"] = uuid.uuid4().hex
            if form:
                body = urlencode(data).encode()
            else:
                headers["Content-Type"] = "application/json"
                body = json.dumps(data).encode()
        req = Request(BASE + path, body, headers, method=method)
        with self.http.open(req, timeout=20) as res:
            raw = res.read()
            if raw and res.headers.get_content_type() == "application/json":
                return json.loads(raw)
            return raw.decode()

    def control(self, action, **args):
        return self.send("/demo/" + action, args, form=True)

    def tasks(self):
        self.control("clean")
        return self.send(APP + "tasks")["tasks"]


a, b = Tour(), Tour()
task = a.tasks()[0]
for step in ("start", "finish"):
    a.send(APP + "tasks/" + task["id"], {"action": step, "version": task["version"]}, "PATCH")
    task["version"] += 1
assert b.tasks()[0]["id"] != task["id"]
assert b.tasks()[0]["status"] == "open"
a.control("guest")
unit = next(u for u in a.send("/api/v1/sites/aruna-demo/availability?check_in=2027-07-10&check_out=2027-07-13&guests=2")["units"]
            if u["name"] == "Teratai Pool Villa")
offer = a.send("/api/v1/quotes", dict(slug="aruna-demo", unit_id=unit["id"],
               check_in="2027-07-10", check_out="2027-07-13", guests=2))
assert offer["total_idr"] == 6200000
booking = a.send(API, dict(quote_id=offer["quote_id"], accepted_policy_version=1,
                 consent=True, guest=dict(name="Nia Demo", email="nia@example.test")))
url = API + "/" + booking["id"]
a.send(url + "/payments", {"method": "QRIS"})
success = a.send(url)["simulation"]["success"]
a.send(success, {})
a.send(success, {})
assert len(a.send(url)["payments"]) == 1
a.control("clock", day=10)
a.control("desk")
visit = APP + "reservations/" + booking["id"]
a.send(visit + "/check-in", {"identity": True})
a.control("clock", day=13)
a.send(visit + "/check-out", {})
a.control("owner")
assert any(t["status"] == "open" for t in a.send(APP + "tasks")["tasks"])
prop = a.send(APP + "tasks")["property"]["id"]
a.control("toggle")
answer = a.send("/api/v1/sites/aruna-demo/insights/messages", {"property": prop, "from": "2027-06-28", "to": "2027-07-01", "message": "Kenapa okupansi berubah?"})
assert answer["current"]["occupancy"] == 60 and answer["model"] == "local"
assert a.send(APP + "reports?from=2027-07-10&to=2027-07-13")["report"]["occupied"] == 3
try:
    a.control("reset")
    raise AssertionError("Reset without confirmation")
except HTTPError as exc:
    assert exc.code == 409
other = b.tasks()[0]["id"]
a.control("reset", confirm=1)
assert a.tasks()[0]["status"] == "open"
assert b.tasks()[0]["id"] == other
a.control("guest")
try:
    a.send(url)
    raise AssertionError("Old reservation still accessible")
except HTTPError as exc:
    assert exc.code == 404
print("PASS: two sessions, turnover, payment replay, visits, reports and reset")
