<?php
// The owner signs in with a password and phone code. People the owner added use a username and password.
if (erp_signed_in()) redirect('dashboard');
if (erp_app()) { app_login(); return; }
$team = isset($_GET['team']) ? $_GET['team'] === '1' : ($_COOKIE['erp_team'] ?? '') === '1';
$err = '';
$name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (erp_throttled()) {
        $err = 'Too many attempts. Wait 15 minutes and try again.';
    } elseif ($team) {
        $name = mb_strtolower(post('username', 60));
        $u = q('SELECT * FROM erp_users WHERE username = ?', [$name])->fetch();
        if ($u) $ok = password_verify($pw, $u['pass_hash']);
        else { password_hash('x', PASSWORD_DEFAULT); $ok = false; } // as slow as a real check, so it doesn't show which names exist
        if ($ok && $u['active']) {
            erp_attempt(true);
            if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) q('UPDATE erp_users SET pass_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            q('UPDATE erp_users SET last_login = NOW() WHERE id = ?', [$u['id']]);
            erp_sign_in_staff($u);
            erp_log('signed_in');
            setcookie('erp_team', '1', ['expires' => time() + 31536000, 'path' => '/erp/', 'secure' => strncmp(session_name(), '__Host', 6) === 0, 'httponly' => true, 'samesite' => 'Strict']);
            redirect('dashboard');
        }
        erp_attempt(false);
        usleep(400000);
        $err = $ok ? 'Your access is switched off. Ask the owner.' : 'That username or password is not right.';
    } else {
        $o = erp_owner();
        $pwOk = password_verify($pw, $o['pass_hash']);
        $codeOk = $pwOk && erp_second_factor_ok((string)(is_scalar($_POST['otp'] ?? '') ? $_POST['otp'] ?? '' : ''));
        if ($pwOk && $codeOk) {
            erp_attempt(true);
            if (password_needs_rehash($o['pass_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE erp_owner SET pass_hash = ? WHERE id = 1', [password_hash($pw, PASSWORD_DEFAULT)]);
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
<form method="post" action="<?= h(url('login', ['team' => $team ? '1' : '0'])) ?>" class="card narrow stack">
  <?= csrf_field() ?>
  <h1>Sign in</h1>
  <?php if ($team): ?>
  <p class="muted">Use the username and password the owner gave you.</p>
  <label>Username<input name="username" value="<?= h($name) ?>" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="60" autofocus></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <p class="hint">Forgot your password? Ask the owner to set a new one.</p>
  <?php else: ?>
  <p class="muted">Circulr Entertainment billing. Owner sign-in.</p>
  <label>Password<input type="password" name="password" required autocomplete="current-password" autofocus></label>
  <label>6-digit code from your phone<input name="otp" inputmode="numeric" autocomplete="one-time-code" required class="otp" data-otp></label>
  <p class="hint">Lost your phone? Enter one of your recovery codes instead.</p>
  <?php endif; ?>
  <button class="btn pri" type="submit">Open the ERP</button>
  <p class="hint"><?= $team ? '<a href="' . h(url('login', ['team' => '0'])) . '">Owner sign-in</a>' : '<a href="' . h(url('login', ['team' => '1'])) . '">Sign in with a username instead</a>' ?></p>
</form>
<?= app_hint() ?>
<?php
bare_end();
