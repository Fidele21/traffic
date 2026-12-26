import csv
import json
import random
import sys
import threading
import time
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parents[1]))
from junction import config, control, queue_model
from junction.config import PCU, Control, Line
from junction.counting import LineCounter
from junction.dashboard import DashboardClient
from junction.evaluate import evaluate
from junction.main import Junction
from junction.sensors import ADS1115, Change, SensorUnit
from junction.signals import AMBER, GREEN, RED, FakeLamp, SignalDriver, UnsafeSignal, make_lamps, states_at

PH = [["N", "S"], ["E", "W"]]


# ---- Annex A of the proposal ----
def test_annex_a_webster():
    c, g = control.webster([0.30, 0.35], 8)
    assert c == 49 and g == pytest.approx([18.9, 22.1], abs=0.05)


def test_annex_a_plans_b_and_c():
    counts = {"N": {"car": 4, "motorcycle": 12}, "E": {"car": 10, "bus": 1}}
    b = control.allocate(control.phase_demands(counts, PH), 41, 10)
    c = control.allocate(control.phase_demands(counts, PH, PCU), 41, 10)
    assert b == pytest.approx([24.3, 16.7], abs=0.05) and c == pytest.approx([17.3, 23.7], abs=0.05)


def test_annex_a_queue():
    d, longest, left = queue_model.point_queue([0.2] * 60, [(30, 60)], 0.5)
    assert (d, longest, left) == (pytest.approx(150), pytest.approx(6), pytest.approx(0)) and d / 12 == pytest.approx(12.5)


# ---- control ----
def test_allocation_limits():
    assert control.allocate([0, 0], 52, 10) == [26, 26]
    assert control.allocate([100, 1], 52, 10) == [42, 10] and control.allocate([0, 9], 52, 10) == [10, 42]
    assert control.webster([0.6, 0.6], 8)[0] == 120


def test_stale_camera_uses_fixed_plan():
    c = Control(plan="C", fixed_green_s=[30.0, 22.0])
    assert control.decide(c, PH, {}, stale=True) == ("fallback", [30, 22])


# ---- signals (R3) ----
def driver(clock):
    return SignalDriver(PH, make_lamps(PH, {}, gpio=False), 3, 2, clock=lambda: clock[0])


def test_random_cycles_are_always_safe():
    c, clock, rnd = Control(), [0.0], random.Random(1)
    d, t = driver(clock), 2.0
    amber_started, red_since = {}, {0: 0.0, 1: 0.0}
    for _ in range(300):
        g = control.allocate([rnd.random() * 20, rnd.random() * 20], c.green_total, c.min_green_s)
        shown = [c.displayed(x) for x in g]
        for step in range(int(c.cycle_s * 10)):
            clock[0] = t + step / 10
            old = list(d.state)
            d.set(states_at(step / 10, shown, 3, 2))
            assert sum(s != RED for s in d.state) <= 1
            for i in (0, 1):
                if old[i] != d.state[i]:
                    if d.state[i] == AMBER:
                        amber_started[i] = clock[0]
                    if d.state[i] == RED:
                        assert old[i] == AMBER and clock[0] - amber_started[i] >= 2.99
                        red_since[i] = clock[0]
                    if d.state[i] == GREEN:
                        assert clock[0] - red_since[1 - i] >= 1.99
            for i, p in enumerate(PH):
                for a in p:
                    assert [k for k, l in d.lamps[a].items() if l.lit] == [d.state[i]]
        t += c.cycle_s


@pytest.mark.parametrize("steps", [
    [(5, [GREEN, GREEN])],
    [(5, [GREEN, RED]), (20, [RED, GREEN])],
    [(5, [GREEN, RED]), (20, [RED, RED])],
    [(5, [GREEN, RED]), (20, [AMBER, RED]), (21, [RED, RED])],
    [(5, [GREEN, RED]), (20, [AMBER, RED]), (23, [RED, RED]), (24, [RED, GREEN])],
    [(5, [AMBER, RED])],
])
def test_unsafe_changes_are_refused(steps):
    clock = [0.0]
    d = driver(clock)
    for at, s in steps[:-1]:
        clock[0] = at
        d.set(s)
    clock[0] = steps[-1][0]
    with pytest.raises(UnsafeSignal):
        d.set(steps[-1][1])
    assert d.state == [RED, RED] and all(h["red"].lit and not h["green"].lit and not h["amber"].lit for h in d.lamps.values())


def test_late_tick_holds_all_red():
    clock = [0.0]
    d = driver(clock)
    for at, s in [(5, [GREEN, RED]), (20, [AMBER, RED]), (23.3, [RED, RED]), (25, [RED, GREEN])]:
        clock[0] = at
        d.set(s)
    assert d.state == [RED, RED]
    clock[0] = 25.31
    d.set([RED, GREEN])
    assert d.state == [RED, GREEN]


# ---- counting ----
def test_vehicle_is_counted_once_with_its_usual_class():
    c = LineCounter([Line("N", (0.2, 0.5), (0.8, 0.5))])
    seen = [c.update([(7, k, 0.5, y)]) for k, y in [("car", .3), ("truck", .4), ("truck", .45), ("truck", .55), ("truck", .45), ("truck", .6)]]
    assert [x for s in seen for x in s] == [("N", "truck", 7)]


def test_line_ends_and_direction():
    outside = LineCounter([Line("N", (0.2, 0.5), (0.4, 0.5))])
    outside.update([(1, "car", .9, .4)])
    assert outside.update([(1, "car", .9, .6)]) == []
    for way, n in (("forward", 1), ("backward", 0)):
        c = LineCounter([Line("N", (0.2, 0.5), (0.8, 0.5), way)])
        c.update([(1, "bus", .5, .4)])
        assert len(c.update([(1, "bus", .5, .6)])) == n


