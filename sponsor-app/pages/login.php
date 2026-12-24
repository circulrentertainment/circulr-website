<?php
if (me()) go('home'); $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = mb_strtolower(post('username', 40)); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : ''; $code = post('totp', 12);
    if (throttled()) $err = 'Too many attempts. Wait 15 minutes and try again.';
    else {
        $u = $n === '' ? null : (q("SELECT * FROM {users} WHERE username = ? AND active = 1 AND gone IS NULL AND pass <> ''", [$n])->fetch() ?: null);
        $ok = password_verify($pw, $u['pass'] ?? '$2y$10$hU7MJ.3eW6sbMZHESNtwX.3P8v.uo8ZWm1YTtPI2bViW3uv/mKysO') && $u;
        if ($ok && $u['totp'] !== '') {
            $ok = false;
            if ($s = totp_match($u['totp'], $code, (int)$u['totp_last'])) { $ok = q('UPDATE {users} SET totp_last = ? WHERE id = ? AND totp_last < ?', [$s, $u['id'], $s])->rowCount() === 1; }
            else { $L = json_decode((string)$u['codes'], true) ?: []; $k = array_search(hash('sha256', strtoupper($code)), $L, true); if ($k !== false) { unset($L[$k]); $ok = q('UPDATE {users} SET codes = ? WHERE id = ? AND codes = ?', [json_encode(array_values($L)), $u['id'], $u['codes']])->rowCount() === 1; } }
        }
        attempt((bool)$ok); if ($ok) { sign_in($u); go('home'); } $err = 'That didn’t match. Check the username, password and phone code.';
    }
}
bare('Sign in'); echo '<section class="card stack"><h1>Sign in</h1>' . ($err ? '<div class="flash err" role="alert">' . h($err) . '</div>' : '') . '<form method="post" class="fields one">' . csrf() . '<label>Username<input name="username" required autocomplete="username" autocapitalize="none" value="' . h(post('username', 40)) . '"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><label>6-digit phone code<input name="totp" inputmode="text" autocomplete="one-time-code" maxlength="10"><small>The owner needs this. Team members without a phone code leave it empty.</small></label><button class="btn pri big">Sign in</button></form></section></main>' . scripts();
