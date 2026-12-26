<?php
/**
 * The quote sheet phone app at /quotes/. It is the ERP's own quote sheet pages in a phone layout, opened with a 4-digit PIN
 * the owner sets in the ERP. It has its own session, which opens these pages and nothing else in the ERP.
 */
declare(strict_types=1);

const APP_PAGES = ['login', 'logout', 'outreach_sheets', 'outreach_sheet'];
const APP_LINK = 'https://circulrentertainment.com/quotes/';
const APP_TRIES_NEW = 20;   // wrong PINs a day from all phones that have never opened the app
const APP_TRIES_KNOWN = 10; // wrong PINs an hour from one phone that has

/** True when the page was opened through /quotes/. */
function erp_app(): bool { return defined('ERP_APP'); }

/** The mark a signed-in phone carries. It changes with the PIN, so a new PIN signs every phone out. */
function app_mark(string $of): string
{
    $pin = setting('app_pin');
    return $pin === '' ? '' : hash_hmac('sha256', $of, $pin);
}

/** '' when saved, or why not. */
function app_pin_save(string $pin): string
{
    if (!preg_match('/^\d{4}$/D', $pin)) return 'The PIN must be exactly 4 digits.';
    if (preg_match('/^(\d)\1{3}$/D', $pin) || strpos('01234567890', $pin) !== false || strpos('09876543210', $pin) !== false) return 'That PIN is too easy to guess. Avoid repeated or running digits, such as 1111 or 1234.';
    set_setting('app_pin', password_hash($pin, PASSWORD_DEFAULT));
    q('DELETE FROM outreach_app_tries');
    return '';
}

function app_cookie(): string { return (erp_is_https() ? '__Host-' : '') . 'circulr_phone'; }

/** This phone's own id, when it has opened the app with the present PIN before. */
function app_phone(): string
{
    $c = is_string($_COOKIE[app_cookie()] ?? null) ? $_COOKIE[app_cookie()] : '';
    if (!preg_match('/^([0-9a-f]{32})([0-9a-f]{64})$/D', $c, $m)) return '';
    $want = app_mark('phone' . $m[1]);
    return $want !== '' && hash_equals($want, $m[2]) ? $m[1] : '';
}

/** Checks a PIN and signs the phone in. Returns '' or what to say. Each try is written down before the PIN is looked at, so many at once can't slip through. */
function app_sign_in(string $pin): string
{
    $hash = setting('app_pin');
    if ($hash === '') return 'The app isn’t switched on yet. In the ERP, open Manage Artists, then Quote Sheets, and set a PIN.';
    $phone = app_phone();
    q('DELETE FROM outreach_app_tries WHERE at < NOW() - INTERVAL 2 DAY');
    q('INSERT INTO outreach_app_tries (who, at) VALUES (?, NOW())', [$phone]);
    $id = (int)db()->lastInsertId();
    $n = (int)q('SELECT COUNT(*) FROM outreach_app_tries WHERE who = ? AND id <= ? AND at > NOW() - INTERVAL ' . ($phone === '' ? '1 DAY' : '1 HOUR'), [$phone, $id])->fetchColumn();
    if ($n > ($phone === '' ? APP_TRIES_NEW : APP_TRIES_KNOWN)) {
        q('DELETE FROM outreach_app_tries WHERE id = ?', [$id]);
        return 'Too many wrong PINs. ' . ($phone === '' ? 'Set a new PIN in the ERP to open it now, or try again tomorrow.' : 'Wait an hour, or set a new PIN in the ERP.');
    }
    if (!password_verify($pin, $hash)) { usleep(400000); return 'That PIN is not right.'; }
    q('DELETE FROM outreach_app_tries WHERE id = ?' . ($phone !== '' ? ' OR who = ?' : ''), $phone !== '' ? [$id, $phone] : [$id]);
    session_regenerate_id(true);
    $_SESSION = ['app' => app_mark('session'), 'started' => time(), 'last' => time(), 'csrf' => bin2hex(random_bytes(32))];
    if ($phone === '') $phone = bin2hex(random_bytes(16));
    setcookie(app_cookie(), $phone . app_mark('phone' . $phone), ['expires' => time() + 31536000, 'path' => '/', 'secure' => erp_is_https(), 'httponly' => true, 'samesite' => 'Strict']);
    erp_log('app_signed_in');
    return '';
}

