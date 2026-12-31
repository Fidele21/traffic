# Kigali Junction Control

A low-cost edge prototype that counts vehicles by class in junction video and shares green time by passenger car
unit (PCU). It runs on a Raspberry Pi 5 without an accelerator and drives LED signal heads on a bench. An online dashboard shows the results.

MSc research prototype, African Centre of Excellence in Internet of Things, University of Rwanda.
**It is not certified traffic equipment. Do not connect it to street signals.**

```
Raspberry Pi 5 (edge)                                             Website
video -> YOLO -> ByteTrack -> line counts -> green time -> LEDs
                                   |             |
              sensors ---------> CSV log ---> waiting list --HTTPS--> PHP + MySQL -> dashboard
```

All decisions are made on the Pi. Only numbers go online: no image or video. Without internet, the junction keeps
working and the data waits on the card.

![Dashboard with invented test data](docs/dashboard-test-data.png)

## Try it in two minutes (no Pi, no hosting)
Needs Python 3.11+ and PHP 8.0+ (for example from XAMPP).

    python run_local.py               # opens http://127.0.0.1:8080
    python edge/demo.py --local       # in a second terminal: invented test data

On Windows, double-click `1 Start Dashboard.bat`, then `2 Send Test Data.bat`.

## Guides
- [Raspberry Pi: wiring, installation, running, analysis](docs/RASPBERRY_PI.md)
- [Dashboard: local use and online hosting](docs/DASHBOARD.md)

## Folders
| Folder | Content |
|---|---|
| `edge/junction` | detection, counting, control, signals, sensors, log, dashboard link, analysis |
| `edge/tools` | model export, counting-line check |
| `server` | website: data receiver, dashboard, user accounts, device keys, CSV download |
| `edge/tests`, `server/tests` | automatic tests, run on every push |

## Requirements and how they are measured
| | Requirement | Where |
|---|---|---|
| R1 | 5 or more frames per second for each camera view | `performance.csv`, dashboard (slowest view) |
| R2 | Decision latency of 1 s or less in 95% of decisions | `decisions.csv`, dashboard |
| R3 | No conflicting greens; 3 s amber and 2 s all-red | checked before every lamp change, `signals.csv` |
| R4 | 2 hours without a crash, restart or memory growth | `performance.csv` |
| R5 | Sensor record every 10 s, 95% valid | `sensors.csv`, dashboard |

R2 here covers the software up to the GPIO command. The proposal also checks the LEDs with a 240 fps video.

## Control plans
A: Webster fixed time. B: unweighted adaptive. C: PCU-weighted adaptive. The tests reproduce the worked example in Annex A of the proposal.

## Status
Tested on a computer: control rules, signal safety, counting, internet outage, website, and the full program with YOLO11n on an artificial video.
**Not yet tested:** real LEDs, real sensors, the Pi camera, and real Kigali traffic. Speed on the Pi 5 still has to be measured.

## Tests
    pip install pytest
    python -m pytest edge/tests server/tests

## Privacy
Videos, frames, logs, keys and `config.toml` are excluded from Git. Junction video is personal data under Rwanda's Law N° 058/2021: keep it on an encrypted drive.

## Licence
No licence has been chosen yet, so all rights are reserved. YOLO11 from Ultralytics is AGPL-3.0; check its terms before you publish or sell anything that includes it.

The website uses the Overpass typeface under the SIL Open Font License ([licence](docs/OVERPASS_FONT_LICENSE.txt)).
