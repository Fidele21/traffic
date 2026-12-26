"""Offline comparison of plans A, B and C (Objective (iii)):

    python -m junction.queue_model logs/SESSION/crossings.csv --out results.csv

A point queue per approach in one-second steps. It is open loop: the arrivals do not react to the signals."""
import argparse
import csv

from .config import CLASSES, PCU
from .control import allocate, phase_demands, webster


def point_queue(arrivals, greens, rate):
    """arrivals: PCU in each second. greens: (start, end) windows. rate: PCU per second of green.
    Returns (total delay in PCU-seconds, maximum queue, queue left at the end)."""
    queue = delay = longest = 0.0
    k = 0
    for t, new in enumerate(arrivals):
        open_s = 0.0
        while k < len(greens) and greens[k][1] <= t:
            k += 1
        for a, b in greens[k:k + 2]:
            open_s += max(0.0, min(b, t + 1) - max(a, t))
        after = max(0.0, queue + new - rate * open_s)
        delay += (queue + after) / 2
        queue, longest = after, max(longest, after)
    return delay, longest, queue


def compare(events, phases, pcu, saturation=1900.0, lanes=None, lost=4.0, min_green=10.0, max_cycle=120.0):
    """events: [(second, approach, class)]. Returns {plan: result}."""
    lanes = lanes or {}
    approaches = [a for p in phases for a in p]
    seconds = int(max(t for t, _, _ in events)) + 1
    per_s = {a: [0.0] * seconds for a in approaches}
    for t, a, c in events:
        per_s[a][int(t)] += pcu[c]
    rate = {a: saturation * lanes.get(a, 1) / 3600 for a in approaches}
    ratios = [max(sum(per_s[a]) / seconds / rate[a] for a in p) for p in phases]
    cycle, fixed = webster(ratios, 2 * lost, max_cycle)
    cycle = max(cycle, 2 * (lost + min_green))                            # room for both minimum greens
    total = cycle - 2 * lost
    fixed = allocate(ratios, total, min_green)
    n = int(seconds // cycle) + 1
    by_cycle = [{a: dict.fromkeys(CLASSES, 0) for a in approaches} for _ in range(n)]
    for t, a, c in events:
        by_cycle[int(t // cycle)][a][c] += 1
    out = {}
    for plan in "ABC":
        greens = [fixed]
        for k in range(1, n):
            greens.append(fixed if plan == "A" else allocate(phase_demands(by_cycle[k - 1], phases, pcu if plan == "C" else None), total, min_green))
        windows = [[(k * cycle, k * cycle + g[0]) for k, g in enumerate(greens)],
                   [(k * cycle + g[0] + lost, k * cycle + g[0] + lost + g[1]) for k, g in enumerate(greens)]]
        delay = longest = left = 0.0
        for i, p in enumerate(phases):
            for a in p:
                d, m, q = point_queue(per_s[a], windows[i], rate[a])
                delay, longest, left = delay + d, max(longest, m), left + q
        arrived = sum(map(sum, per_s.values()))
        out[plan] = {"cycle_s": cycle, "mean_delay_s_per_pcu": delay / arrived, "max_queue_pcu": longest, "queue_left_pcu": left}
    return out


def main():
    p = argparse.ArgumentParser(prog="python -m junction.queue_model")
    p.add_argument("crossings")
    p.add_argument("--out", default="results.csv")
    p.add_argument("--phases", default="N,S/E,W")
    p.add_argument("--lanes", default="", help="lanes per approach, e.g. N=2,S=2,E=1,W=1 (default 1)")
    p.add_argument("--motorcycle", default="0.24,0.25,0.3,0.4,0.5")
    p.add_argument("--saturation", default="1900,1600")
    a = p.parse_args()
    phases = [x.split(",") for x in a.phases.split("/")]
    lanes = {k: int(v) for k, v in (x.split("=") for x in a.lanes.split(",") if x)}
    with open(a.crossings, newline="", encoding="utf-8") as f:
        rows = [(int(r["ts_ms"]), r["approach"], r["class"]) for r in csv.DictReader(f)]
    if not rows:
        raise SystemExit("no crossings in this file")
    t0 = min(r[0] for r in rows)
    events = [((t - t0) / 1000, ap, c) for t, ap, c in rows]
    with open(a.out, "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["motorcycle_pcu", "saturation", "plan", "cycle_s", "mean_delay_s_per_pcu", "max_queue_pcu", "queue_left_pcu"])
        for m in map(float, a.motorcycle.split(",")):
            for s in map(float, a.saturation.split(",")):
                for plan, r in compare(events, phases, {**PCU, "motorcycle": m}, s, lanes).items():
                    w.writerow([m, s, plan, *(round(v, 3) for v in r.values())])
    print("written:", a.out)


if __name__ == "__main__":
    main()
