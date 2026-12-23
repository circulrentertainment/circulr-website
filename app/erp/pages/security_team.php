<?php
// A team member's own page: change their password, and see what they have access to.
$u = erp_user();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (erp_throttled()) $err = 'Too many attempts. Wait 15 minutes and try again.';
    elseif (!password_verify(is_string($_POST['current'] ?? null) ? $_POST['current'] : '', $u['pass_hash'])) { erp_attempt(false); $err = 'Your current password is not right.'; }
    elseif ($e = user_password_error($pw, $u['username'])) $err = $e;
    elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two new passwords don’t match.';
    else {
        q('UPDATE erp_users SET pass_hash = ?, pass_changed_at = NOW() WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        erp_log('password_changed');
        erp_sign_in_staff(q('SELECT * FROM erp_users WHERE id = ?', [$u['id']])->fetch());
        flash('Password changed. Any other signed-in browser has been signed out.');
        redirect('security');
    }
}
page_start('Password & sign-in', '');
echo head_row('YOUR SIGN-IN', $u['name'] !== '' ? $u['name'] : $u['username']);
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<div class="grid2">
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <h2>Change password</h2>
    <input type="hidden" name="username" value="<?= h($u['username']) ?>" autocomplete="username">
    <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password<input type="password" name="password" required minlength="<?= USER_PASS_MIN ?>" autocomplete="new-password"></label>
    <label>New password again<input type="password" name="password2" required minlength="<?= USER_PASS_MIN ?>" autocomplete="new-password"></label>
    <button class="btn pri" type="submit">Change password</button>
  </form>
  <section class="card stack">
    <h2>What you have access to</h2>
    <?php if (!$u['can']): ?><p>Nothing yet. Ask the owner to turn on the sections you need.</p><?php else: ?>
    <ul class="acc-list"><?php foreach ($u['can'] as $a => $ops) echo '<li><b>' . h(ACCESS_AREAS[$a][0]) . '</b> ' . h(user_ops_text($ops)) . '</li>'; ?></ul><?php endif; ?>
  </section>
</div>
<?php
page_end();
