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
/** Line icons, drawn on a 24 by 24 grid. */
function icon(string $n): string {
  static $p = ['grid' => 'M4 4h7v7H4zM13 4h7v4h-7zM13 11h7v9h-7zM4 14h7v6H4z', 'gear' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',
    'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20c1-4 4-5.5 8-5.5s7 1.5 8 5.5', 'down' => 'M12 4v11M7 11l5 5 5-5M4 20h16', 'out' => 'M10 4H5v16h5M9 12h11M16 8l4 4-4 4',
    'turn' => 'M6 9l6 6 6-6', 'plus' => 'M12 5v14M5 12h14', 'print' => 'M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z', 'car' => 'M4 16v-4l2-5h12l2 5v4zM4 12h16M7 16v2M17 16v2',
    'light' => 'M8 3h8v18H8zM12 7.5h.01M12 12h.01M12 16.5h.01', 'temp' => 'M10 4a2 2 0 0 1 4 0v9a4 4 0 1 1-4 0z', 'chip' => 'M7 7h10v10H7zM10 7V4M14 7V4M10 20v-3M14 20v-3M7 10H4M7 14H4M20 10h-3M20 14h-3',
    'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1', 'full' => 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5', 'warn' => 'M12 4l9 16H3zM12 10v4M12 17h.01'];
  return '<svg class="i' . ($n === 'turn' ? ' turn' : '') . '" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $p[$n] . '"/></svg>';
}
function avatar(string $name, string $class = ''): string {
  $w = preg_split('/\s+/u', trim($name)); $f = fn($x) => preg_match('/^./us', $x, $m) ? $m[0] : '';
  return '<span class="av ' . $class . '" aria-hidden="true">' . e(strtoupper($f($w[0]) . (count($w) > 1 ? $f(end($w)) : ''))) . '</span>';
}
const VEHICLES = ['car' => 'Car', 'motorcycle' => 'Motorcycle', 'bus' => 'Bus', 'truck' => 'Truck'];
/** The vehicle shapes, 28 by 18, used by the junction plan and its totals. */
function vehicle_shapes(): string {
  return '<svg width="0" height="0" style="position:absolute" aria-hidden="true"><symbol id="v-car" viewBox="0 0 28 18"><path d="M2 14V9l3-1 4-5h9l4 5 4 1v5z"/><path class="cut" d="M8.5 8l2.5-3.2h2.5V8zM15 4.8h2.5L20 8h-5z"/><circle cx="8" cy="14" r="3"/><circle cx="20.5" cy="14" r="3"/></symbol>'
    . '<symbol id="v-motorcycle" viewBox="0 0 28 18"><g fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="13" r="3.6"/><circle cx="22" cy="13" r="3.6"/><path d="M6 13l5-5h7l4 5M18 8l-2-5h-3M11 8l3 5h4"/></g><path d="M6 6h7v2.5H8z"/></symbol>'
    . '<symbol id="v-bus" viewBox="0 0 28 18"><path d="M2 2h22l2 3v9H2z"/><path class="cut" d="M4.5 4.5h4V8h-4zM10 4.5h4V8h-4zM15.5 4.5h4V8h-4zM21 4.5h2l1.2 2V8H21z"/><circle cx="8" cy="14.5" r="2.8"/><circle cx="20.5" cy="14.5" r="2.8"/></symbol>'
    . '<symbol id="v-truck" viewBox="0 0 28 18"><path d="M1 2h16v12H1zM18 5h5l4 5v4h-9z"/><path class="cut" d="M20 6.8h2.2L24.5 10H20z"/><circle cx="7" cy="14.5" r="2.8"/><circle cx="22" cy="14.5" r="2.8"/></symbol></svg>';
}
/** Plan of the junction seen from above, north at the top, driving on the right. The dashboard colours it live. */
function junction(string $p1 = '', string $p2 = '', bool $labels = false): string {
  $head = fn($id, $x, $y, $s) => "<g class=\"$s\" data-head=\"$id\" transform=\"translate($x $y)\"><rect class=\"case\" width=\"20\" height=\"50\" rx=\"5\"/><circle class=\"lamp r\" cx=\"10\" cy=\"11\" r=\"5.5\"/><circle class=\"lamp a\" cx=\"10\" cy=\"25\" r=\"5.5\"/><circle class=\"lamp g\" cx=\"10\" cy=\"39\" r=\"5.5\"/></g>";
  $stop = fn($id, $c, $s) => "<line class=\"stop $s\" data-stop=\"$id\" $c/>";
  $side = function ($k, $n, $x, $y) {
    $h = "<text class=\"nm\" x=\"$x\" y=\"$y\">$n</text><text class=\"tot\" x=\"$x\" y=\"" . ($y + 28) . "\" data-count=\"$k\">–</text>"; $i = 0;
    foreach (VEHICLES as $v => $name) {
      $cx = $x + 90 * ($i % 2); $cy = $y + 60 + 30 * intdiv($i++, 2);
      $h .= "<g class=\"v\" style=\"color:var(--$v)\"><title>$n, $name</title><use href=\"#v-$v\" x=\"$cx\" y=\"" . ($cy - 15) . "\" width=\"28\" height=\"18\"/><text x=\"" . ($cx + 34) . "\" y=\"$cy\" data-type=\"$k-$v\">–</text></g>";
    }
    return $h;
  };
  return '<svg class="jn" viewBox="0 0 560 400" role="img" aria-label="Junction seen from above">'
    . '<rect class="ground" width="560" height="400" rx="10"/><path class="road" d="M235 0h90v155h235v90H325v155h-90V245H0v-90h235z"/>'
    . '<path class="edge" fill="none" d="M239 0v159H0M321 0v159h239M239 400V241H0M321 400V241h239"/><path class="lane" d="M280 0v136M280 264v136M0 200h216M344 200h216"/>'
    . $stop(1, 'x1="241" x2="278" y1="148" y2="148"', $p1) . $stop(1, 'x1="282" x2="319" y1="252" y2="252"', $p1) . $stop(2, 'y1="161" y2="198" x1="332" x2="332"', $p2) . $stop(2, 'y1="202" y2="239" x1="228" x2="228"', $p2)
    . '<path class="arr" d="M260 74v36M254 102l6 8 6-8M300 326v-36M294 298l6-8 6 8M424 180h-38M394 174l-8 6 8 6M136 220h38M166 214l8 6-8 6"/>'
    . $head(1, 207, 97, $p1) . $head(1, 333, 253, $p1) . $head(2, 340, 97, $p2) . $head(2, 200, 253, $p2)
    . ($labels ? $side('N', 'North', 18, 30) . $side('E', 'East', 380, 30) . $side('W', 'West', 18, 276) . $side('S', 'South', 380, 276) : '') . '</svg>';
}
/** Opens the page frame: navigation on the left, title and tools on top. $sub: links to the parts of this page. */
function top(array $u, string $page, string $title, array $sub = [], string $status = '', string $tools = ''): void {
  $link = function ($h, $t, $id, $i) use ($page, $sub) {
    $s = ''; if ($page === $id && $sub) foreach ($sub as $a => $n) $s .= "<a href=\"#$a\">" . e($n) . '</a>';
    return "<a href=\"$h\"" . ($page === $id ? ' aria-current="page"' : '') . '>' . icon($i) . e($t) . '</a>' . ($s ? "<div class=\"sub\">$s</div>" : '');
  };
  echo '<div class="app"><div class="side"><a class="plate" href="./">' . e(site_name()) . '<small>Edge prototype on Raspberry Pi 5</small></a><nav aria-label="Main">'
    . ($u['must_change'] ? '' : $link('./', 'Dashboard', 'dash', 'grid') . ($u['role'] === 'admin' ? $link('admin.php', 'Administration', 'admin', 'gear') : '')) . $link('account.php', 'My account', 'account', 'user')
    . '</nav></div><main><div class="top"><div><h1>' . e($title) . "</h1>$status</div><div class=\"tools\">$tools"
    . '<details class="menu"><summary class="btn acct" aria-label="Account menu">' . avatar($u['full_name']) . '<span class="nmx">' . e($u['full_name']) . '</span>' . icon('turn') . '</summary><div class="drop"><div class="who">' . avatar($u['full_name'])
    . '<div><b>' . e($u['full_name']) . '</b><div class="mute">' . e($u['username']) . ', ' . e(ROLES[$u['role']] ?? $u['role']) . '</div></div></div><hr><a href="account.php">' . icon('user') . 'My account</a>'
    . '<form method="post" action="logout.php">' . csrf_field() . '<button>' . icon('out') . 'Log out</button></form></div></details></div></div>';
}
/** Closes the page frame. Menus close with Escape or a click elsewhere; password fields get a Show button. */
function foot(): void {
  echo '</main></div>' . common_script() . '</body></html>';
}
function common_script(): string {
  return '<script nonce="' . nonce() . '">(()=>{const m=()=>document.querySelectorAll("details.menu[open]");
addEventListener("click",e=>m().forEach(d=>d.contains(e.target)&&!e.target.closest(".drop a")||(d.open=false)));
addEventListener("keydown",e=>e.key==="Escape"&&m().forEach(d=>{d.open=false;d.firstElementChild.focus()}));
document.querySelectorAll(".pw").forEach(p=>{const i=p.querySelector("input"),b=document.createElement("button");b.type="button";b.textContent="Show";b.setAttribute("aria-label","Show password");b.onclick=()=>{const s=i.type==="password";i.type=s?"text":"password";b.textContent=s?"Hide":"Show";b.setAttribute("aria-label",(s?"Hide":"Show")+" password")};p.append(b)})})()</script>';
}
/** The blue sign beside the login and setup forms. */
function gate(): void { echo '<div class="gate"><div class="art"><div class="plate">' . e(site_name()) . '<small>Vehicle counts and signal timing from a Raspberry Pi 5</small></div>' . junction('green', 'red') . '</div><main>'; }
function password_field(string $id, string $name, string $label, bool $new): string {
  return "<label for=\"$id\">$label</label><div class=\"pw\"><input id=\"$id\" type=\"password\" name=\"$name\" autocomplete=\"" . ($new ? 'new-password" minlength="10" maxlength="72' : 'current-password') . '" required></div>';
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
