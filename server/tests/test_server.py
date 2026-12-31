"""Runs the real PHP code on a temporary SQLite database. Needs php in the PATH.
With TEST_MYSQL="host;database;user;password" the same tests run on that (empty) MySQL database."""
import html
import http.cookiejar
import json
import os
import re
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
CODE, PASSWORD = "a-setup-code-123", "admin-password-1"


class Browser:
    """Keeps cookies and sends the hidden form token, like a real browser."""
    def __init__(self, url):
        self.url, self.o = url, urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def get(self, path, data=None, headers={}):
        try:
            with self.o.open(urllib.request.Request(self.url + path, data, headers)) as a:
                self.at, self.page = a.url[len(self.url):], a.read().decode()
                return a.status
        except urllib.error.HTTPError as e:
            self.page = e.read().decode()
            return e.code

    def post(self, path, **f):
        self.get(path)
        t = re.search(r'name="csrf" value="(\w+)"', self.page)
        return self.get(path, urllib.parse.urlencode({"csrf": t[1] if t else "", **f}).encode())

    def login(self, user, password):
        self.post("/login.php", username=user, password=password)
        return self

    def secret(self):
        return html.unescape(re.search(r'<pre id="secret">(.*?)</pre>', self.page, re.S)[1]).strip()

    def id_of(self, user):
        return re.search(rf'<td>{user}</td>.*?name="id" value="(\w+)"', self.page, re.S)[1]


class Site:
    def __init__(self, d):
        self.dir = d / "s"
        shutil.copytree(SERVER, self.dir, ignore=shutil.ignore_patterns("tests", "config.php"))
        my = os.environ.get("TEST_MYSQL")
        if my:
            h, n, u, p = my.split(";")
            db = f"'db_host'=>'{h}','db_name'=>'{n}','db_user'=>'{u}','db_pass'=>'{p}'"
        else:
            db = f"'db_dsn'=>'sqlite:{d}/t.db'"
        (self.dir / "config.php").write_text(f"<?php return [{db},'setup_code'=>'{CODE}','force_https'=>false];")
        with socket.socket() as s:
            s.bind(("127.0.0.1", 0))
            port = s.getsockname()[1]
        self.url = f"http://127.0.0.1:{port}"
        self.p = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(self.dir)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(50):
            try:
                socket.create_connection(("127.0.0.1", port)).close()
                break
            except OSError:
                time.sleep(0.1)

    def php(self, code):
        return subprocess.run(["php", "-r", "require 'lib.php'; " + code], cwd=self.dir, capture_output=True, text=True, check=True).stdout

    def send(self, records, key=None):
        b = Browser(self.url)
        code = b.get("/api/ingest.php", json.dumps({"records": records}).encode(), {"X-Device-Key": key or self.key})
        return code, json.loads(b.page)


@pytest.fixture(scope="module")
def site(tmp_path_factory):
    if not shutil.which("php"):
        pytest.skip("php is not installed")
    s = Site(tmp_path_factory.mktemp("site"))
    yield s
    s.p.terminate()


@pytest.fixture(scope="module")
def admin(site):
    """The first administrator, made through the setup page, and one device."""
    b = Browser(site.url)
    b.get("/")
    assert b.at == "/setup.php"
    f = dict(name="Test Admin", username="Boss", password=PASSWORD, repeat=PASSWORD)
    b.post("/setup.php", code="wrong", **f)
    assert "setup code is not" in b.page
    b.post("/setup.php", code=CODE, **{**f, "repeat": "something-else"})
    assert "different" in b.page
    b.post("/setup.php", code=CODE, **f)
    assert b.at == "/admin.php" and "The dashboard is ready" in b.page
    b.post("/admin.php", do="add_device", name="pi5-01")
    env = dict(x.split("=", 1) for x in b.secret().splitlines())
    assert env["DASHBOARD_URL"] == site.url
    site.key = env["DEVICE_KEY"]
    b.get("/admin.php")
    assert site.key not in b.page
    return b


@pytest.fixture(autouse=True)
def no_lock(site, admin):
    site.php("run('DELETE FROM login_attempts');")


