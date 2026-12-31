<?php
// Accounts, device keys, test data and the activity list. Administrators only.
declare(strict_types=1);
require __DIR__ . '/lib.php';
$me = begin_private(true);
$err = '';

if (is_post()) {
  $do = post('do'); $done = '';
  if ($do === 'add_user') {
    $name = clean_name(post('name')); $user = clean_username(post('username')); $role = post('role');
    if ($name === null) $err = 'Enter the full name.';
    elseif ($user === null) $err = 'Username: 3 to 40 small letters, numbers, dots or dashes.';
    elseif (!isset(ROLES[$role])) $err = 'Choose a role.';
    elseif (rows('SELECT 1 FROM users WHERE username = ?', [$user])) $err = 'That username already exists.';
    else {
      $pw = temp_password(); add_user($user, $name, $role, $pw, true);
      $_SESSION['once'] = ['user', $user, $pw]; $done = "Created the account $user (" . ROLES[$role] . ')';
    }
  } elseif (in_array($do, ['reset', 'block', 'unblock', 'role', 'delete_user'], true)) {
    $t = rows('SELECT * FROM users WHERE id = ?', [post('id')])[0] ?? null;
    if (!$t) $err = 'That account no longer exists.';
    elseif ($t['id'] === $me['id']) $err = 'You cannot do this to your own account, so there is always an administrator.';
    elseif ($do === 'reset') { $pw = temp_password(); set_password($t['id'], $pw, true); $_SESSION['once'] = ['user', $t['username'], $pw]; $done = "Reset the password of {$t['username']}"; }
    elseif ($do === 'block' || $do === 'unblock') { run('UPDATE users SET active = ?, version = version + 1 WHERE id = ?', [$do === 'unblock' ? 1 : 0, $t['id']]); $done = ($do === 'block' ? 'Blocked ' : 'Unblocked ') . $t['username']; }
    elseif ($do === 'role') {
      if (!isset(ROLES[post('role')])) $err = 'Choose a role.';
      else { run('UPDATE users SET role = ? WHERE id = ?', [post('role'), $t['id']]); $done = "Changed {$t['username']} to " . ROLES[post('role')]; }
    } else { run('DELETE FROM users WHERE id = ?', [$t['id']]); $done = "Deleted the account {$t['username']}"; }
  } elseif ($do === 'add_device' || $do === 'new_key') {
    $d = trim(post('name')); $exists = (bool) rows('SELECT 1 FROM devices WHERE name = ?', [$d]);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{1,39}$/D', $d)) $err = 'Device name: 2 to 40 letters, numbers or dashes.';
    elseif ($do === 'add_device' && $exists) $err = 'That device already exists. Use New key instead.';
    elseif ($do === 'new_key' && !$exists) $err = 'That device no longer exists.';
    else {
      $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); set_device($d, $key);
      $_SESSION['once'] = ['device', $d, 'DASHBOARD_URL=' . base_url() . "\nDEVICE_KEY=$key\n"]; $done = ($exists ? 'Made a new key for device ' : 'Added the device ') . $d;
    }
  } elseif ($do === 'device_off' || $do === 'device_on') {
    if (run('UPDATE devices SET active = ? WHERE name = ?', [$do === 'device_on' ? 1 : 0, post('name')])) $done = ($do === 'device_on' ? 'Allowed device ' : 'Stopped device ') . post('name');
  } elseif ($do === 'clear_demo') {
    $n = 0; foreach (array_keys(COLUMNS) as $t) $n += run("DELETE FROM $t WHERE session LIKE 'demo-%'");
    $done = "Deleted the test data ($n records)";
  }
  if ($done !== '') { note($me['username'], $done); flash("$done."); go('admin.php'); }
  if ($err === '') go('admin.php');
}
$once = $_SESSION['once'] ?? null; unset($_SESSION['once']);
$users = rows('SELECT * FROM users ORDER BY full_name'); $devices = rows('SELECT * FROM devices ORDER BY name');
/** A one-button form. */
function btn(string $do, array $f, string $label, string $ask = '', string $class = ''): string {
  $h = ''; foreach ($f as $k => $v) $h .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
  return '<form method="post"' . ($ask ? ' data-ask="' . e($ask) . '"' : '') . '>' . csrf_field() . $h . '<button name="do" value="' . $do . '" class="small ' . $class . '">' . $label . '</button></form>';
}
head('Administration');
top($me, 'admin', 'Administration', ['users' => 'Users', 'devices' => 'Devices', 'testdata' => 'Test data', 'activity' => 'Recent activity']); echo flash();
if ($err) echo '<p class="err" role="alert">' . e($err) . '</p>';
if ($once): [$kind, $who, $secret] = $once; ?>
<section class="card block once"><h2><?= $kind === 'user' ? 'Temporary password for ' . e($who) : 'Key file for ' . e($who) ?></h2>
<div class="mute"><?= $kind === 'user' ? 'Give it to the user privately. They must choose their own password at the first login.'
  : 'Save this as <code>dashboard.env</code> in the <code>edge</code> folder on the Raspberry Pi. Keep it private.' ?> <b>It is shown only this once.</b></div>
