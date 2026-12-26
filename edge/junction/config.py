"""Settings. Values come from config.toml; the proposal's design values are the defaults."""
import tomllib
from dataclasses import dataclass, field

CLASSES = ("car", "motorcycle", "bus", "truck")
PCU = {"car": 1.0, "motorcycle": 0.4, "bus": 2.0, "truck": 2.0}          # proposal, Table 4


@dataclass
class Control:
    plan: str = "C"                       # A = fixed, B = unweighted adaptive, C = PCU-weighted adaptive
    cycle_s: float = 60.0                 # from Webster's method; the same for every plan
    fixed_green_s: list = field(default_factory=lambda: [26.0, 26.0])     # effective green, plan A and fallback
    lost_per_phase_s: float = 4.0
    min_green_s: float = 10.0
    amber_s: float = 3.0
    all_red_s: float = 2.0
    stale_after_s: float = 5.0            # no camera frame for this long -> fixed plan
    pcu: dict = field(default_factory=lambda: dict(PCU))

    @property
    def green_total(self):                # C - L for two phases
        return self.cycle_s - 2 * self.lost_per_phase_s

    def displayed(self, effective):
        """Lamp-on time for an effective green: g + lost time - amber - all-red."""
        return effective + self.lost_per_phase_s - self.amber_s - self.all_red_s


@dataclass
class Line:
    approach: str
    a: tuple                              # line ends as fractions of width and height, 0 to 1
    b: tuple
    direction: str = "any"                # any, forward or backward (see counting.py)


@dataclass
class View:
    name: str
    source: str                           # video file, "picam", "rtsp" or a USB camera number
    lines: list


@dataclass
class Config:
    session: str
    control: Control
    phases: list                          # [["N", "S"], ["E", "W"]]
    views: list
    pins: dict                            # approach -> {"red": 22, ...}, BCM numbers
    detector: dict
    sensors: dict
    gpio: bool = True
    dashboard: bool = True
    log_dir: str = "logs"


def load(path):
    with open(path, "rb") as f:
        d = tomllib.load(f)
    c = Control(**d.get("control", {}))
    phases = d["phases"]["approaches"]
    known = [a for p in phases for a in p]
    views = [View(v["name"], str(v["source"]), [Line(x["approach"], tuple(x["a"]), tuple(x["b"]), x.get("direction", "any")) for x in v["lines"]])
             for v in d["views"]]
    problems = []
    if len(phases) != 2 or len(set(known)) != len(known):
        problems.append("phases.approaches needs two groups, and each approach once")
    if c.plan not in ("A", "B", "C"):
        problems.append("control.plan must be A, B or C")
    if set(c.pcu) != set(CLASSES):
        problems.append(f"control.pcu needs exactly {CLASSES}")
    if c.green_total < 2 * c.min_green_s:
        problems.append("control.cycle_s is too short for two minimum greens")
    if len(c.fixed_green_s) != 2 or abs(sum(c.fixed_green_s) - c.green_total) > 0.11 or min(c.fixed_green_s) < c.min_green_s:
        problems.append(f"control.fixed_green_s must have two values of at least {c.min_green_s} that add up to {c.green_total}")
    if min(c.amber_s, c.all_red_s) <= 0 or c.displayed(c.min_green_s) <= 0:
        problems.append("amber_s and all_red_s must be positive and shorter than the minimum green")
    for v in views:
        for l in v.lines:
            if l.approach not in known:
                problems.append(f"view {v.name}: approach {l.approach} is not in phases.approaches")
            if l.direction not in ("any", "forward", "backward") or not all(0 <= z <= 1 for z in (*l.a, *l.b)):
                problems.append(f"view {v.name}: a line has a bad direction, or ends outside 0 to 1")
    pins = d.get("pins", {})
    used = [n for p in pins.values() for n in p.values()]
    if d.get("gpio", True) and (set(pins) != set(known) or len(set(used)) != len(used)):
        problems.append("pins needs red, amber and green for every approach, with no pin used twice")
    if problems:
        raise SystemExit("config problem:\n - " + "\n - ".join(problems))
    return Config(d["session"], c, phases, views, pins, d.get("detector", {}), d.get("sensors", {}), d.get("gpio", True), d.get("dashboard", True), d.get("log_dir", "logs"))
