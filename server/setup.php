<?php
// Opened once, after config.php is filled in: creates the tables and the first administrator.
declare(strict_types=1);
require __DIR__ . '/lib.php';
begin_page();
if (is_installed()) go('login.php');
$code = (string) (cfg()['setup_code'] ?? '');
if (strlen($code) < 12) stop_page('Setup code missing', "<p>Add this line to <code>config.php</code>, with your own code of 12 characters or more, and reload this page:</p><pre>'setup_code' => 'your-own-code',</pre>");
$err = '';
if (is_post()) {
  install();
  $name = clean_name(post('name')); $user = clean_username(post('username'));
  if (too_many()) $err = 'Too many attempts. Try again in 15 minutes.';
  elseif (!hash_equals($code, trim(post('code')))) { failed_attempt(); $err = 'The setup code is not the one in config.php.'; }
  elseif ($name === null) $err = 'Enter your full name.';
  elseif ($user === null) $err = 'Username: 3 to 40 small letters, numbers, dots or dashes.';
  elseif (!good_password(post('password'))) $err = 'Password: ' . PASS_RULE;
  elseif (post('password') !== post('repeat')) $err = 'The two passwords are different.';
  else {
    $id = add_user($user, $name, 'admin', post('password'), false);
    note($user, 'Set up the dashboard and created the first administrator');
    log_in($id); flash('The dashboard is ready. Next, add your Raspberry Pi under Devices.'); go('admin.php');
  }
}
head('Setup');
?>
<main class="box wide"><form method="post" class="card"><h1>Set up the dashboard</h1><p class="mute">This creates the first administrator. You do it only once.</p>
<?php if ($err) echo '<p class="err" role="alert">' . e($err) . '</p>'; echo csrf_field(); ?>
<label for="c">Setup code from config.php</label><input id="c" type="password" name="code" autocomplete="off" required autofocus>
<label for="n">Full name</label><input id="n" name="name" value="<?= e(post('name')) ?>" autocomplete="name" maxlength="80" required>
<label for="u">Username</label><input id="u" name="username" value="<?= e(post('username')) ?>" autocomplete="username" autocapitalize="none" maxlength="40" required>
<label for="p">Password (10 characters or more)</label><input id="p" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required>
<label for="r">Repeat the password</label><input id="r" type="password" name="repeat" autocomplete="new-password" required>
<button class="main">Create administrator</button></form></main></body></html>
