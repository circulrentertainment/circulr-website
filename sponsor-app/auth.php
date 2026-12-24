<?php
declare(strict_types=1);

function is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }

function force_https(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (is_https() || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D', $host)) return false;
    $host = preg_replace('/:\d+$/D', '', $host);
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $host)) { http_response_code(400); return true; }
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || strpos($uri, '/erp-sponsorships') !== 0) $uri = '/erp-sponsorships/';
    header('Location: https://' . $host . $uri, true, 303);
    return true;
}

/** Sponsors' links use a cookie of their own, so opening one never signs you out. */
function session_open(string $who): void
{
    $dir = SPO_PRIVATE . '/sponsorship-sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_probability', '1'); ini_set('session.gc_divisor', '50'); ini_set('session.gc_maxlifetime', (string)MAX_SESSION);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = is_https();
    session_name(($https ? '__Host-' : '') . 'circulr_spo_' . $who);
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => $who === 'guest' ? 'Lax' : 'Strict']);
    session_start();
}

function has_owner(): bool { return (bool)val("SELECT COUNT(*) FROM {users} WHERE role = 'owner' AND gone IS NULL"); }

/** The signed-in person, read afresh so switching someone off works at once. */
function me(bool $fresh = false): ?array
{
    static $m = false;
    if ($m !== false && !$fresh) return $m;
    $m = null;
    if (session_name() === '' || strpos(session_name(), 'spo_erp') === false || empty($_SESSION['uid'])) return null;
    $u = one('users', (int)$_SESSION['uid']);
    $now = time();
    if (!$u || !$u['active'] || $u['pv'] !== ($_SESSION['pv'] ?? '') || $now - (int)($_SESSION['last'] ?? 0) > IDLE || $now - (int)($_SESSION['started'] ?? 0) > MAX_SESSION) { $_SESSION = []; return null; }
    $_SESSION['last'] = $now;
    return $m = $u;
}
function sees_money(): bool { return in_array(me()['role'] ?? '', ['owner', 'full'], true); }
function is_owner(): bool { return (me()['role'] ?? '') === 'owner'; }
function allowed(string $p): bool
{
    if (is_owner()) return true;
    if (in_array($p, ['team', 'settings', 'export'], true)) return false;
    if ($p === 'edit' && !sees_money()) return in_array(get('t'), ['tasks', 'guests'], true);
    return sees_money() || in_array($p, GUEST_PAGES, true);
}

function sign_in(array $u): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 'pv' => $u['pv'], 'started' => time(), 'last' => time(), 'csrf' => bin2hex(random_bytes(32))];
    put('users', ['seen' => date('Y-m-d H:i:s')], (int)$u['id']);
}

function ip_hash(): string { return hash('sha256', 'spo|' . setting('salt', '') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')); }
function throttled(): bool
{
    $since = date('Y-m-d H:i:s', time() - 900);
    return (int)val('SELECT COUNT(*) FROM {attempts} WHERE ok = 0 AND ip = ? AND at > ?', [ip_hash(), $since]) >= 5 || (int)val('SELECT COUNT(*) FROM {attempts} WHERE ok = 0 AND at > ?', [$since]) >= 30;
}
function attempt(bool $ok): void { q('INSERT INTO {attempts} (ip, at, ok) VALUES (?, ?, ?)', [ip_hash(), date('Y-m-d H:i:s'), $ok ? 1 : 0]); }

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return '<input type="hidden" name="_csrf" value="' . h($_SESSION['csrf']) . '">';
}
function csrf_check(): void
{
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $port = parse_url($o, PHP_URL_PORT);
    $ok = $o === '' || strcasecmp(parse_url($o, PHP_URL_HOST) . ($port ? ':' . $port : ''), $_SERVER['HTTP_HOST'] ?? '') === 0;
    if (!$ok || empty($_SESSION['csrf']) || !is_string($_POST['_csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['_csrf'])) {
        http_response_code(400);
        plain('This page was open too long', 'Go back, reload the page and try again. If you were uploading a file, it may be larger than 8 MB.');
        exit;
    }
}

function setup_file(): string { return SPO_PRIVATE . '/sponsorships-setup-code.txt'; }
