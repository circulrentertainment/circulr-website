<?php
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = @file_get_contents(setup_file()); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (throttled()) $err = 'Too many attempts. Wait 15 minutes and try again.';
    elseif (!is_string($code) || strlen(trim($code)) < 16 || !hash_equals(trim($code), post('code', 80))) { attempt(false); $err = 'That set-up code isn’t right. Copy it again from the file.'; }
    elseif (post('name') === '') $err = 'Add your name.';
    elseif (mb_strlen($pw) < 12) $err = 'Use at least 12 characters for the password.';
    elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two passwords are different.';
    else {
        setting('salt', '', new_token());
        $id = put('users', ['name' => post('name', 80), 'job' => 'Owner', 'role' => 'owner', 'username' => 'owner', 'pass' => password_hash($pw, PASSWORD_DEFAULT), 'active' => 1, 'pv' => new_token()]);
        @file_put_contents(setup_file(), 'used on ' . date('Y-m-d H:i')); if (setting('company') === '') setting('company', '', 'Circulr Entertainment');
        if (post('demo', 1) === '1') seed_demo();
        sign_in(one('users', $id)); go('home');
    }
}
bare('Set up'); echo '<section class="card stack"><h1>Set up your Sponsorship ERP</h1>' . ($err ? '<div class="flash err" role="alert">' . h($err) . '</div>' : '') . '<form method="post" class="fields one">' . csrf() . '<label>Set-up code<input name="code" required autocomplete="off" value="' . h(post('code', 80)) . '"><small>In cPanel File Manager: circulr-private / sponsorships-setup-code.txt</small></label><label>Your name<input name="name" required autocomplete="name" value="' . h(post('name', 80)) . '"></label><label>New password (12 characters or more)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label><label>The same password again<input type="password" name="password2" required autocomplete="new-password"></label><label class="check"><input type="checkbox" name="demo" value="1" checked><span>Fill it with dummy brands, people and events so I can look around</span></label><button class="btn pri big">Finish set-up</button></form></section></main>' . scripts();
