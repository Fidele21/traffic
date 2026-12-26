"""The full record of a session, kept on the Pi as CSV. The thesis analysis uses these files, not the website."""
import csv
import os
import threading
import time

FILES = {
    "crossings": ["ts_ms", "video_s", "view", "approach", "class", "track_id"],
    "decisions": ["ts_ms", "plan", "cycle_s", "green1_s", "green2_s", "latency_ms"],
    "signals": ["ts_ms", "phase1", "phase2", "note"],
    "sensors": ["ts_ms", "temp_c", "humidity", "co_rel", "no2_rel", "nh3_raw"],
    "performance": ["ts_ms", "view", "fps", "inference_ms", "cpu_temp_c", "memory_pct"],
}


class Recorder:
    def __init__(self, log_dir, session):
        self.dir = os.path.join(log_dir, session)
        if os.path.isdir(self.dir) and os.listdir(self.dir):
            self.dir += time.strftime("_%H%M%S")                          # never overwrite or mix two runs
        os.makedirs(self.dir, exist_ok=True)
        self.lock, self.files, self.out = threading.Lock(), {}, {}
        for name, head in FILES.items():
            f = open(os.path.join(self.dir, name + ".csv"), "w", newline="", encoding="utf-8")
            self.files[name], self.out[name] = f, csv.writer(f)
            self.out[name].writerow(head)
            f.flush()

    def write(self, name, *values):
        with self.lock:
            self.out[name].writerow([int(time.time() * 1000), *values])
            self.files[name].flush()

    def close(self):
        with self.lock:
            for f in self.files.values():
                f.close()