function app_signed_in(): bool
{
    $want = app_mark('session'); $now = time();
    if ($want === '' || !is_string($_SESSION['app'] ?? null) || !hash_equals($want, $_SESSION['app'])
        || $now - (int)($_SESSION['last'] ?? 0) > ERP_IDLE_SECONDS || $now - (int)($_SESSION['started'] ?? 0) > ERP_MAX_SESSION) {
        if (isset($_SESSION['app'])) erp_sign_out();
        return false;
    }
    $_SESSION['last'] = $now;
    return true;
}

// ---------- the layout ----------

/** What makes a phone treat the page as an app. */
function app_meta(string $name = 'Circulr ERP', string $manifest = '/erp/app.webmanifest', string $icon = '/erp/assets/icon-180.png'): string
{
    return '<meta name="theme-color" content="#0c0c0c"><link rel="manifest" href="' . $manifest . '"><link rel="icon" href="/img/favicon-32.png"><link rel="apple-touch-icon" href="' . $icon . '">'
        . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="' . $name . '"><meta name="apple-mobile-web-app-status-bar-style" content="black">';
}

/** The bar at the top of the ERP on a phone, and the tabs at the bottom. */
function mob_bar(): string
{
    return '<header class="mob"><button type="button" data-back hidden aria-label="Back"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button><a href="' . h(url('dashboard')) . '"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>ERP</span></a>' . look_switch() . '<button type="button" data-find-open aria-label="Search everything"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.5 15.5L20 20"/></svg></button></header>';
}

