<?php
declare(strict_types=1);
require __DIR__ . '/../lib.php';
start_login_session();
if (!logged_in()) { http_response_code(401); exit('Please log in first.'); }
session_write_close();
$t = (string) ($_GET['table'] ?? '');
if (!isset(COLUMNS[$t])) { http_response_code(400); exit('Unknown table'); }
[$s] = window();
$cols = array_merge(['session', 'device', 'ts'], array_keys(COLUMNS[$t]));
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $t . '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $s) . '.csv"');
$o = fopen('php://output', 'w');
fputcsv($o, array_merge(['time_kigali'], $cols), ',', '"', '');
$q = db()->prepare('SELECT ' . implode(',', $cols) . " FROM $t WHERE session = ? ORDER BY ts"); $q->execute([$s]);
$tz = new DateTimeZone('Africa/Kigali');
while ($r = $q->fetch()) {
  $d = (new DateTime('@' . intdiv((int) $r['ts'], 1000)))->setTimezone($tz)->format('Y-m-d H:i:s');
  fputcsv($o, array_merge([$d], array_values($r)), ',', '"', '');
}
