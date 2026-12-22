<?php
// First-time setup: only works while no owner exists, and only with the code from circulr-private/erp-setup-code.txt.
if (erp_owner()) redirect('login');

$step = $_SESSION['setup_step'] ?? 1;
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (erp_throttled()) {
        $err = 'Too many attempts. Wait 15 minutes and try again.';
    } elseif (($_POST['step'] ?? '') === '1') {
        $file = setup_code_file();
        $expected = is_file($file) ? trim((string)file_get_contents($file)) : '';
        $code = trim((string)($_POST['setup_code'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        if ($expected === '' || strlen($expected) < 16) {
            $err = 'The set-up code file is missing. Deploy the site again, then reload this page.';
        } elseif (!hash_equals($expected, $code)) {
            erp_attempt(false);
            $err = 'That set-up code is not right. Copy it again from circulr-private/erp-setup-code.txt.';
        } elseif (mb_strlen($pw) < 12) {
            $err = 'Use a password of at least 12 characters.';
        } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
            $err = 'The two passwords don’t match.';
        } else {
            session_regenerate_id(true);
            $_SESSION['setup_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            $_SESSION['setup_label'] = post('label', 120) ?: 'Owner';
            $_SESSION['setup_secret'] = totp_new_secret();
            $_SESSION['setup_step'] = 2;
            $step = 2;
        }
    } elseif (($_POST['step'] ?? '') === '2' && !empty($_SESSION['setup_secret'])) {
        $s = $_SESSION['setup_secret'];
        $match = totp_verify($s, (string)($_POST['otp'] ?? ''));
        if (!$match) {
            erp_attempt(false);
            $err = 'That code didn’t match. Check the time on your phone is set automatically, and try the newest code.';
            $step = 2;
        } else {
            [$plain, $hashes] = make_recovery_codes();
            q('INSERT INTO erp_owner (id, label, pass_hash, totp_secret, totp_last, recovery, created_at, pass_changed_at) VALUES (1, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$_SESSION['setup_label'], $_SESSION['setup_hash'], $s, $match, json_encode($hashes)]);
            erp_owner(true);
            erp_attempt(true);
            erp_log('owner_created');
            @file_put_contents(setup_code_file(), "Used on " . date('j M Y H:i') . ". Setup is closed.\n");
            erp_sign_in();
            $_SESSION['show_recovery'] = $plain;
            redirect('security', ['new' => 1]);
        }
    }
}

bare_start('Set up');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if ($step === 1): ?>
<form method="post" class="card narrow stack">
  <?= csrf_field() ?><input type="hidden" name="step" value="1">
  <h1>Set up your ERP</h1>
  <p class="muted">This only happens once. After this, only you can sign in.</p>
  <label>Set-up code<input name="setup_code" required autocomplete="off" spellcheck="false" placeholder="From circulr-private/erp-setup-code.txt"></label>
  <label>Your name (shown in the ERP)<input name="label" value="Vaibhav Jain" autocomplete="name"></label>
  <label>Choose a password<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <label>Type it again<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>
  <p class="hint">At least 12 characters. A short sentence works well.</p>
  <button class="btn pri" type="submit">Next: connect your phone</button>
</form>
<?php else:
    $uri = totp_uri($_SESSION['setup_secret'], $_SESSION['setup_label'] ?? 'Owner'); ?>
<form method="post" class="card narrow stack">
  <?= csrf_field() ?><input type="hidden" name="step" value="2">
  <h1>Connect your phone</h1>
  <ol class="steps">
    <li>Install <b>Google Authenticator</b> (or Microsoft Authenticator) on your phone.</li>
    <li>Tap <b>+</b>, then <b>Scan a QR code</b>, and scan this:</li>
  </ol>
  <div class="qr" data-qr="<?= h($uri) ?>" aria-label="QR code for your authenticator app"></div>
  <details><summary>Can’t scan? Type this key instead</summary><code class="key"><?= h(trim(chunk_split($_SESSION['setup_secret'], 4, ' '))) ?></code></details>
  <label>Enter the 6-digit code the app shows<input name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" required class="otp"></label>
  <button class="btn pri" type="submit">Finish set-up</button>
</form>
<?php endif;
bare_end($step === 2);
