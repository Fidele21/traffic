"""Green-time rules: equations (1) to (3) of the proposal. No hardware and no clock here."""


def webster(critical_ratios, lost_total, max_cycle=120.0):
    """Plan A. Returns (cycle, [effective green per phase])."""
    y_sum = sum(critical_ratios)
    if y_sum <= 0:
        raise ValueError("Webster's method needs some traffic")
    cycle = max_cycle if y_sum >= 1 else min(max_cycle, (1.5 * lost_total + 5) / (1 - y_sum))
    cycle = float(round(cycle))
    return cycle, [(cycle - lost_total) * y / y_sum for y in critical_ratios]


def allocate(demands, green_total, min_green):
    """Plans B and C: share the green in proportion to demand, with a minimum for each of two phases."""
    total = sum(demands)
    if total <= 0:
        return [green_total / 2] * 2
    g1 = min(max(green_total * demands[0] / total, min_green), green_total - min_green)
    return [g1, green_total - g1]


def phase_demands(counts, phases, pcu=None):
    """Critical (largest) approach demand per phase. pcu=None counts every vehicle as one (plan B)."""
    def demand(a):
        return sum((pcu[c] if pcu else 1) * n for c, n in counts.get(a, {}).items())
    return [max(demand(a) for a in p) for p in phases]


def decide(cfg, phases, counts, stale=False):
    """Returns (plan label, [effective greens]) for the next cycle."""
    if cfg.plan == "A":
        return "A", list(cfg.fixed_green_s)
    if stale:
        return "fallback", list(cfg.fixed_green_s)
    d = phase_demands(counts, phases, cfg.pcu if cfg.plan == "C" else None)
    return cfg.plan, allocate(d, cfg.green_total, cfg.min_green_s)