function mob_tabs(string $active): string
{
    $at = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard';
    // label, icon, the pages it opens (the first one this person may see), and the pages it is lit up for
    $tabs = [
        ['Home', 'M4 11l8-7 8 7v9h-5v-6H9v6H4z', ['dashboard'], $active === 'dashboard'],
        ['Artists', 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.5c2.2.8 3.5 2.8 3.5 5.5', ['outreach_artists', 'products'], $active === 'products' || in_array($at, APP_ARTIST_PAGES, true)],
        ['Invoices', 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6', ['invoices', 'bills'], in_array($active, ['invoices', 'bills'], true)],
        ['Outreach', 'M3 6h18v13H3zM3 7l9 7 9-7', ['outreach'], $active === 'outreach' && !in_array($at, APP_ARTIST_PAGES, true)],
    ];
    $o = '';
    foreach ($tabs as [$l, $d, $to, $on]) {
        $to = array_values(array_filter($to, function ($r) { return access_ok(access_needs($r, [])); }));
        if ($to) $o .= '<a href="' . h(url($to[0])) . '"' . ($on ? ' class="on"' : '') . '><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>' . $l . '</a>';
    }
    return '<nav class="tabs" aria-label="Main pages">' . $o . '<button type="button" data-menu aria-controls="menu" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>Menu</button></nav>';
}

const APP_ARTIST_PAGES = ['outreach_artists', 'outreach_artist', 'outreach_profile', 'outreach_sheets', 'outreach_sheet', 'outreach_counts'];

/** On a phone, the pages that belong together, as a row at the top: sales and purchases, everything about artists, everything in Outreach. */
function mob_row(): string
{
    $at = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard';
    $sets = [
        ['invoices' => 'Sales', 'bills' => 'Purchases'],
        ['outreach_artists' => 'Manage Artists', 'products' => 'Fees & services', 'outreach_sheets' => 'Quote Sheets', 'outreach_counts' => 'Follower counts'],
        ['outreach' => 'Overview', 'outreach_start' => 'Start Outreach', 'outreach_planned' => 'Scheduled Emails', 'outreach_replies' => 'Replies', 'outreach_brands' => 'Brands', 'outreach_tests' => 'A/B tests', 'outreach_results' => 'Results', 'outreach_mode' => 'Test Mode', 'outreach_settings' => 'Settings'],
    ];
    foreach ($sets as $n => $set) {
        if (!isset($set[$at])) continue;
        $keep = $n === 0 ? array_filter(array_intersect_key($_GET, ['per' => 1, 'from' => 1, 'to' => 1]), 'is_string') : []; // the same dates on both
        $o = '';
        foreach ($set as $r => $l) if (access_ok(access_needs($r, []))) $o .= '<a href="' . h(url($r, $keep)) . '"' . ($r === $at ? ' class="on" aria-current="page"' : '') . '>' . h($l) . '</a>';
        return substr_count($o, '<a ') > 1 ? '<nav class="seg' . ($n === 0 ? ' seg-2' : '') . '" aria-label="Related pages">' . $o . '</nav>' : '';
    }
    return '';
}

function app_start(string $title, bool $in = true): void
{
    $v = '?v=' . ERP_ASSET_VER;
    echo '<!doctype html><html lang="en"' . look_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr Quotes</title>'
        . app_meta('Circulr Quotes', '/quotes/app.webmanifest', '/quotes/icon-180.png')
        . '<link rel="stylesheet" href="/erp/assets/erp.css' . $v . '"><link rel="stylesheet" href="/quotes/app.css' . $v . '">' . theme_erp_head() . '</head><body class="app' . ($in ? '' : ' app-out') . '">'
        . '<header class="app-top"><a href="/quotes/"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>QUOTES</span></a>' . look_switch()
        . ($in ? '<form method="post" action="' . h(url('logout')) . '">' . csrf_field() . '<button type="submit">Lock</button></form>' : '') . '</header><main class="main">'
        . (session_status() === PHP_SESSION_ACTIVE ? take_flash() : '');
}

function app_end(array $scripts = []): void
{
    echo '</main>' . implode('', array_map(function ($s) { return '<script src="' . $s . '?v=' . ERP_ASSET_VER . '"></script>'; }, array_merge(['/erp/assets/erp.js', '/erp/assets/app.js'], array_map(function ($s) { return '/erp/assets/' . $s; }, $scripts)))) . '</body></html>';
}

function app_login(): void
{
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $err = app_sign_in(is_string($_POST['pin'] ?? null) ? $_POST['pin'] : '');
        if ($err === '') redirect('outreach_sheets');
    }
    app_start('Sign in', false);
    echo ($err !== '' ? '<div class="flash err" role="alert">' . h($err) . '</div>' : '') . '<form method="post" action="' . h(url('login')) . '" class="card stack app-pin" data-app-pin>' . csrf_field()
        . '<h1>Quote sheets</h1><label>Enter your 4-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="current-password" required autofocus></label>'
        . '<button class="btn pri" type="submit">Open</button><p class="hint">Forgot it? Set a new PIN in the ERP: Manage Artists, then Quote Sheets.</p></form>' . app_hint();
    app_end();
}

/** How to put the app on the Home Screen. app.js shows only the part this phone needs, and nothing once it's installed. */
function app_hint(): string
{
    return '<section class="card stack app-add" data-app-add hidden><h2>Add it to your Home Screen</h2>'
        . '<p data-for="ios" hidden>In Safari, tap the Share button, then “Add to Home Screen”, then “Add”.</p>'
        . '<p data-for="android" hidden>In Chrome, tap the ⋮ menu, then “Add to Home screen” or “Install app”.</p>'
        . '<div data-for="button" hidden><button class="btn" type="button">Install the app</button></div></section>';
}

/** The ERP's side: the link, the PIN and wrong tries. */
function app_card(): string
{
    $on = setting('app_pin') !== '';
    $bad = (int)q("SELECT COUNT(*) FROM outreach_app_tries WHERE who = '' AND at > NOW() - INTERVAL 1 DAY")->fetchColumn();
    $form = '<form method="post" autocomplete="off">' . csrf_field() . '<input type="hidden" name="act" value="pin"><label>' . ($on ? 'New PIN' : 'Choose a PIN') . '<input name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required placeholder="4 digits" autocomplete="off"></label><button class="btn pri" type="submit">' . ($on ? 'Save new PIN' : 'Set PIN and switch on') . '</button></form>';
    return '<section class="qx-p" id="phone"><span class="qx-s' . ($on ? ' on' : '') . '">Phone app ' . ($on ? 'on' : 'off') . '</span><h2>Quote sheets on your phone</h2>'
        . ($on ? '<div class="qr" data-qr="' . h(APP_LINK) . '" role="img" aria-label="QR code that opens the phone app"></div><p>Scan with your camera, then enter your 4-digit PIN.</p><a href="/quotes/" target="_blank" rel="noopener">' . h(trim(preg_replace('#^https://#', '', APP_LINK), '/')) . '</a>'
            : '<p>An app for your iPhone or Android phone that opens with a 4-digit PIN. It shows quote sheets only, nothing else from the ERP.</p>')
        . ($bad >= 5 ? '<p class="flash warn">' . $bad . ' wrong PINs were entered today on phones that haven’t opened the app before. If that wasn’t you, change the PIN.' . ($bad >= APP_TRIES_NEW ? ' New phones are blocked until you do, or until tomorrow.' : '') . '</p>' : '')
        . ($on ? '<details class="qx-pin"><summary class="btn">Change PIN</summary>' . $form . '<p>This signs out every phone. If you forget your PIN, just set a new one.</p></details><form method="post" data-confirm="Switch off the phone app? Every phone is signed out. Your quote sheets stay as they are.">' . csrf_field() . '<input type="hidden" name="act" value="pin_off"><button class="btn qx-off" type="submit">Switch off</button></form>' : $form) . '</section>';
}
