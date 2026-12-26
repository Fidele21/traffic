# Raspberry Pi 5 setup

## 1. Wiring
Switch the Pi off first. This is a bench prototype with 5 V LED modules. Never connect it to real street signals.

| Part | Connection |
|---|---|
| LED heads | One GPIO pin per lamp, through a resistor of about 330 ohm. Pins are in `config.toml` (BCM numbers). |
| BME280 | SDA to GPIO 2, SCL to GPIO 3, 3.3 V, ground |
| ADS1115 converter | Same SDA and SCL, 3.3 V, ground |
| MiCS-6814 | CO, NO2 and NH3 outputs to ADS1115 channels 0, 1 and 2 |

**Check before connecting the gas sensor:** if its board is powered with 5 V, its outputs can go above 3.3 V and
damage an ADS1115 that runs on 3.3 V. Measure them with a multimeter first, and use a voltage divider if needed.

## 2. Install
    sudo raspi-config                 # Interface Options, I2C, enable
    sudo apt install python3-venv python3-picamera2 swig liblgpio-dev
    git clone https://github.com/Fidele21/kigali-junction-control.git
    cd kigali-junction-control/edge
    python3 -m venv --system-site-packages .venv
    .venv/bin/pip install -r requirements-pi.txt
    timedatectl                       # must say: System clock synchronized: yes

`i2cdetect -y 1` should show 48 (ADS1115) and 76 or 77 (BME280).

## 3. Model
On a computer: `pip install ultralytics ncnn pnnx`, then in `edge` run `python tools/export_model.py yolo11n 640`.
Copy `edge/models` to the Pi. For a faster model, export at 416 or 320 and change `size` and `model_dir` in `config.toml`.

## 4. Configure
    cp config.example.toml config.toml
    .venv/bin/python tools/check_lines.py config.toml 30      # draws the counting lines on second 30

Place each line about 20 m before the stop line and choose the direction so that only arriving vehicles count.

## 5. Run
    .venv/bin/python -m junction --config config.toml

Set `gpio = false` and `[sensors] enabled = false` to try it on a computer. For a start at boot, use `deploy/junction.service`.
When the program stops or crashes, the lamps go to red. If the camera gives no image for 5 s, the fixed plan is used.

## 6. Results
Each run has its own folder in `edge/logs`. Copy it after every session: it is the full record for the thesis.

    python -m junction.evaluate logs/SESSION/crossings.csv manual.csv         # Objective (ii)
    python -m junction.queue_model logs/SESSION/crossings.csv --out results.csv   # Objective (iii)

Switch the gas sensor on 30 minutes before a session. Its values are changes from the first minute, not concentrations.
