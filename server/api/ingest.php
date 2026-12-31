<?php
// Receives batches from the Raspberry Pi. Safe to call twice with the same data: uid stops duplicates.
declare(strict_types=1);
require __DIR__ . '/../lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out_json(['error' => 'POST only'], 405);
$key = (string) ($_SERVER['HTTP_X_DEVICE_KEY'] ?? '');
$device = null;
if ($key !== '') $device = rows('SELECT name FROM devices WHERE key_hash = ? AND active = 1', [hash('sha256', $key)])[0]['name'] ?? null;
if ($device === null) out_json(['error' => 'unknown device key'], 401);

$raw = file_get_contents('php://input', false, null, 0, 1048577);
if (strlen($raw) > 1048576) out_json(['error' => 'batch too large'], 413);
$body = json_decode($raw, true);
if (!is_array($body) || !is_array($body['records'] ?? null) || count($body['records']) > 500) out_json(['error' => 'send {"records":[...]} with at most 500 records'], 400);

/** Returns [ok, value]. */
function check(string $type, $v): array {
  if (str_ends_with($type, '?')) { if ($v === null) return [true, null]; $type = substr($type, 0, -1); }
  if ($type === 'i') return [is_int($v) && $v >= 0 && $v < 1000000000, $v];
  if ($type === 'f') return [(is_int($v) || is_float($v)) && is_finite((float) $v) && abs($v) < 1e9, is_numeric($v) ? (float) $v : null];
  if ($type === 'c') return [in_array($v, ['red', 'amber', 'green'], true), $v];
  $max = (int) substr($type, 1);
  return [is_string($v) && (bool) preg_match('/^[A-Za-z0-9 _.:-]{1,' . $max . '}$/', $v), $v];
}
$ignore = is_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
$rejected = []; $saved = 0; $stmts = [];
db()->beginTransaction();
foreach ($body['records'] as $i => $r) {
  $uid = is_array($r) && is_string($r['uid'] ?? null) ? $r['uid'] : '';
  $t = is_array($r) && is_string($r['type'] ?? null) ? $r['type'] : '';
  $why = null; $vals = [];
  if (!preg_match('/^[0-9a-f]{32}$/', $uid)) $why = 'bad uid';
  elseif (!isset(COLUMNS[$t])) $why = 'unknown type';
  elseif (!is_int($r['ts'] ?? null) || $r['ts'] < 1600000000000 || $r['ts'] > now_ms() + 600000) $why = 'bad time: check the clock on the Pi';
  elseif (!check('s60', $r['session'] ?? null)[0]) $why = 'bad session name';
  else foreach (COLUMNS[$t] as $col => $type) { [$ok, $v] = check($type, $r[$col] ?? null); if (!$ok) { $why = "bad value for $col"; break; } $vals[] = $v; }
  if ($why !== null) { $rejected[] = ['index' => $i, 'uid' => $uid, 'reason' => $why]; continue; }
  if (!isset($stmts[$t])) {
    $cols = array_merge(['uid', 'device', 'session', 'ts'], array_keys(COLUMNS[$t]));
    $stmts[$t] = db()->prepare("$ignore INTO $t (" . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')');
  }
  $stmts[$t]->execute(array_merge([$uid, $device, $r['session'], $r['ts']], $vals));
  $saved += $stmts[$t]->rowCount();
}
run('UPDATE devices SET last_seen_ts = ? WHERE name = ?', [now_ms(), $device]);
db()->commit();
out_json(['saved' => $saved, 'rejected' => $rejected]);
