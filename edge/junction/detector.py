"""YOLO vehicle detection with NCNN on the Raspberry Pi processor, and ByteTrack tracking."""
import os

import cv2
import numpy as np

VEHICLES = {2: "car", 3: "motorcycle", 5: "bus", 7: "truck"}              # COCO class numbers


def letterbox(rgb, size):
    h, w = rgb.shape[:2]
    scale = min(size / w, size / h)
    nw, nh = round(w * scale), round(h * scale)
    px, py = (size - nw) // 2, (size - nh) // 2
    canvas = np.full((size, size, 3), 114, np.uint8)
    canvas[py:py + nh, px:px + nw] = cv2.resize(rgb, (nw, nh), interpolation=cv2.INTER_LINEAR)
    return canvas, scale, px, py


class Detector:
    def __init__(self, model_dir="models/yolo11n_ncnn_model", size=640, threads=2, confidence=0.25, nms_iou=0.45):
        import ncnn
        self.ncnn, self.size, self.confidence, self.nms_iou = ncnn, size, confidence, nms_iou
        param, weights = (os.path.join(model_dir, f"model.ncnn.{x}") for x in ("param", "bin"))
        if not os.path.exists(param):
            raise SystemExit(f"model not found in {model_dir}. Run tools/export_model.py on a computer and copy the folder.")
        self.net = ncnn.Net()
        self.net.opt.use_vulkan_compute = False                           # on the Pi 5 the GPU was much slower
        self.net.opt.num_threads = threads
        if self.net.load_param(param) or self.net.load_model(weights):
            raise SystemExit(f"NCNN could not load the model in {model_dir}")
        self.input, self.output = self.net.input_names()[0], self.net.output_names()[0]

    def detect(self, rgb):
        """Returns (boxes x1 y1 x2 y2 in pixels, confidences, COCO class numbers), vehicles only."""
        canvas, scale, px, py = letterbox(rgb, self.size)
        m = self.ncnn.Mat.from_pixels(canvas, self.ncnn.Mat.PixelType.PIXEL_RGB, self.size, self.size)
        m.substract_mean_normalize([], [1 / 255.0] * 3)
        ex = self.net.create_extractor()
        ex.input(self.input, m)
        ret, out = ex.extract(self.output)
        if ret:
            raise RuntimeError("NCNN inference failed")
        out = np.array(out)
        if out.shape[0] < out.shape[1]:
            out = out.T                                                   # one row per candidate: cx cy w h, class scores
        ids = np.array(list(VEHICLES))
        scores = out[:, 4 + ids]
        best = scores.argmax(1)
        conf = scores[np.arange(len(best)), best]
        keep = conf >= self.confidence
        box, conf, cls = out[keep, :4], conf[keep], ids[best[keep]]
        if not len(box):
            return np.empty((0, 4), np.float32), np.empty(0, np.float32), np.empty(0, int)
        xy = box[:, :2] - box[:, 2:] / 2
        # One NMS for all classes, so that a van seen as both car and truck is counted once.
        i = np.array(cv2.dnn.NMSBoxes(np.hstack([xy, box[:, 2:]]).tolist(), conf.tolist(), self.confidence, self.nms_iou)).reshape(-1)
        b = np.hstack([xy, xy + box[:, 2:]])[i]
        b = (b - [px, py, px, py]) / scale
        return b.astype(np.float32), conf[i].astype(np.float32), cls[i]


class Tracker:
    def __init__(self, fps=5.0, min_frames=3):
        from trackers import ByteTrackTracker
        self.t = ByteTrackTracker(lost_track_buffer=30, frame_rate=fps, track_activation_threshold=0.4,
                                  high_conf_det_threshold=0.4, minimum_consecutive_frames=min_frames, minimum_iou_threshold=0.1)

    def update(self, boxes, conf, cls, shape):
        """Returns [(track id, class name, centre x, centre y)], centres from 0 to 1."""
        import supervision as sv
        d = self.t.update(sv.Detections(xyxy=boxes, confidence=conf, class_id=cls))
        if d.tracker_id is None:
            return []
        h, w = shape[:2]
        return [(int(i), VEHICLES[int(c)], float((b[0] + b[2]) / 2 / w), float((b[1] + b[3]) / 2 / h))
                for b, c, i in zip(d.xyxy, d.class_id, d.tracker_id) if i >= 0]