def rec(n, type_, session="s1", **v):
    return {"uid": f"{n:032x}", "type": type_, "session": session, "ts": int(time.time() * 1000), **v}


COUNT = dict(approach="N", car=1, motorcycle=2, bus=0, truck=0, pcu=1.8)
HEALTH = dict(fps=7.5, cpu_temp=60, mem_pct=40, pending=0, signal1="green", signal2="red")


def new_user(site, admin, name, role="viewer"):
    """An account that has already replaced its temporary password."""
    admin.post("/admin.php", do="add_user", name="Some Person", username=name, role=role)
    temp, b = admin.secret(), Browser(site.url)
    b.login(name, temp).post("/account.php", old=temp, password=f"{name}-password", repeat=f"{name}-password")
    return b


def test_setup_runs_only_once(site):
    b = Browser(site.url)
    b.get("/setup.php")
    assert b.at == "/login.php"


def test_config_mistakes_are_explained(site):
    conf = site.dir / "config.php"
    good = conf.read_text()
    try:
        for text, message in [((SERVER / "config.sample.php").read_text(), "db_name, db_user, db_pass, setup_code"), ("<?php return ['a' => 'b' 'c'];", "typing mistake")]:
            conf.write_text(text)
            b = Browser(site.url)
            assert b.get("/") == 500 and message in b.page
        conf.unlink()
        assert b.get("/") == 500 and "config.php is missing" in b.page
        assert b.get("/api/ingest.php", b"{}", {"X-Device-Key": "x"}) == 500 and b.page.startswith("config.php is missing.")
    finally:
        conf.write_text(good)


def test_ingest_checks_key_values_and_duplicates(site):
    assert site.send([], "wrong")[0] == 401
    bad = [rec(2, "counts", **{**COUNT, "car": -1}), rec(3, "counts", **{**COUNT, "approach": "<b>"}), {**rec(4, "counts", **COUNT), "ts": 5}, 7]
    code, r = site.send([rec(1, "counts", **COUNT), *bad])
    assert code == 200 and r["saved"] == 1 and [x["index"] for x in r["rejected"]] == [1, 2, 3, 4]
    assert site.send([rec(1, "counts", **COUNT)])[1]["saved"] == 0


def test_everything_needs_login(site):
    b = Browser(site.url)
    assert b.get("/api/data.php") == 401 and b.get("/api/export.php?table=counts") == 401
    for p in ["/", "/admin.php", "/account.php"]:
        b.get(p)
        assert b.at == "/login.php"
    b.login("boss", "not-the-password")
    assert "Wrong username or password" in b.page
    b.login("nobody", "not-the-password")
    assert "Wrong username or password" in b.page


def test_dashboard_data_and_export(site, admin):
    site.send([rec(10, "health", **HEALTH), rec(11, "decisions", plan="fallback", cycle_s=60, green1_s=26, green2_s=26, latency_ms=12)])
    admin.get("/")
    assert "Log out" in admin.page
    admin.get("/api/data.php?minutes=0")
    d = json.loads(admin.page)
    assert d["session"] == "s1" and float(d["latency"]["p95"]) == 12 and int(d["approaches"][0]["motorcycle"]) == 2
    admin.get("/api/export.php?table=counts&session=s1")
    assert admin.page.startswith("time_kigali,session") and len(admin.page.strip().splitlines()) == 2


def test_new_user_must_replace_the_temporary_password(site, admin):
    admin.post("/admin.php", do="add_user", name="Marie Uwase", username="marie", role="viewer")
    temp, b = admin.secret(), Browser(site.url)
    b.login("Marie", temp)
    assert b.at == "/account.php" and b.get("/api/data.php") == 401
    b.get("/")
    assert b.at == "/account.php"
    b.post("/account.php", old=temp, password="short", repeat="short")
    assert "10 to 72" in b.page
    b.post("/account.php", old=temp, password="maries-password", repeat="maries-password")
    assert "was changed" in b.page and b.get("/api/data.php") == 200
    admin.post("/admin.php", do="add_user", name="Other", username="marie", role="viewer")
    assert "already exists" in admin.page


