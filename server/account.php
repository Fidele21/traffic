<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$u = begin_private(false, true);
$err = '';
if (is_post()) {
  if (too_many($u['username'])) $err = 'Too many attempts. Try again in 15 minutes.';
  elseif (!password_verify(post('old'), $u['pass_hash'])) { failed_attempt($u['username']); $err = 'The current password is wrong.'; }
  elseif (!good_password(post('password'))) $err = 'New password: ' . PASS_RULE;
  elseif (post('password') !== post('repeat')) $err = 'The two new passwords are different.';
  elseif (post('password') === post('old')) $err = 'Choose a password different from the current one.';
  else {
    set_password($u['id'], post('password'), false); note($u['username'], 'Changed own password');
    log_in($u['id']); flash('Your password was changed. Other devices were logged out.'); go('account.php');
  }
}
head('My account');
top($u, 'account', 'My account');
echo flash();
?>
<div class="grid"><section class="card s5"><div class="profile"><?= avatar($u['full_name'], 'big') ?><div><h2><?= e($u['full_name']) ?></h2><span class="tag blue"><?= e(ROLES[$u['role']] ?? $u['role']) ?></span></div></div>
<dl class="facts"><dt>Username</dt><dd><?= e($u['username']) ?></dd><dt>Can do</dt><dd><?= $u['role'] === 'admin' ? 'See and export data, manage users and devices' : 'See and export data' ?></dd><dt>Last login</dt><dd><?= when($u['last_login_ts']) ?></dd><dt>Account created</dt><dd><?= when($u['created_ts']) ?></dd></dl></section>
<section class="card s7"><form method="post" class="form" style="max-width:420px"><h2><?= $u['must_change'] ? 'Choose your own password' : 'Change password' ?></h2>
<div class="mute"><?= $u['must_change'] ? 'You logged in with a temporary password. Replace it to continue.' : 'Your other devices are logged out when you change it.' ?></div>
<?php if ($err) echo '<p class="err" role="alert">' . e($err) . '</p>'; echo csrf_field();
echo password_field('o', 'old', $u['must_change'] ? 'Temporary password' : 'Current password', false) . password_field('p', 'password', 'New password (10 characters or more)', true) . password_field('r', 'repeat', 'Repeat the new password', true); ?>
<button class="main">Save password</button></form></section></div>
<?php foot();