# ---- sensors ----
class Bus:
    def __init__(self, raw):
        self.raw, self.wrote = raw, None

    def write_i2c_block_data(self, a, r, d):
        self.wrote = d

    def read_i2c_block_data(self, a, r, n):
        if r == 1:
            return [0x80, 0]
        v = self.raw[((self.wrote[0] >> 4) & 7) - 4]
        return [v >> 8 & 255, v & 255]


def test_adc_and_relative_change():
    adc = ADS1115(Bus([8000, 16000, -800]))
    assert [adc.volts(i) for i in range(3)] == pytest.approx([1.0, 2.0, -0.1])
    ch = Change(first=2)
    assert [ch(2.0), ch(2.0), ch(2.2)] == [0.0, 0.0, 10.0]


def test_broken_climate_sensor_does_not_stop_gas_sensor():
    r = SensorUnit(bus=Bus([8000, 8000, 8000]), bme=object()).read()
    assert r["temp_c"] is None and r["co_rel"] == 0.0 and r["nh3_raw"] == 1.0


# ---- analysis ----
def test_evaluate():
    auto = [(5, "N", "car")] * 9 + [(70, "N", "car")] * 11 + [(500, "N", "car")]
    r = evaluate(auto, [(0, 60, "N", "car", 10), (60, 120, "N", "car", 10)])
    assert r["car"]["accuracy_pct"] == pytest.approx(100) and r["car"]["mape_pct"] == pytest.approx(10) and r["bus"]["accuracy_pct"] is None


def test_compare_conserves_traffic_and_uses_one_cycle():
    rnd = random.Random(2)
    ev = sorted((rnd.random() * 1800, rnd.choice("NSEW"), rnd.choice(["car", "motorcycle", "motorcycle", "bus"])) for _ in range(900))
    r = queue_model.compare(ev, PH, PCU)
    assert set(r) == set("ABC") and len({x["cycle_s"] for x in r.values()}) == 1 and all(x["mean_delay_s_per_pcu"] > 0 for x in r.values())


# ---- dashboard link ----
def test_records_wait_during_an_outage(tmp_path):
    got, up = [], [False]

    class H(BaseHTTPRequestHandler):
        def do_POST(self):
            body = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
            if up[0]:
                got.extend(body["records"])
            self.send_response(200 if up[0] else 503)
            self.end_headers()
            self.wfile.write(b'{"saved":0,"rejected":[]}')

        def log_message(self, *a):
            pass
    s = HTTPServer(("127.0.0.1", 0), H)
    threading.Thread(target=s.serve_forever, daemon=True).start()
    make = lambda: DashboardClient("t", f"http://127.0.0.1:{s.server_port}", "k", str(tmp_path / "b.db"), every=0.1)
    c = make()
    for _ in range(250):
        c.counts("N", car=1, motorcycle=2)
    c.close()
    assert got == [] and c.pending == 250
    up[0] = True
    c = make()
    c.close()
    s.shutdown()
    assert len({r["uid"] for r in got}) == 250 and got[0]["pcu"] == 1.8


# ---- whole program with a fake camera ----
def small_config(tmp_path, plan="C"):
    c = Control(plan=plan, cycle_s=4.0, fixed_green_s=[1.8, 1.8], lost_per_phase_s=0.2, min_green_s=0.5, amber_s=0.2, all_red_s=0.15, stale_after_s=0.5)
    return config.Config("t", c, PH, [config.View("main", "x", [])], {}, {}, {}, gpio=False, dashboard=False, log_dir=str(tmp_path))


def rows(j, name):
    with open(Path(j.rec.dir) / f"{name}.csv", newline="") as f:
        return list(csv.DictReader(f))


def test_program_weights_motorcycles(tmp_path):
    def vision():
        while not j.stop.wait(0.05):
            j.counts.frame_seen()
            for _ in range(10):
                j.counts.add("N", "motorcycle")
            for _ in range(4):
                j.counts.add("E", "car")
    j = Junction(small_config(tmp_path), vision)
    assert j.run(9) == 0
    d = rows(j, "decisions")
    assert len(d) == 2 and all(r["plan"] == "C" and float(r["green1_s"]) == pytest.approx(1.8, abs=.1) and float(r["latency_ms"]) < 1000 for r in d)
    assert not [r for r in rows(j, "signals") if r["note"]] and j.driver.state == [RED, RED]


def test_program_without_camera_falls_back_and_crash_ends_at_red(tmp_path):
    j = Junction(small_config(tmp_path), lambda: j.stop.wait())
    j.run(4.8)
    assert rows(j, "decisions")[0]["plan"] == "fallback"

    def crash():
        time.sleep(1)
        raise RuntimeError("camera driver died")
    k = Junction(small_config(tmp_path), crash)
    assert k.run(10) == 1 and k.driver.state == [RED, RED] and k.rec.dir != j.rec.dir


def test_example_config_is_valid_and_mistakes_are_reported(tmp_path):
    src = (Path(__file__).parents[1] / "config.example.toml").read_text()
    good = tmp_path / "a.toml"
    good.write_text(src)
    assert config.load(good).control.green_total == 52
    good.write_text(src.replace("red = 13", "red = 22").replace("[26, 26]", "[26, 30]"))
    with pytest.raises(SystemExit, match="(?s)fixed_green_s.*no pin used twice"):
        config.load(good)
