<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
ini_set('display_errors', '0');

const COLUMNS = [
  'counts'    => ['approach'=>'s10','car'=>'i','motorcycle'=>'i','bus'=>'i','truck'=>'i','pcu'=>'f'],
  'decisions' => ['plan'=>'s10','cycle_s'=>'f','green1_s'=>'f','green2_s'=>'f','latency_ms'=>'f'],
  'sensors'   => ['temp_c'=>'f?','humidity'=>'f?','co_rel'=>'f?','no2_rel'=>'f?','nh3_raw'=>'f?'],
  'health'    => ['fps'=>'f?','cpu_temp'=>'f?','mem_pct'=>'f?','pending'=>'i?','signal1'=>'c?','signal2'=>'c?'],
];

function cfg(): array {
  static $c = null;
  if ($c === null) {
    $f = __DIR__ . '/config.php';
    if (!is_file($f)) { http_response_code(500); exit('config.php is missing. Run make_config.py and upload the file it creates.'); }
    $c = require $f;
  }
  return $c;
}
function db(): PDO {
  static $p = null;
  if ($p === null) {
    $c = cfg();
    try {
      $p = new PDO($c['db_dsn'], $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    } catch (PDOException $e) {
      error_log('dashboard db: ' . $e->getMessage());
      http_response_code(503); exit('Database connection failed. Check the database name, user and password in config.php.');
    }
  }
  return $p;
}
function rows(string $sql, array $a = []): array { $s = db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function now_ms(): int { return (int) round(microtime(true) * 1000); }
function out_json(array $d, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function start_login_session(): void {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_name('ktdash');
  session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
  session_start();
}
function logged_in(): bool { return ($_SESSION['ok'] ?? false) === true; }
/** The session filter and time window shared by the dashboard. */
function window(): array {
  $session = (string) ($_GET['session'] ?? '');
  if ($session === '') { $r = rows('SELECT session FROM health ORDER BY ts DESC LIMIT 1'); $session = $r[0]['session'] ?? ''; }
  return [$session, (int) ($_GET['minutes'] ?? 0)];
}
