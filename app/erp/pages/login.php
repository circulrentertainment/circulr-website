<?php
if (erp_signed_in()) redirect('dashboard');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (erp_throttled()) {
        $err = 'Too many attempts. Wait 15 minutes and try again.';
    } else {
        $o = erp_owner();
        $pwOk = password_verify((string)($_POST['password'] ?? ''), $o['pass_hash']);
        $codeOk = $pwOk && erp_second_factor_ok((string)($_POST['otp'] ?? ''));
        if ($pwOk && $codeOk) {
            erp_attempt(true);
            if (password_needs_rehash($o['pass_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE erp_owner SET pass_hash = ? WHERE id = 1', [password_hash((string)$_POST['password'], PASSWORD_DEFAULT)]);
            }
            erp_sign_in();
            erp_log('signed_in');
            redirect('dashboard');
        }
        erp_attempt(false);
        usleep(400000);
        $err = 'That password or code is not right.';
    }
}
bare_start('Sign in');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="card narrow stack">
  <?= csrf_field() ?>
  <h1>Sign in</h1>
  <p class="muted">Circulr Entertainment billing. Owner access only.</p>
  <label>Password<input type="password" name="password" required autocomplete="current-password" autofocus></label>
  <label>6-digit code from your phone<input name="otp" inputmode="numeric" autocomplete="one-time-code" required class="otp"></label>
  <p class="hint">Lost your phone? Enter one of your recovery codes instead.</p>
  <button class="btn pri" type="submit">Open the ERP</button>
</form>
<?php
bare_end();
