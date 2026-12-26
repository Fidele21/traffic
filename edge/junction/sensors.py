"""BME280 and MiCS-6814 (through an ADS1115 converter). Gas values are changes, not concentrations."""
import logging
import time

log = logging.getLogger("junction.sensors")


class ADS1115:
    def __init__(self, bus, address=0x48):
        self.bus, self.address = bus, address

    def volts(self, channel):
        setup = 0x8000 | (4 + channel) << 12 | 1 << 9 | 0x0100 | 4 << 5 | 3        # one reading, +-4.096 V, 128 per second
        self.bus.write_i2c_block_data(self.address, 1, [setup >> 8, setup & 255])
        for _ in range(20):
            time.sleep(0.002)
            if self.bus.read_i2c_block_data(self.address, 1, 2)[0] & 0x80:
                hi, lo = self.bus.read_i2c_block_data(self.address, 0, 2)
                raw = hi << 8 | lo
                return (raw - 65536 if raw > 32767 else raw) * 4.096 / 32768
        raise OSError("ADS1115 did not finish the reading")


class Change:
    """Percent change from the mean of the first readings of the session."""

    def __init__(self, first=6):
        self.first, self.seen, self.base = first, [], None

    def __call__(self, v):
        if self.base is None:
            self.seen.append(v)
            if len(self.seen) < self.first:
                return 0.0
            self.base = sum(self.seen) / len(self.seen)
        return round(100 * (v - self.base) / self.base, 2) if self.base > 0.001 else None


class SensorUnit:
    def __init__(self, bus_number=1, bme280_address=0x76, ads1115_address=0x48, co_channel=0, no2_channel=1, nh3_channel=2, bus=None, bme=None):
        if bus is None:
            from smbus2 import SMBus
            bus = SMBus(bus_number)
        self.bus, self.addr, self.adc = bus, bme280_address, ADS1115(bus, ads1115_address)
        self.ch = {"co": co_channel, "no2": no2_channel, "nh3": nh3_channel}
        self.change = {"co": Change(), "no2": Change()}
        self.bme, self.params = bme, None

    def _climate(self):
        if self.bme is None:
            import bme280
            self.bme = bme280
        if self.params is None:
            self.params = self.bme.load_calibration_params(self.bus, self.addr)
        s = self.bme.sample(self.bus, self.addr, self.params)
        return round(s.temperature, 2), round(s.humidity, 1)

    def _volts(self, gas):
        return self.adc.volts(self.ch[gas])

    def read(self):
        """A failed part gives None, so one loose wire does not stop the others."""
        def attempt(f, *a):
            try:
                return f(*a)
            except Exception as e:
                log.warning("sensor reading failed: %s", e)
        climate = attempt(self._climate) or (None, None)
        co, no2, nh3 = (attempt(self._volts, g) for g in ("co", "no2", "nh3"))
        return {"temp_c": climate[0], "humidity": climate[1],
                "co_rel": None if co is None else self.change["co"](co),
                "no2_rel": None if no2 is None else self.change["no2"](no2),
                "nh3_raw": None if nh3 is None else round(nh3, 4)}
