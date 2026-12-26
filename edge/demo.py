"""Sends INVENTED data to test the dashboard:  python3 demo.py [minutes of history, default 60]
Sessions made here start with 'demo' and the dashboard labels them as test data."""
import math, os, random, sys, time
from junction.config import PCU
from junction.dashboard import DashboardClient, HERE, read_env

nums = [a for a in sys.argv[1:] if not a.startswith("--")]
minutes = float(nums[0]) if nums else 60
once = "--once" in sys.argv                          # send the history and stop
kw = {}
if "--local" in sys.argv:                            # the dashboard started by run_local.py
    L = os.path.join(HERE, "..", "local")
    e = read_env(os.path.join(L, "dashboard.env"))
    kw = {"url": e["DASHBOARD_URL"], "key": e["DEVICE_KEY"], "buffer": os.path.join(L, "buffer.db")}
c = DashboardClient("demo-" + time.strftime("%Y%m%d-%H%M%S"), **kw)
C, LOST, AMBER, ALLRED = 60, 8, 3, 2
RATE = {"N": (4, 7, .5, .4), "S": (3.5, 6, .4, .4), "E": (6, 5, .8, .7), "W": (5, 4.5, .7, .6)}   # per minute
pois = lambda m: sum(1 for _ in range(200) if random.random() < m / 200)
green = [(C - LOST) / 2] * 2


def signals(t):
    s = t % C
    g1 = green[0] - 1
    if s < g1: return "green", "red"
    if s < g1 + AMBER: return "amber", "red"
    if s < g1 + AMBER + ALLRED: return "red", "red"
    if s < C - AMBER - ALLRED: return "red", "green"
    if s < C - ALLRED: return "red", "amber"
    return "red", "red"


def step(t):
    """t in whole seconds."""
    global green
    ts = t * 1000
    if t % 5 == 0:
        a, b = signals(t)
        c.health(round(random.gauss(7.4, .4), 1), a, b, cpu_temp=round(random.gauss(61, 1.5), 1), mem_pct=round(random.gauss(42, 1), 1), ts=ts)
    if t % 10 == 0:
        w = (t - start) / 3600
        c.sensors(round(23 + 2 * w + random.gauss(0, .1), 2), round(62 - 4 * w + random.gauss(0, .4), 1),
                  round(6 * math.sin(w * 5) + random.gauss(0, 1), 2), round(4 * math.sin(w * 4 + 1) + random.gauss(0, 1), 2), 0.41, ts=ts)
    if t % C == 0:
        wave, dem = 1 + .35 * math.sin((t - start) / 900), {}
        for ap, r in RATE.items():
            n = [pois(x * wave) for x in r]
            c.counts(ap, *n, ts=ts)
            dem[ap] = sum(w * k for w, k in zip(PCU.values(), n))
        d1, d2 = max(dem["N"], dem["S"]), max(dem["E"], dem["W"])
        g = (C - LOST) * d1 / (d1 + d2) if d1 + d2 else (C - LOST) / 2
        g = min(max(g, 10), C - LOST - 10)
        green = [g, C - LOST - g]
        c.decision("C", C, round(g, 1), round(C - LOST - g, 1), round(max(60, random.gauss(240, 60)), 1), ts=ts)


now = int(time.time())
start = now - int(minutes * 60)
for t in range(start, now):
    step(t)
print("Test history queued. Open the dashboard.")
try:
    while not once:
        t = int(time.time())
        while now <= t:
            step(now); now += 1
        time.sleep(.3)
except KeyboardInterrupt:
    pass
c.close(60)
print("Stopped.", c.last_error or "All data sent.")
