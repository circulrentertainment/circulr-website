<?php
$err = ''; $sec = $_SESSION['new_totp'] = $_SESSION['new_totp'] ?? b32_encode(random_bytes(20));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = @file_get_contents(setup_file()); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (throttled()) $err = 'Too many attempts. Wait 15 minutes and try again.';
    elseif (!is_string($code) || strlen(trim($code)) < 16 || !hash_equals(trim($code), post('code', 80))) { attempt(false); $err = 'That set-up code isn’t right. Copy it again from the file.'; }
    elseif (post('name') === '') $err = 'Add your name.';
    elseif (mb_strlen($pw) < 12) $err = 'Use at least 12 characters for the password.';
    elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two passwords are different.';
    elseif (!($step = totp_match($sec, post('totp', 10)))) $err = 'That phone code isn’t right. Type the newest one from the app.';
    else {
        $codes = []; for ($i = 0; $i < 10; $i++) $codes[] = strtoupper(bin2hex(random_bytes(4)));
        setting('salt', '', new_token());
        $id = put('users', ['name' => post('name', 80), 'job' => 'Owner', 'role' => 'owner', 'username' => 'owner', 'pass' => password_hash($pw, PASSWORD_DEFAULT), 'totp' => $sec, 'totp_last' => $step, 'codes' => json_encode(array_map(function ($c) { return hash('sha256', $c); }, $codes)), 'active' => 1, 'pv' => new_token()]);
        @file_put_contents(setup_file(), 'used on ' . date('Y-m-d H:i')); if (setting('company') === '') setting('company', '', 'Circulr Entertainment');
        if (post('demo', 1) === '1') seed_demo();
        sign_in(one('users', $id)); $_SESSION['show_codes'] = $codes; go('account');
    }
}
bare('Set up'); echo '<section class="card stack"><h1>Set up your Sponsorship ERP</h1>' . ($err ? '<div class="flash err" role="alert">' . h($err) . '</div>' : '') . '<form method="post" class="fields one">' . csrf() . '<label>Set-up code<input name="code" required autocomplete="off" value="' . h(post('code', 80)) . '"><small>In cPanel File Manager: circulr-private / sponsorships-setup-code.txt</small></label><label>Your name<input name="name" required autocomplete="name" value="' . h(post('name', 80)) . '"></label><label>New password (12 characters or more)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label><label>The same password again<input type="password" name="password2" required autocomplete="new-password"></label><div class="qrbox"><div class="qr" data-qr="' . h('otpauth://totp/' . rawurlencode('Circulr Sponsorships:owner') . '?secret=' . $sec . '&issuer=' . rawurlencode('Circulr Sponsorships')) . '"></div><p>Scan this with Google Authenticator, or type this key into the app:<br><code>' . h(trim(chunk_split($sec, 4, ' '))) . '</code></p></div><label>The 6-digit code the app shows<input name="totp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label><label class="check"><input type="checkbox" name="demo" value="1" checked><span>Fill it with dummy brands, people and events so I can look around</span></label><button class="btn pri big">Finish set-up</button></form></section></main>' . scripts(['qrcode']);
