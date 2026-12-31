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

/** Stops with a readable page. Used for problems the site owner must fix. */
function stop_page(string $title, string $html, int $code = 500): void {
  http_response_code($code);
  if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) { header('Content-Type: text/plain; charset=utf-8'); exit("$title. " . strip_tags($html)); }
  header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
  echo '<!DOCTYPE html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title)
    . '</title><body style="font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 16px"><h1 style="font-size:22px">' . e($title) . "</h1>$html";
  exit;
}
function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function cfg(): array {
  static $c = null;
  if ($c === null) {
    $f = __DIR__ . '/config.php';
    if (!is_file($f)) stop_page('config.php is missing', '<p>Copy <code>config.sample.php</code> to <code>config.php</code> in the same folder, fill in the four values and reload this page.</p>');
    try { $c = require $f; } catch (ParseError $x) { stop_page('config.php has a typing mistake', '<p>Look near line ' . $x->getLine() . '. Each value needs quotes around it and a comma after it.</p>'); }
    if (!is_array($c)) stop_page('config.php is not valid', '<p>Start again from <code>config.sample.php</code>.</p>');
    $todo = array_keys(array_filter($c, fn($v) => is_string($v) && str_starts_with($v, 'PUT_')));
    if (!isset($c['db_dsn'])) foreach (['db_name', 'db_user', 'db_pass'] as $k) if (!isset($c[$k])) $todo[] = $k;
    if ($todo) stop_page('config.php is not complete', '<p>Open <code>config.php</code> in File Manager and fill in: <b>' . e(implode(', ', $todo)) . '</b>. Then reload this page.</p>');
  }
  return $c;
}
function db(): PDO {
  static $p = null;
  if ($p === null) {
    $c = cfg();
    try {
      $dsn = $c['db_dsn'] ?? 'mysql:host=' . ($c['db_host'] ?? 'localhost') . ';dbname=' . $c['db_name'] . ';charset=utf8mb4';
      $p = new PDO($dsn, $c['db_user'] ?? null, $c['db_pass'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    } catch (PDOException $x) {
      error_log('dashboard db: ' . $x->getMessage());
      stop_page('Database connection failed', '<p>Check the database name, user and password in <code>config.php</code>, and that the user was added to the database with all privileges.</p>', 503);
    }
  }
  return $p;
}
function is_sqlite(): bool { return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'; }
function rows(string $sql, array $a = []): array { $s = db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function now_ms(): int { return (int) round(microtime(true) * 1000); }
function out_json(array $d, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
function run(string $sql, array $a = []): int { $s = db()->prepare($sql); $s->execute($a); return $s->rowCount(); }

// ---- installation ----
function has_table(string $t): bool { try { db()->query("SELECT 1 FROM $t LIMIT 1")->fetchAll(); return true; } catch (PDOException $x) { return false; } }
function install(): void {
  $end = is_sqlite() ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
  foreach (require __DIR__ . '/schema.php' as $t => $sql) if (!has_table($t)) foreach ($sql as $i => $q) db()->exec($q . ($i === 0 ? $end : ''));
}
function is_installed(): bool { return has_table('users') && rows('SELECT COUNT(*) AS n FROM users')[0]['n'] > 0; }

// ---- accounts ----
const ROLES = ['admin' => 'Administrator', 'viewer' => 'Viewer'];
const PASS_RULE = 'Use 10 to 72 characters.';
function new_id(): string { return bin2hex(random_bytes(8)); }
function clean_username(string $u): ?string { $u = strtolower(trim($u)); return preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/D', $u) ? $u : null; }
function clean_name(string $n): ?string { $n = trim($n); return preg_match('/^[^\p{C}<>]{2,80}$/uD', $n) ? $n : null; }
function good_password(string $p): bool { return strlen($p) >= 10 && strlen($p) <= 72 && !str_contains($p, "\0"); }
/** A temporary password without characters that look alike. */
function temp_password(): string { $c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $p = ''; for ($i = 0; $i < 14; $i++) $p .= $c[random_int(0, strlen($c) - 1)]; return $p; }
function add_user(string $username, string $name, string $role, string $password, bool $temporary): string {
  $id = new_id();
  run('INSERT INTO users (id, username, full_name, role, pass_hash, active, must_change, version, created_ts) VALUES (?,?,?,?,?,1,?,1,?)',
    [$id, $username, $name, $role, password_hash($password, PASSWORD_DEFAULT), $temporary ? 1 : 0, now_ms()]);
  return $id;
}
/** Every other login of this user ends, because the version changes. */
function set_password(string $id, string $password, bool $temporary): void {
  run('UPDATE users SET pass_hash = ?, must_change = ?, version = version + 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $temporary ? 1 : 0, $id]);
}
function set_device(string $name, string $key): void {
  if (run('UPDATE devices SET key_hash = ?, active = 1 WHERE name = ?', [hash('sha256', $key), $name]) === 0 && !rows('SELECT 1 FROM devices WHERE name = ?', [$name]))
    run('INSERT INTO devices (name, key_hash, active, created_ts) VALUES (?,?,1,?)', [$name, hash('sha256', $key), now_ms()]);
}
function note(string $actor, string $action): void { run('INSERT INTO activity (id, ts, actor, action) VALUES (?,?,?,?)', [new_id(), now_ms(), $actor, substr($action, 0, 160)]); }

// ---- failed attempts: 10 per address and 30 per username in 15 minutes ----
function too_many(string $username = ''): bool {
  $n = fn($k) => (int) rows('SELECT COUNT(*) AS n FROM login_attempts WHERE ip = ? AND ts > ?', [$k, now_ms() - 900000])[0]['n'];
  return $n((string) $_SERVER['REMOTE_ADDR']) >= 10 || ($username !== '' && $n("u:$username") >= 30);
}
function failed_attempt(string $username = ''): void {
  run('DELETE FROM login_attempts WHERE ts < ?', [now_ms() - 86400000]);
  foreach (array_filter([(string) $_SERVER['REMOTE_ADDR'], $username !== '' ? "u:$username" : '']) as $k) run('INSERT INTO login_attempts (ip, ts) VALUES (?, ?)', [$k, now_ms()]);
}

// ---- sessions ----
function is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }
function base_url(): string { return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'); }
function start_login_session(): void {
  ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '43200');
  session_name('ktdash');
  session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => is_https()]);
  session_start();
}
function log_in(string $id): void {
  session_regenerate_id(true);
  $_SESSION = ['uid' => $id, 'at' => time(), 'ver' => (int) rows('SELECT version FROM users WHERE id = ?', [$id])[0]['version']];
}
/** The logged-in user, read from the database each time so that a blocked account stops at once. A login lasts 12 hours. */
function user(): ?array {
  if (!isset($_SESSION['uid']) || time() - $_SESSION['at'] > 43200) return null;
  $u = rows('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']])[0] ?? null;
  return $u && (int) $u['version'] === $_SESSION['ver'] ? $u : null;
}
function go(string $to): void { header("Location: $to"); exit; }
/** For the data API: a user who has already replaced the temporary password. */
function api_user(): ?array { $u = user(); return $u && !$u['must_change'] ? $u : null; }

// ---- pages ----
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
/** True for a form sent from this site. */
function is_post(): bool {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
  if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) stop_page('This page has expired', '<p><a href="./">Open the site again</a> and repeat the last step.</p>', 400);
  return true;
}
function post(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? $v : ''; }
function nonce(): string { static $n = null; return $n ??= base64_encode(random_bytes(16)); }
/** Starts a web page: https, session and security headers. */
function begin_page(): void {
  if ((cfg()['force_https'] ?? false) && !is_https() && $_SERVER['REQUEST_METHOD'] === 'GET') go('https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
  start_login_session();
  header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
  header("Content-Security-Policy: default-src 'self'; script-src 'nonce-" . nonce() . "'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}
/** Starts a page that needs a login. */
function begin_private(bool $admin = false, bool $changing = false): array {
  begin_page();
  $u = user();
  if (!$u) go('login.php');
  if ($u['must_change'] && !$changing) go('account.php');
  if ($admin && $u['role'] !== 'admin') stop_page('For administrators only', '<p><a href="./">Back to the dashboard</a></p>', 403);
  return $u;
}
function site_name(): string { return (string) (cfg()['site_name'] ?? 'Kigali Junction Monitor'); }
function head(string $title): void {
  $v = @filemtime(__DIR__ . '/style.css');
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><link rel="icon" href="icon.svg"><title>'
    . e($title) . '</title><link rel="stylesheet" href="style.css?v=' . $v . '"></head><body>';
}
function top(array $u, string $page, string $extra = ''): void {
  $link = fn($h, $t, $id) => "<a href=\"$h\"" . ($page === $id ? ' aria-current="page"' : '') . '>' . e($t) . '</a>';
  echo '<header><div><h1>' . e(site_name()) . '</h1><div class="mute">Edge prototype on Raspberry Pi 5</div></div><div class="nav">' . $extra
    . '<nav>' . ($u['must_change'] ? '' : $link('./', 'Dashboard', 'dash') . ($u['role'] === 'admin' ? $link('admin.php', 'Administration', 'admin') : ''))
    . $link('account.php', 'My account', 'account') . '</nav><form method="post" action="logout.php">' . csrf_field() . '<button>Log out</button></form></div></header>';
}
function flash(?string $msg = null): string {
  if ($msg !== null) { $_SESSION['flash'] = $msg; return ''; }
  $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
  return $m === '' ? '' : '<p class="ok" role="status">' . e($m) . '</p>';
}
function when($ts): string { return $ts ? (new DateTime('@' . intdiv((int) $ts, 1000)))->setTimezone(new DateTimeZone('Africa/Kigali'))->format('j M Y, H:i') : 'Never'; }

/** The session filter and time window shared by the dashboard. */
function window(): array {
  $session = (string) ($_GET['session'] ?? '');
  if ($session === '') { $r = rows('SELECT session FROM health ORDER BY ts DESC LIMIT 1'); $session = $r[0]['session'] ?? ''; }
  return [$session, (int) ($_GET['minutes'] ?? 0)];
}
