"""Runs the real PHP code on a temporary SQLite database. Needs php in the PATH."""
import hashlib
import http.cookiejar
import json
import shutil
import socket
import sqlite3
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

import pytest

SERVER = Path(__file__).parents[1]
KEY, PASSWORD = "device-key", "test-password"


@pytest.fixture(scope="module")
def site(tmp_path_factory):
    if not shutil.which("php"):
        pytest.skip("php is not installed")
    d = tmp_path_factory.mktemp("site")
    shutil.copytree(SERVER, d / "s", ignore=shutil.ignore_patterns("tests", "config.php"))
    db = sqlite3.connect(d / "t.db")
    db.executescript((SERVER / "schema.sql").read_text())
    h = hashlib.pbkdf2_hmac("sha256", PASSWORD.encode(), b"salt", 200000).hex()
    (d / "s" / "config.php").write_text(f"<?php return ['db_dsn'=>'sqlite:{d}/t.db','db_user'=>null,'db_pass'=>null,'pass_salt'=>'salt','pass_hash'=>'{h}',"
                                        f"'devices'=>['pi'=>'{hashlib.sha256(KEY.encode()).hexdigest()}']];")
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]
    p = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(d / "s")], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(50):
        try:
            socket.create_connection(("127.0.0.1", port), 1).close()
            break
        except OSError:
            time.sleep(0.1)
    yield f"http://127.0.0.1:{port}", db
    p.terminate()


def call(url, data=None, key=None, opener=urllib.request):
    r = urllib.request.Request(url, data, {"X-Device-Key": key} if key else {})
    try:
        with (opener.urlopen if opener is urllib.request else opener.open)(r) as a:
            return a.status, a.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


def send(site, records, key=KEY):
    code, body = call(site[0] + "/api/ingest.php", json.dumps({"records": records}).encode(), key)
    return code, json.loads(body)


def login(site, password):
    o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    return o, call(site[0] + "/", urllib.parse.urlencode({"password": password}).encode(), opener=o)[1]


def rec(n, type_, **v):
    return {"uid": f"{n:032x}", "type": type_, "session": "s1", "ts": int(time.time() * 1000), **v}


COUNT = dict(approach="N", car=1, motorcycle=2, bus=0, truck=0, pcu=1.8)


def test_ingest_checks_key_values_and_duplicates(site):
    assert send(site, [], "wrong")[0] == 401
    bad = [rec(2, "counts", **{**COUNT, "car": -1}), rec(3, "counts", **{**COUNT, "approach": "<b>"}), {**rec(4, "counts", **COUNT), "ts": 5}, 7]
    code, r = send(site, [rec(1, "counts", **COUNT), *bad])
    assert code == 200 and r["saved"] == 1 and [x["index"] for x in r["rejected"]] == [1, 2, 3, 4]
    assert send(site, [rec(1, "counts", **COUNT)])[1]["saved"] == 0


def test_data_needs_login(site):
    assert call(site[0] + "/api/data.php")[0] == 401 and call(site[0] + "/api/export.php?table=counts")[0] == 401
    assert "Wrong password" in login(site, "no")[1]


def test_dashboard_data_and_export(site):
    send(site, [rec(10, "health", fps=7.5, cpu_temp=60, mem_pct=40, pending=0, signal1="green", signal2="red"),
                rec(11, "decisions", plan="fallback", cycle_s=60, green1_s=26, green2_s=26, latency_ms=12)])
    o, page = login(site, PASSWORD)
    assert "Log out" in page
    d = json.loads(call(site[0] + "/api/data.php?minutes=0", opener=o)[1])
    assert d["session"] == "s1" and float(d["latency"]["p95"]) == 12 and int(d["approaches"][0]["motorcycle"]) == 2
    csv = call(site[0] + "/api/export.php?table=counts&session=s1", opener=o)[1]
    assert csv.startswith("time_kigali,session") and len(csv.strip().splitlines()) == 2


def test_login_locks_after_ten_failures(site):
    site[1].execute("DELETE FROM login_attempts")
    site[1].commit()
    pages = [login(site, "no")[1] for _ in range(11)]
    assert "Wrong password" in pages[9] and "Too many" in pages[10] and "Too many" in login(site, PASSWORD)[1]
