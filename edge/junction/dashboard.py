"""Sends results from the Raspberry Pi to the online dashboard.

The controller is never blocked: each call only puts a record in memory. A background
thread stores it on the SD card and sends it. If the internet fails, records wait on the
card and are sent when the connection returns. Uses only the Python standard library."""
import json, os, queue, sqlite3, threading, time, urllib.error, urllib.request, uuid

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))      # the edge folder
from .config import PCU


def read_env(path=os.path.join(HERE, "dashboard.env")):
    with open(path, encoding="utf-8") as f:
        return dict(line.strip().split("=", 1) for line in f if "=" in line and not line.startswith("#"))


class DashboardClient:
    def __init__(self, session, url=None, key=None, buffer=os.path.join(HERE, "buffer.db"), every=5, pcu=None):
        env = {} if url and key else read_env()
        self.pcu = pcu or PCU
        self.url = (url or env["DASHBOARD_URL"]).rstrip("/") + "/api/ingest.php"
        self.key, self.session, self.path, self.every = key or env["DEVICE_KEY"], session, buffer, every
        self.q, self.stop, self.pending, self.last_error = queue.Queue(), threading.Event(), 0, None
        self.t = threading.Thread(target=self._run, daemon=True)
        self.t.start()

    # ---- call these from your program ----
    def counts(self, approach, car=0, motorcycle=0, bus=0, truck=0, ts=None):
        """Vehicles that crossed the line on one approach since the last call."""
        n = {"car": int(car), "motorcycle": int(motorcycle), "bus": int(bus), "truck": int(truck)}
        self._put("counts", ts, approach=approach, pcu=round(sum(self.pcu[k] * v for k, v in n.items()), 3), **n)

    def decision(self, plan, cycle_s, green1_s, green2_s, latency_ms, ts=None):
        """One control decision, at the end of each cycle."""
        self._put("decisions", ts, plan=plan, cycle_s=float(cycle_s), green1_s=float(green1_s), green2_s=float(green2_s), latency_ms=float(latency_ms))

    def sensors(self, temp_c=None, humidity=None, co_rel=None, no2_rel=None, nh3_raw=None, ts=None):
        """Every 10 s. co_rel and no2_rel are percent change since the start. Use None for a failed reading."""
        self._put("sensors", ts, temp_c=temp_c, humidity=humidity, co_rel=co_rel, no2_rel=no2_rel, nh3_raw=nh3_raw)

    def health(self, fps, signal1, signal2, cpu_temp=None, mem_pct=None, ts=None):
        """Every 5 s. fps is per camera view. Signals are 'red', 'amber' or 'green'."""
        self._put("health", ts, fps=fps, signal1=signal1, signal2=signal2, pending=self.pending,
                  cpu_temp=cpu_temp if cpu_temp is not None else _cpu_temp(), mem_pct=mem_pct if mem_pct is not None else _mem_pct())

    def close(self, timeout=20):
        """Send what is left. Anything unsent stays on the card for next time."""
        self.stop.set()
        self.t.join(timeout)

    # ---- internal ----
    def _put(self, type_, ts, **v):
        self.q.put({"uid": uuid.uuid4().hex, "type": type_, "session": self.session, "ts": int(ts if ts is not None else time.time() * 1000), **v})

    def _run(self):
        db = sqlite3.connect(self.path)
        db.execute("PRAGMA journal_mode=WAL")
        db.execute("CREATE TABLE IF NOT EXISTS outbox (id INTEGER PRIMARY KEY, body TEXT NOT NULL)")
        db.execute("CREATE TABLE IF NOT EXISTS rejected (reason TEXT, body TEXT)")
        wait = self.every
        while True:
            stopping = self.stop.wait(wait)
            new = []
            while not self.q.empty():
                new.append((json.dumps(self.q.get()),))
            with db:
                db.executemany("INSERT INTO outbox (body) VALUES (?)", new)
            ok = True
            while ok:
                batch = db.execute("SELECT id, body FROM outbox ORDER BY id LIMIT 200").fetchall()
                if not batch:
                    break
                ok = self._send(db, batch)
            self.pending = db.execute("SELECT COUNT(*) FROM outbox").fetchone()[0]
            wait = self.every if ok else min(60, wait * 2)
            if stopping:
                db.close()
                return

    def _send(self, db, batch):
        body = ('{"records":[' + ",".join(b for _, b in batch) + "]}").encode()
        req = urllib.request.Request(self.url, body, {"Content-Type": "application/json", "X-Device-Key": self.key, "User-Agent": "kigali-edge/1.0"})
        try:
            with urllib.request.urlopen(req, timeout=10) as r:
                answer = json.load(r)
            bad = answer["rejected"]
        except urllib.error.HTTPError as e:
            self.last_error = f"server answered {e.code}: {e.read(200).decode(errors='replace')}"
        except Exception as e:                      # no internet, timeout, unexpected page
            self.last_error = str(e)
        else:
            self.last_error = None
            with db:
                db.executemany("INSERT INTO rejected VALUES (?, ?)", [(x["reason"], batch[x["index"]][1]) for x in bad])
                db.executemany("DELETE FROM outbox WHERE id = ?", [(i,) for i, _ in batch])
            if bad:
                print("Dashboard rejected", len(bad), "records:", bad[0]["reason"])
            return True
        print("Dashboard not reached, data kept on the card:", self.last_error)
        return False


def _cpu_temp():
    try:
        with open("/sys/class/thermal/thermal_zone0/temp") as f:
            return round(int(f.read()) / 1000, 1)
    except (OSError, ValueError):
        return None


def _mem_pct():
    try:
        with open("/proc/meminfo") as f:
            m = {l.split(":")[0]: int(l.split()[1]) for l in f}
        return round(100 * (1 - m["MemAvailable"] / m["MemTotal"]), 1)
    except (OSError, ValueError, KeyError):
        return None
