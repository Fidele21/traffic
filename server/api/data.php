<?php
declare(strict_types=1);
require __DIR__ . '/../lib.php';
start_login_session();
if (!logged_in()) out_json(['error' => 'login'], 401);
session_write_close();

[$s, $minutes] = window();
$sessions = rows('SELECT session, MIN(ts) AS first_ts, MAX(ts) AS last_ts FROM health GROUP BY session ORDER BY last_ts DESC LIMIT 100');
if ($s === '') out_json(['empty' => true, 'now' => now_ms()]);
if (!in_array($s, array_column($sessions, 'session'), true)) out_json(['error' => 'unknown session'], 404);
$u = implode(' UNION ALL ', array_map(fn($t) => "SELECT MIN(ts) AS f, MAX(ts) AS l FROM $t WHERE session = ?", array_keys(COLUMNS)));
$b = rows("SELECT MIN(f) AS f, MAX(l) AS l FROM ($u) AS x", array_fill(0, count(COLUMNS), $s))[0];
// The window ends at the session's latest record, so a finished session can still be viewed.
$to = (int) $b['l'] + 1; $from = $minutes > 0 ? max((int) $b['f'], $to - $minutes * 60000) : (int) $b['f'];
$span = max(60000, $to - $from);
$bucket = 60000; foreach ([60000, 120000, 300000, 600000, 1800000, 3600000, 21600000, 86400000] as $c) { $bucket = $c; if ($span / $c <= 60) break; }
$w = ' WHERE session = ? AND ts >= ? AND ts <= ?'; $a = [$s, $from, $to];
$g = "(ts - ts % $bucket)";

$lat = array_map('floatval', array_column(rows("SELECT latency_ms FROM decisions$w ORDER BY latency_ms", $a), 'latency_ms'));
$n = count($lat);
$sens = rows("SELECT COUNT(*) AS n, SUM(CASE WHEN temp_c IS NOT NULL AND humidity IS NOT NULL AND co_rel IS NOT NULL AND no2_rel IS NOT NULL THEN 1 ELSE 0 END) AS valid FROM sensors$w", $a)[0];
$expected = max(1, (int) floor($span / 10000));
out_json([
  'now' => now_ms(), 'session' => $s, 'sessions' => $sessions, 'from' => $from, 'to' => $to, 'bucket' => $bucket,
  'latest' => rows('SELECT * FROM health WHERE session = ? ORDER BY ts DESC LIMIT 1', [$s])[0],
  'decision' => rows('SELECT * FROM decisions WHERE session = ? ORDER BY ts DESC LIMIT 1', [$s])[0] ?? null,
  'approaches' => rows("SELECT approach, SUM(car) AS car, SUM(motorcycle) AS motorcycle, SUM(bus) AS bus, SUM(truck) AS truck, SUM(pcu) AS pcu FROM counts$w GROUP BY approach ORDER BY approach", $a),
  'flow' => rows("SELECT $g AS t, SUM(car) AS car, SUM(motorcycle) AS motorcycle, SUM(bus) AS bus, SUM(truck) AS truck FROM counts$w GROUP BY $g ORDER BY t", $a),
  'control' => rows("SELECT $g AS t, AVG(green1_s) AS green1, AVG(green2_s) AS green2, MAX(latency_ms) AS latency FROM decisions$w GROUP BY $g ORDER BY t", $a),
  'env' => rows("SELECT $g AS t, AVG(temp_c) AS temp, AVG(humidity) AS hum, AVG(co_rel) AS co, AVG(no2_rel) AS no2 FROM sensors$w GROUP BY $g ORDER BY t", $a),
  'fps' => rows("SELECT AVG(fps) AS mean, MIN(fps) AS low FROM health$w", $a)[0],
  'latency' => ['n' => $n, 'p95' => $n ? $lat[(int) ceil(0.95 * $n) - 1] : null],
  'sensorlog' => ['valid' => (int) $sens['valid'], 'expected' => $expected, 'pct' => min(100, 100 * (int) $sens['valid'] / $expected)],
]);
