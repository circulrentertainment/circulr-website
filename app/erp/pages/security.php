<?php
if (erp_user()) { require __DIR__ . '/security_team.php'; return; }
$o = erp_owner();
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if (!password_verify((string)($_POST['current'] ?? ''), $o['pass_hash'])) {
        $err = 'Your current password is not right.';
    } elseif ($act === 'password') {
        $pw = (string)($_POST['password'] ?? '');
        if (mb_strlen($pw) < 12) $err = 'Use a password of at least 12 characters.';
        elseif ($pw !== (string)($_POST['password2'] ?? '')) $err = 'The two new passwords don’t match.';
        else {
            q('UPDATE erp_owner SET pass_hash = ?, pass_changed_at = NOW() WHERE id = 1', [password_hash($pw, PASSWORD_DEFAULT)]);
            erp_owner(true);
            erp_log('password_changed');
            erp_sign_in();
            flash('Password changed. Any other signed-in browser has been signed out.');
            redirect('security');
        }
    } elseif ($act === 'recovery') {
        [$plain, $hashes] = make_recovery_codes();
        q('UPDATE erp_owner SET recovery = ? WHERE id = 1', [json_encode($hashes)]);
        erp_log('recovery_codes_renewed');
        $_SESSION['show_recovery'] = $plain;
        redirect('security');
    }
}
$left = count(json_decode($o['recovery'], true) ?: []);
$show = $_SESSION['show_recovery'] ?? null;
unset($_SESSION['show_recovery']);

page_start('Password & sign-in', '');
echo head_row('SECURITY', 'Password & sign-in');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if ($show): ?>
<section class="card stack warn-card">
  <h2><?= isset($_GET['new']) ? 'You’re set up. Save these recovery codes now' : 'Your new recovery codes' ?></h2>
  <p>If you lose your phone, each code below signs you in once, in place of the 6-digit code. <b>They are shown only this once.</b> Write them down or save them in a password manager, somewhere other than this computer.</p>
  <ul class="codes"><?php foreach ($show as $c) echo '<li><code>' . h($c) . '</code></li>'; ?></ul>
  <p><button class="btn" type="button" data-print>Print them</button></p>
</section>
<?php endif; ?>
<div class="grid2">
  <form method="post" class="card stack">
    <?= csrf_field() ?><input type="hidden" name="act" value="password">
    <h2>Change password</h2>
    <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
    <label>New password again<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>
    <button class="btn pri" type="submit">Change password</button>
  </form>
  <form method="post" class="card stack">
    <?= csrf_field() ?><input type="hidden" name="act" value="recovery">
    <h2>Recovery codes</h2>
    <p>You have <b><?= $left ?></b> unused recovery code<?= $left === 1 ? '' : 's' ?>. Making new ones cancels the old ones.</p>
    <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
    <button class="btn" type="submit">Make new recovery codes</button>
    <p class="hint">You stay signed in for up to 12 hours, or 2 hours without activity. After 5 wrong tries, sign-in pauses for 15 minutes.</p>
  </form>
</div>
<section class="card stack" id="phone"><h2>Use the ERP on your phone</h2><div class="erp-qr"><div class="qr" data-qr="https://circulrentertainment.com/erp/" role="img" aria-label="QR code that opens the ERP"></div><div class="stack"><p>Point your phone’s camera at this code, or open <b>circulrentertainment.com/erp</b> on your phone. Sign in with this same password and the 6-digit code from Google Authenticator, then follow the note there to add it to your Home Screen.</p></div></div></section>
<script src="/erp/assets/qrcode.js?v=<?= ERP_ASSET_VER ?>"></script>
<?php
page_end();
