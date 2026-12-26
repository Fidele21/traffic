"""Frame sources: recorded video at its original speed, Pi camera, RTSP camera or USB camera."""
import logging
import os
import threading
import time

log = logging.getLogger("junction.camera")


class VideoFile:
    """Replays a file in real time. Frames that the detector is too slow for are skipped, as with a live camera."""

    def __init__(self, path):
        import cv2
        if not os.path.isfile(path):
            raise SystemExit(f"video not found: {path}")
        self.cv2, self.cap = cv2, cv2.VideoCapture(path)
        self.fps = self.cap.get(cv2.CAP_PROP_FPS)
        if not self.cap.isOpened() or not 1 <= self.fps <= 240:
            raise SystemExit(f"cannot read video: {path}")
        self.start, self.index, self.ended = None, -1, False

    def read(self):
        """Returns (RGB frame, position in seconds), or None if there is nothing new."""
        if self.start is None:
            self.start = time.monotonic()
        due = int((time.monotonic() - self.start) * self.fps)
        if due <= self.index:
            time.sleep(0.002)
            return None
        while self.index < due:
            if not self.cap.grab():
                self.ended = True
                return None
            self.index += 1
        ok, bgr = self.cap.retrieve()
        return (self.cv2.cvtColor(bgr, self.cv2.COLOR_BGR2RGB), self.index / self.fps) if ok else None

    def close(self):
        self.cap.release()


class LiveCamera:
    """RTSP or USB. A thread keeps only the newest frame, so the detector never works on old images."""
    ended = False

    def __init__(self, source):
        self.source, self.stop = source, threading.Event()
        self.lock, self.frame, self.start = threading.Lock(), None, time.monotonic()
        self.t = threading.Thread(target=self._grab, daemon=True)
        self.t.start()

    def _grab(self):
        import cv2
        while not self.stop.is_set():
            cap = cv2.VideoCapture(self.source)
            while cap.isOpened() and not self.stop.is_set():
                ok, bgr = cap.read()
                if not ok:
                    break
                with self.lock:
                    self.frame = (cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB), time.monotonic() - self.start)
            cap.release()
            if not self.stop.wait(3):
                log.warning("camera lost, reconnecting")     # the address is not logged: it can hold a password

    def read(self):
        with self.lock:
            f, self.frame = self.frame, None
        if f is None:
            time.sleep(0.002)
        return f

    def close(self):
        self.stop.set()
        self.t.join(5)


class PiCamera:
    ended = False

    def __init__(self, size=(1280, 720)):
        from picamera2 import Picamera2
        self.cam, self.start = Picamera2(), time.monotonic()
        # Picamera2 names formats by byte order in memory: "BGR888" arrives as R, G, B.
        self.cam.configure(self.cam.create_video_configuration(main={"size": size, "format": "BGR888"}))
        self.cam.start()

    def read(self):
        return self.cam.capture_array(), time.monotonic() - self.start

    def close(self):
        self.cam.stop()


def open_source(source):
    if source == "picam":
        return PiCamera()
    if source == "rtsp":
        url = os.environ.get("JUNCTION_RTSP_URL")
        if not url:
            raise SystemExit("set JUNCTION_RTSP_URL first; the address holds a password, so it is not kept in config.toml")
        return LiveCamera(url)
    return LiveCamera(int(source)) if source.isdigit() else VideoFile(source)
