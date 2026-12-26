"""Signal timing and lamps. SignalDriver is the last check before the LEDs: it refuses any unsafe change (R3)."""
import logging
import time

log = logging.getLogger("junction.signals")
RED, AMBER, GREEN = "red", "amber", "green"


def states_at(t, shown_green, amber, all_red):
    """Lamp of each phase, t seconds after the cycle started."""
    out = [RED] * len(shown_green)
    for i, g in enumerate(shown_green):
        if t < g:
            out[i] = GREEN
            return out
        if t < g + amber:
            out[i] = AMBER
            return out
        t -= g + amber + all_red
        if t < 0:
            return out
    return out


class UnsafeSignal(RuntimeError):
    pass


class SignalDriver:
    def __init__(self, phases, lamps, amber, all_red, clock=time.monotonic):
        """lamps: approach -> {"red": lamp, "amber": lamp, "green": lamp}, each with on() and off()."""
        self.phases, self.lamps, self.amber, self.all_red, self.clock = phases, lamps, amber, all_red, clock
        self.state = [RED] * len(phases)
        self.changed = [clock()] * len(phases)
        for i in range(len(phases)):
            self._light(i, RED)

    def set(self, new):
        """Apply the states and return the phases that changed.

        A step that comes up to half a second too early after a late tick is held: amber or all-red just
        lasts until its full time. Anything else unsafe puts every lamp at red and raises UnsafeSignal."""
        now, why, short = self.clock(), None, 0.0
        if sum(s != RED for s in new) > 1:
            why = "two conflicting phases would be open"
        for i, (old, s) in enumerate(zip(self.state, new)):
            if s == old or why:
                continue
            if old == GREEN and s == RED:
                why = "green would change to red without amber"
            elif old == AMBER and s == GREEN:
                why = "amber would change back to green"
            elif s == AMBER and old == RED:
                why = "amber without a green before it"
            elif old == AMBER:
                short = max(short, self.amber - (now - self.changed[i]))
            elif s == GREEN:
                others = [j for j in range(len(new)) if j != i]
                if any(self.state[j] != RED for j in others):
                    why = "green would start before the other phase is red"
                else:
                    short = max(short, *(self.all_red - (now - self.changed[j]) for j in others))
        if not why and short > 0.5:
            why = f"amber or all-red would be {short:.1f} s too short"
        if why:
            self.all_stop()
            raise UnsafeSignal(why)
        if short > 1e-6:
            return []
        changes = [i for i in range(len(new)) if new[i] != self.state[i]]
        for i in sorted(changes, key=lambda i: new[i] != RED):            # close first, then open
            self._light(i, new[i])
            self.state[i], self.changed[i] = new[i], now
        return changes

    def all_stop(self):
        for i in range(len(self.phases)):
            self._light(i, RED)
            if self.state[i] != RED:
                self.state[i], self.changed[i] = RED, self.clock()

    def _light(self, i, colour):
        for a in self.phases[i]:
            for name, lamp in self.lamps[a].items():
                if name != colour:
                    lamp.off()
            self.lamps[a][colour].on()

    def close(self):
        self.all_stop()
        for head in self.lamps.values():
            for lamp in head.values():
                getattr(lamp, "close", lambda: None)()


class FakeLamp:
    """Stands in for an LED on a computer without GPIO."""
    lit = False

    def on(self):
        self.lit = True

    def off(self):
        self.lit = False


def make_lamps(phases, pins, gpio=True):
    if not gpio:
        log.warning("GPIO is off: signals are simulated")
        return {a: {c: FakeLamp() for c in (RED, AMBER, GREEN)} for p in phases for a in p}
    from gpiozero import LED                       # fails loudly on purpose: never pretend that real lamps work
    return {a: {c: LED(pins[a][c]) for c in (RED, AMBER, GREEN)} for p in phases for a in p}
