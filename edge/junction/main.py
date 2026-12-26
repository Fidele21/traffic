"""The edge program:  python -m junction --config config.toml

Three jobs run side by side, so a slow image never delays a signal:
  vision   camera -> detection -> tracking -> counts
  control  one decision per cycle, and the lamps
  report   sensors, health, CSV log and dashboard
"""
import argparse
import logging
import signal
import threading
import time
from collections import deque

from . import config, control
from .dashboard import DashboardClient, _cpu_temp, _mem_pct
from .recorder import Recorder
from .signals import SignalDriver, UnsafeSignal, make_lamps, states_at

log = logging.getLogger("junction")


class Counts:
    """Vehicles since the last decision, shared between the vision and control threads."""

    def __init__(self, approaches):
        self.lock, self.approaches = threading.Lock(), approaches
        self.now, self.last_frame = self._zero(), None

    def _zero(self):
        return {a: dict.fromkeys(config.CLASSES, 0) for a in self.approaches}

    def add(self, approach, cls):
        with self.lock:
            self.now[approach][cls] += 1

    def frame_seen(self):
        self.last_frame = time.monotonic()

    def take(self):
        with self.lock:
            out, self.now = self.now, self._zero()
        return out


class Rate:
    """Frames per second over the last ten seconds."""

    def __init__(self):
        self.t = deque()

    def tick(self):
        self.t.append(time.monotonic())

    def value(self):
        now = time.monotonic()
        while self.t and now - self.t[0] > 10:
            self.t.popleft()
        return round((len(self.t) - 1) / (self.t[-1] - self.t[0]), 2) if len(self.t) > 2 else 0.0


class Junction:
    def __init__(self, cfg, vision=None):
        self.cfg, self.stop, self.failed = cfg, threading.Event(), None
        self.counts = Counts([a for p in cfg.phases for a in p])
        self.rates = {v.name: Rate() for v in cfg.views}
        self.infer_ms = 0.0
        self.vision = vision or self.run_vision
        # Everything that can be missing is opened before the lamps are switched on.
        self.unit = None
        if cfg.sensors.get("enabled"):
            from .sensors import SensorUnit
            self.unit = SensorUnit(**{k: v for k, v in cfg.sensors.items() if k != "enabled"})
        self.dash = DashboardClient(cfg.session, pcu=cfg.control.pcu) if cfg.dashboard else None
        self.rec = Recorder(cfg.log_dir, cfg.session)
        self.driver = SignalDriver(cfg.phases, make_lamps(cfg.phases, cfg.pins, cfg.gpio), cfg.control.amber_s, cfg.control.all_red_s)

    # ---- vision ----
    def run_vision(self):
        from .camera import open_source
        from .counting import LineCounter
        from .detector import Detector, Tracker
        det = Detector(**self.cfg.detector)
        views = [(v, open_source(v.source), Tracker(), LineCounter(v.lines)) for v in self.cfg.views]
        try:
            while not self.stop.is_set():
                for v, cam, tracker, counter in views:                    # views take turns on one detector
                    got = cam.read()
                    if got is None:
                        continue
                    rgb, at = got
                    t0 = time.perf_counter()
                    found = det.detect(rgb)
                    self.infer_ms = (time.perf_counter() - t0) * 1000
                    for approach, cls, tid in counter.update(tracker.update(*found, rgb.shape)):
                        self.counts.add(approach, cls)
                        self.rec.write("crossings", round(at, 2), v.name, approach, cls, tid)
                    self.rates[v.name].tick()
                    self.counts.frame_seen()
                if all(c.ended for _, c, _, _ in views):
                    log.info("end of the recorded video")
                    self.stop.set()
        finally:
            for _, cam, _, _ in views:
                cam.close()

    # ---- control ----
    def run_control(self):
        c = self.cfg.control
        self.stop.wait(c.all_red_s)                                       # start from all-red
        greens, start = list(c.fixed_green_s), time.monotonic()
        while not self.stop.is_set():
            now = time.monotonic()
            t0 = None
            if now - start >= c.cycle_s:
                t0 = time.perf_counter()                                  # R2 starts: the counting interval has ended
                start += c.cycle_s if now - start < c.cycle_s + 1 else now - start
                counted = self.counts.take()
                seen = self.counts.last_frame
                stale = seen is None or now - seen > c.stale_after_s
                plan, greens = control.decide(c, self.cfg.phases, counted, stale)
            want = states_at(now - start, [c.displayed(g) for g in greens], c.amber_s, c.all_red_s)
            try:
                if self.driver.set(want):
                    self.rec.write("signals", *self.driver.state, "")
            except UnsafeSignal as e:
                log.error("unsafe signal refused: %s. All red, then a new cycle.", e)
                self.rec.write("signals", *self.driver.state, f"refused: {e}")
                if self.stop.wait(c.all_red_s + 0.1):
                    break
                start = time.monotonic()
                continue
            if t0 is not None:                                            # R2 ends: the lamps have their command
                ms = round((time.perf_counter() - t0) * 1000, 2)
                row = (plan, c.cycle_s, round(greens[0], 1), round(greens[1], 1), ms)
                self.rec.write("decisions", *row)
                log.info("plan %s: green %.1f s and %.1f s, decided in %.1f ms", plan, *greens, ms)
                if self.dash:
                    self.dash.decision(*row)
                    for a, n in counted.items():
                        self.dash.counts(a, **n)
            self.stop.wait(0.02)

    # ---- report ----
    def run_report(self):
        next_health = next_sensor = time.monotonic()
        while not self.stop.wait(0.1):
            now = time.monotonic()
            if now >= next_health:
                next_health = max(next_health + 5, now)
                temp, mem = _cpu_temp(), _mem_pct()
                fps = {n: r.value() for n, r in self.rates.items()}
                for n, f in fps.items():
                    self.rec.write("performance", n, f, round(self.infer_ms, 1), temp, mem)
                if self.dash:
                    self.dash.health(min(fps.values()), *self.driver.state, cpu_temp=temp, mem_pct=mem)      # the slowest view decides R1
            if self.unit and now >= next_sensor:
                next_sensor = max(next_sensor + 10, now)
                s = self.unit.read()
                self.rec.write("sensors", *s.values())
                if self.dash:
                    self.dash.sensors(**s)

    def _guard(self, name, job):
        """A crash in one job stops the program with the lamps at red, so systemd can start it again."""
        try:
            job()
        except BaseException as e:
            log.exception("%s stopped", name)
            self.failed = e
            self.stop.set()

    def run(self, seconds=None):
        jobs = [threading.Thread(target=self._guard, args=(n, j), daemon=True, name=n)
                for n, j in (("vision", self.vision), ("control", self.run_control), ("report", self.run_report))]
        try:
            for j in jobs:
                j.start()
            self.stop.wait(seconds)
        finally:
            self.stop.set()
            for j in jobs:
                j.join(10)
            self.driver.close()
            self.rec.close()
            if self.dash:
                self.dash.close()
        return 1 if self.failed else 0


def main():
    p = argparse.ArgumentParser(prog="python -m junction", description="Traffic counting and signal control at the edge")
    p.add_argument("--config", default="config.toml")
    p.add_argument("--seconds", type=float, help="stop after this time")
    a = p.parse_args()
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    j = Junction(config.load(a.config))
    for s in (signal.SIGINT, signal.SIGTERM):
        signal.signal(s, lambda *_: j.stop.set())
    log.info("session log: %s", j.rec.dir)
    raise SystemExit(j.run(a.seconds))
