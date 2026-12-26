"""Counts each tracked vehicle once, when its centre crosses the line of an approach."""
from collections import Counter


def side(p, a, b):
    """Positive on one side of the line a-b, negative on the other."""
    return (b[0] - a[0]) * (p[1] - a[1]) - (b[1] - a[1]) * (p[0] - a[0])


def crosses(p, q, a, b):
    s, t = side(p, a, b), side(q, a, b)
    if (s > 0) == (t > 0):
        return None
    if (side(a, p, q) > 0) == (side(b, p, q) > 0):
        return None                                # passed beyond the end of the line
    return "forward" if s <= 0 else "backward"


class LineCounter:
    """direction "forward" means crossing from the left to the right of an observer
    who stands at a and looks towards b in the image. Use tools/check_lines.py to see it."""

    def __init__(self, lines, forget_after=60):
        self.lines, self.forget_after = lines, forget_after
        self.tracks, self.frame = {}, 0

    def update(self, detections):
        """detections: [(track_id, class name, x, y)], x and y from 0 to 1. Returns [(approach, class, track_id)]."""
        self.frame += 1
        out = []
        for tid, cls, x, y in detections:
            t = self.tracks.setdefault(tid, {"votes": Counter(), "at": None, "done": set()})
            t["votes"][cls] += 1
            t["seen"] = self.frame
            if t["at"]:
                for line in self.lines:
                    way = crosses(t["at"], (x, y), line.a, line.b)
                    if way and line.direction in ("any", way) and line.approach not in t["done"]:
                        t["done"].add(line.approach)
                        out.append((line.approach, t["votes"].most_common(1)[0][0], tid))
            t["at"] = (x, y)
        self.tracks = {k: v for k, v in self.tracks.items() if self.frame - v["seen"] < self.forget_after}
        return out