<pre id="secret"><?= e($secret) ?></pre><button id="copy" class="main"><?= icon('copy') ?><span>Copy</span></button> <?php if ($kind === 'device') echo '<button id="save">' . icon('down') . 'Download dashboard.env</button>'; ?></section>
<?php endif; ?>
<section class="card block" id="users"><h2>Users</h2><div class="mute">Administrators manage accounts and devices. Viewers see the dashboard and download CSV files.</div>
<div class="wrap"><table class="list"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($users as $x): $mine = $x['id'] === $me['id']; $id = ['id' => $x['id']]; ?>
<tr><td><div class="person"><?= avatar($x['full_name']) . e($x['full_name']) ?></div></td><td><?= e($x['username']) ?></td><td><span class="tag <?= $x['role'] === 'admin' ? 'blue' : '' ?>"><?= e(ROLES[$x['role']] ?? $x['role']) ?></span></td>
<td><?= $x['active'] ? ($x['must_change'] ? '<span class="tag warn">Temporary password</span>' : '<span class="tag good">Active</span>') : '<span class="tag bad">Blocked</span>' ?></td><td><?= when($x['last_login_ts']) ?></td><td><?php if ($mine) echo '<span class="mute">You</span>'; else { $to = $x['role'] === 'admin' ? 'viewer' : 'admin';
  echo '<div class="acts">' . btn('reset', $id, 'Reset password', "Reset the password of {$x['username']}? The current one stops working.")
    . btn('role', $id + ['role' => $to], $to === 'admin' ? 'Make admin' : 'Make viewer', "Change {$x['username']} to " . ROLES[$to] . '?')
    . ($x['active'] ? btn('block', $id, 'Block', "Block {$x['username']}? They are logged out at once.") : btn('unblock', $id, 'Unblock'))
    . btn('delete_user', $id, 'Delete', "Delete the account {$x['username']}? This cannot be undone.", 'danger') . '</div>'; } ?></td></tr>
<?php endforeach; $keep = $err && post('do') === 'add_user'; ?></tbody></table></div>
<details class="adder"<?= $keep ? ' open' : '' ?>><summary class="btn main"><?= icon('plus') ?>Add user</summary><form method="post" class="row"><?= csrf_field() ?><div><label for="n">Full name</label><input id="n" name="name" maxlength="80" value="<?= $keep ? e(post('name')) : '' ?>" required></div>
<div><label for="u">Username</label><input id="u" name="username" maxlength="40" autocapitalize="none" autocomplete="off" value="<?= $keep ? e(post('username')) : '' ?>" required></div>
<div><label for="ro">Role</label><select id="ro" name="role"><option value="viewer">Viewer</option><option value="admin">Administrator</option></select></div><button class="main" name="do" value="add_user">Create account</button></form></details></section>
<section class="card block" id="devices"><h2>Devices</h2><div class="mute">Each Raspberry Pi has its own key. Only a device with a valid key can send data.</div>
<div class="wrap"><table class="list"><thead><tr><th>Device</th><th>Status</th><th>Last data received</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($devices as $d): $f = ['name' => $d['name']]; ?><tr><td><b><?= e($d['name']) ?></b></td><td><?= $d['active'] ? '<span class="tag good">Allowed</span>' : '<span class="tag bad">Stopped</span>' ?></td><td><?= when($d['last_seen_ts']) ?></td><td><div class="acts"><?=
  btn('new_key', $f, 'New key', "Make a new key for {$d['name']}? The old key stops working.") . ($d['active'] ? btn('device_off', $f, 'Stop', "Stop accepting data from {$d['name']}?") : btn('device_on', $f, 'Allow')) ?></div></td></tr>
<?php endforeach; if (!$devices) echo '<tr><td colspan="4" class="mute">No device yet. Add your Raspberry Pi below.</td></tr>'; ?></tbody></table></div>
<details class="adder"<?= $devices && post('do') !== 'add_device' ? '' : ' open' ?>><summary class="btn main"><?= icon('plus') ?>Add device</summary><form method="post" class="row"><?= csrf_field() ?><div style="flex:0 1 260px"><label for="d">Device name</label><input id="d" name="name" maxlength="40" value="<?= $devices ? '' : 'pi5-01' ?>" autocomplete="off" required></div><button class="main" name="do" value="add_device">Create key</button></form></details></section>
<section class="card block" id="testdata"><h2>Test data</h2><div class="mute" style="margin-bottom:10px">Removes only the sessions made by demo.py. Real measurements are kept.</div><?= btn('clear_demo', [], 'Delete test data', 'Delete all test data? This cannot be undone.', 'danger') ?></section>
<section class="card block" id="activity"><h2>Recent activity</h2><div class="wrap"><table class="list"><thead><tr><th>Time (Kigali)</th><th>User</th><th>Action</th></tr></thead><tbody>
<?php foreach (rows('SELECT * FROM activity ORDER BY ts DESC LIMIT 50') as $a) echo '<tr><td>' . when($a['ts']) . '</td><td>' . e($a['actor']) . '</td><td>' . e($a['action']) . '</td></tr>'; ?></tbody></table></div></section>
<script nonce="<?= nonce() ?>">
document.querySelectorAll('form[data-ask]').forEach(f=>f.onsubmit=()=>confirm(f.dataset.ask));
const s=document.getElementById('secret'),c=document.getElementById('copy'),d=document.getElementById('save');
if(c)c.onclick=async()=>{try{await navigator.clipboard.writeText(s.textContent.trim());c.lastChild.textContent='Copied'}catch(e){getSelection().selectAllChildren(s);c.lastChild.textContent='Press Ctrl+C'}};
if(d)d.onclick=()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([s.textContent]));a.download='dashboard.env';a.click()};
</script>
<?php foot();
