"""Draws the counting lines on one frame:  python tools/check_lines.py config.toml [second]
Open lines_<view>.jpg and adjust config.toml. The arrow shows the "forward" direction.
The picture shows real road users: keep it private and delete it when you have finished."""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
import cv2

from junction import config

cfg = config.load(sys.argv[1] if len(sys.argv) > 1 else "config.toml")
for v in cfg.views:
    cap = cv2.VideoCapture(int(v.source) if v.source.isdigit() else v.source)
    cap.set(cv2.CAP_PROP_POS_MSEC, 1000 * float(sys.argv[2] if len(sys.argv) > 2 else 0))
    ok, img = cap.read()
    if not ok:
        raise SystemExit(f"cannot read {v.source}")
    h, w = img.shape[:2]
    for l in v.lines:
        a, b = (int(l.a[0] * w), int(l.a[1] * h)), (int(l.b[0] * w), int(l.b[1] * h))
        m = ((a[0] + b[0]) // 2, (a[1] + b[1]) // 2)
        dx, dy = b[0] - a[0], b[1] - a[1]
        n = max(1, (dx * dx + dy * dy) ** .5)
        cv2.line(img, a, b, (0, 220, 255), 3)
        cv2.arrowedLine(img, m, (int(m[0] - dy / n * 50), int(m[1] + dx / n * 50)), (0, 220, 255), 2, tipLength=.3)
        cv2.putText(img, f"{l.approach} ({l.direction})", (a[0], max(20, a[1] - 8)), cv2.FONT_HERSHEY_SIMPLEX, .8, (0, 220, 255), 2)
    cv2.imwrite(f"lines_{v.name}.jpg", img)
    print(f"written: lines_{v.name}.jpg")