def test_viewer_cannot_administer(site, admin):
    b = new_user(site, admin, "viewer1")
    assert "admin.php" not in (b.get("/"), b.page)[1]
    assert b.get("/admin.php") == 403
    token = re.search(r'name="csrf" value="(\w+)"', (b.get("/"), b.page)[1])[1]
    f = {"csrf": token, "do": "add_user", "name": "Bad", "username": "bad-user", "role": "admin"}
    assert b.get("/admin.php", urllib.parse.urlencode(f).encode()) == 403
    admin.get("/admin.php")
    assert "bad-user" not in admin.page


def test_forms_need_the_token(site, admin):
    f = {"do": "add_user", "name": "Bad", "username": "bad-user", "role": "admin"}
    assert admin.get("/admin.php", urllib.parse.urlencode(f).encode()) == 400
    admin.get("/admin.php")
    assert "bad-user" not in admin.page


def test_block_reset_role_and_delete_act_at_once(site, admin):
    b = new_user(site, admin, "eric")
    admin.get("/admin.php")
    i = admin.id_of("eric")
    admin.post("/admin.php", do="role", id=i, role="admin")
    assert b.get("/admin.php") == 200
    admin.post("/admin.php", do="role", id=i, role="viewer")
    assert b.get("/admin.php") == 403
    admin.post("/admin.php", do="block", id=i)
    assert b.get("/api/data.php") == 401
    assert "Wrong username" in b.login("eric", "eric-password").page
    admin.post("/admin.php", do="unblock", id=i)
    assert b.login("eric", "eric-password").at == "/"
    admin.post("/admin.php", do="reset", id=i)
    assert b.get("/api/data.php") == 401 and b.login("eric", admin.secret()).at == "/account.php"
    admin.post("/admin.php", do="delete_user", id=i)
    assert b.get("/api/data.php") == 401 and "eric</td>" not in admin.page.split('id="devices"')[0]


def test_admin_cannot_lock_themselves_out(site, admin):
    i = site.php("echo rows(\"SELECT id FROM users WHERE username = 'boss'\")[0]['id'];")
    for do in ["block", "delete_user", "role", "reset"]:
        admin.post("/admin.php", do=do, id=i, role="viewer")
        assert "your own account" in admin.page
    assert admin.get("/admin.php") == 200


def test_password_change_ends_other_logins(site, admin):
    a = new_user(site, admin, "twice")
    b = Browser(site.url).login("twice", "twice-password")
    a.post("/account.php", old="twice-password", password="another-password", repeat="another-password")
    assert a.get("/api/data.php") == 200 and b.get("/api/data.php") == 401


def test_device_key_can_be_replaced_and_stopped(site, admin):
    admin.post("/admin.php", do="add_device", name="pi5-02")
    old = admin.secret().split("DEVICE_KEY=")[1]
    assert site.send([], old)[0] == 200
    admin.post("/admin.php", do="new_key", name="pi5-02")
    new = admin.secret().split("DEVICE_KEY=")[1]
    assert site.send([], old)[0] == 401 and site.send([], new)[0] == 200
    admin.post("/admin.php", do="device_off", name="pi5-02")
    assert site.send([], new)[0] == 401 and site.send([])[0] == 200


def test_only_test_data_is_deleted(site, admin):
    site.send([rec(50, "health", session="demo-1", **HEALTH), rec(51, "health", session="real-1", **HEALTH)])
    admin.post("/admin.php", do="clear_demo")
    left = site.php("echo implode(',', array_column(rows('SELECT DISTINCT session FROM health'), 'session'));")
    assert "demo-1" not in left and "real-1" in left


def test_names_are_shown_safely(site, admin):
    admin.post("/admin.php", do="add_user", name="Jean d'Arc & Fils", username="jean", role="viewer")
    assert "Jean d&#039;Arc &amp; Fils" in admin.page
    admin.post("/admin.php", do="add_user", name="<script>x</script>", username="evil", role="viewer")
    assert "Enter the full name" in admin.page and "<script>x" not in admin.page


def test_login_locks_after_ten_failures(site, admin):
    pages = [Browser(site.url).login("boss", "not-it").page for _ in range(11)]
    assert "Wrong username" in pages[9] and "Too many" in pages[10] and "Too many" in Browser(site.url).login("boss", PASSWORD).page
