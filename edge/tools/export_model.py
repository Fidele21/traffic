"""Run on a computer, not on the Pi:  pip install ultralytics ncnn pnnx  then  python tools/export_model.py yolo11n 640
Creates models/yolo11n_ncnn_model. Copy that folder to edge/models on the Pi."""
import os
import shutil
import sys

from ultralytics import YOLO

name = sys.argv[1] if len(sys.argv) > 1 else "yolo11n"
size = int(sys.argv[2]) if len(sys.argv) > 2 else 640
made = YOLO(name + ".pt").export(format="ncnn", imgsz=size)
target = f"models/{name}_ncnn_model" if size == 640 else f"models/{name}_{size}_ncnn_model"
os.makedirs("models", exist_ok=True)
shutil.rmtree(target, ignore_errors=True)
shutil.move(made, target)
print("Created", target)
