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
echo '<main>'; top($u, 'account');
?>
<div class="box" style="margin-top:4vh"><?= flash() ?><form method="post" class="card"><h2><?= $u['must_change'] ? 'Choose your own password' : 'Change my password' ?></h2>
<p class="mute"><?= $u['must_change'] ? 'You logged in with a temporary password. Replace it to continue.' : e($u['full_name']) . ' (' . e($u['username']) . '), ' . e(ROLES[$u['role']] ?? $u['role']) ?></p>
<?php if ($err) echo '<p class="err" role="alert">' . e($err) . '</p>'; echo csrf_field(); ?>
<label for="o"><?= $u['must_change'] ? 'Temporary password' : 'Current password' ?></label><input id="o" type="password" name="old" autocomplete="current-password" required>
<label for="p">New password (10 characters or more)</label><input id="p" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required>
<label for="r">Repeat the new password</label><input id="r" type="password" name="repeat" autocomplete="new-password" required>
<button class="main">Save password</button></form></div></main></body></html>
