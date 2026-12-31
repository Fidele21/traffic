<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
begin_page();
if (!is_installed()) go('setup.php');
if (user()) go('./');
$err = '';
if (is_post()) {
  $name = clean_username(post('username')) ?? '';
  if (too_many($name)) $err = 'Too many attempts. Try again in 15 minutes.';
  else {
    $u = $name === '' ? null : rows('SELECT * FROM users WHERE username = ?', [$name])[0] ?? null;
    // An unknown username takes as long as a wrong password, so the answer does not show which accounts exist.
    $ok = password_verify(post('password'), $u['pass_hash'] ?? '$2y$10$ErCl2omwfEuEVrO0uXRH7uZ9bMuBQUWSWnzm8Y.Wwukon1o1r.qAG');
    if ($ok && $u && $u['active']) {
      run('DELETE FROM login_attempts WHERE ip IN (?, ?)', [(string) $_SERVER['REMOTE_ADDR'], "u:$name"]);
      run('UPDATE users SET last_login_ts = ? WHERE id = ?', [now_ms(), $u['id']]);
      log_in($u['id']); note($name, 'Logged in'); go('./');
    }
    failed_attempt($name); $err = 'Wrong username or password.';
  }
}
head('Log in');
?>
<main class="box"><form method="post" class="card"><h1><?= e(site_name()) ?></h1>
<?php if ($err) echo '<p class="err" role="alert">' . e($err) . '</p>'; echo csrf_field(); ?>
<label for="u">Username</label><input id="u" name="username" value="<?= e(post('username')) ?>" autocomplete="username" autocapitalize="none" required autofocus>
<label for="p">Password</label><input id="p" type="password" name="password" autocomplete="current-password" required>
<button class="main">Log in</button><p class="mute">Forgot your password? Ask an administrator to reset it.</p></form></main></body></html>
