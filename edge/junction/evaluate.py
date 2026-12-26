"""Counting accuracy against manual counts (Objective (ii)):

    python -m junction.evaluate logs/SESSION/crossings.csv manual.csv

manual.csv has one row per minute, approach and class:  start_s,end_s,approach,class,count
start_s and end_s are positions in the video. Write rows with a count of 0 too."""
import argparse
import csv

from .config import CLASSES


def evaluate(crossings, manual):
    """crossings: [(video_s, approach, class)]. manual: [(start, end, approach, class, count)]."""
    out = {}
    for name in (*CLASSES, "all"):
        rows = [m for m in manual if name in ("all", m[3])]
        pairs = [(m[4], sum(1 for t, a, c in crossings if m[0] <= t < m[1] and a == m[2] and c == m[3])) for m in rows]
        man, auto = sum(p[0] for p in pairs), sum(p[1] for p in pairs)
        errors = [abs(x - y) / x for x, y in pairs if x]
        out[name] = {"manual": man, "automatic": auto, "accuracy_pct": 100 * (1 - abs(auto - man) / man) if man else None,
                     "mape_pct": 100 * sum(errors) / len(errors) if errors else None}
    return out


def main():
    p = argparse.ArgumentParser(prog="python -m junction.evaluate")
    p.add_argument("crossings")
    p.add_argument("manual")
    a = p.parse_args()
    with open(a.crossings, newline="", encoding="utf-8") as f:
        auto = [(float(r["video_s"]), r["approach"], r["class"]) for r in csv.DictReader(f)]
    with open(a.manual, newline="", encoding="utf-8-sig") as f:
        man = [(float(r["start_s"]), float(r["end_s"]), r["approach"], r["class"], int(r["count"])) for r in csv.DictReader(f)]
    show = lambda v: "-" if v is None else f"{v:.1f}"
    print(f"{'class':<12}{'manual':>8}{'automatic':>11}{'accuracy %':>12}{'MAPE %':>9}")
    for name, r in evaluate(auto, man).items():
        print(f"{name:<12}{r['manual']:>8}{r['automatic']:>11}{show(r['accuracy_pct']):>12}{show(r['mape_pct']):>9}")
    print("\nTargets: 90 for all vehicles, 85 for motorcycles. Read accuracy with MAPE:\nmissed and extra vehicles cancel out in the first, not in the second.")


if __name__ == "__main__":
    main()
