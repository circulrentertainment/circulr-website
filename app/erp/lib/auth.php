<?php
declare(strict_types=1);

const ERP_IDLE_SECONDS = 7200;      // signed out after 2 hours without activity
const ERP_MAX_SESSION = 43200;      // and after 12 hours at most

function erp_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/**
 * Sends anyone on plain http:// to the same page on https://, before a session starts or a form is read.
 * Returns true when it did. A form sent over http is never acted on: the person fills it in again, encrypted.
 * Only a test copy on this computer (localhost) may run without https.
 */
function erp_force_https(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (erp_is_https() || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D', $host)) return false;
    $host = preg_replace('/:\d+$/D', '', $host);
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $host)) { http_response_code(400); return true; }
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || strpos($uri, erp_app() ? '/quotes' : '/erp') !== 0) $uri = erp_app() ? '/quotes/' : '/erp/';
    header('Location: https://' . $host . $uri, true, 303);
    return true;
}

function erp_session_start(): void
{
    $dir = CIRCULR_PRIVATE . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '50');
        ini_set('session.gc_maxlifetime', (string)ERP_MAX_SESSION);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = erp_is_https();
    session_name(($https ? '__Host-' : '') . (erp_app() ? 'circulr_quotes' : 'circulr_erp'));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function erp_owner(bool $fresh = false): ?array
{
    static $o = false;
    if ($o === false || $fresh) {
        $r = db()->query('SELECT * FROM erp_owner WHERE id = 1')->fetch();
        $o = $r ?: null;
    }
    return $o;
}

function erp_signed_in(): bool
{
    if (erp_app()) return app_signed_in();
    $o = erp_owner();
    if (!$o || empty($_SESSION['uid']) || isset($_SESSION['app'])) return false;
    if (!empty($_SESSION['staff'])) {
        $o = erp_user(); // read afresh each time, so switching someone off works at once
        if (!$o || !$o['active']) { erp_sign_out(); return false; }
    } elseif ($_SESSION['uid'] !== 1) {
        return false;
    }
    $now = time();
    if ($now - (int)($_SESSION['last'] ?? 0) > ERP_IDLE_SECONDS || $now - (int)($_SESSION['started'] ?? 0) > ERP_MAX_SESSION
        || ($_SESSION['pv'] ?? '') !== $o['pass_changed_at']) {
        erp_sign_out();
        return false;
    }
    $_SESSION['last'] = $now;
    return true;
}

function erp_sign_in(): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => 1, 'started' => time(), 'last' => time(), 'pv' => erp_owner()['pass_changed_at'], 'csrf' => bin2hex(random_bytes(32))];
}

/** Signs in someone the owner added. */
function erp_sign_in_staff(array $u): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => 'staff', 'staff' => (int)$u['id'], 'started' => time(), 'last' => time(), 'pv' => $u['pass_changed_at'], 'csrf' => bin2hex(random_bytes(32))];
}

function erp_sign_out(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
}

/** True while this visitor (or everyone, after many failures) must wait before trying again. */
function erp_throttled(): bool
{
    $q = db()->prepare('SELECT COUNT(*) FROM erp_login_attempts WHERE ok = 0 AND ip_hash = ? AND at > (NOW() - INTERVAL 15 MINUTE)');
    $q->execute([client_ip_hash()]);
    if ((int)$q->fetchColumn() >= 5) return true;
    $all = (int)db()->query('SELECT COUNT(*) FROM erp_login_attempts WHERE ok = 0 AND at > (NOW() - INTERVAL 15 MINUTE)')->fetchColumn();
    return $all >= 30;
}

function erp_attempt(bool $ok): void
{
    db()->prepare('INSERT INTO erp_login_attempts (ip_hash, at, ok) VALUES (?, NOW(), ?)')->execute([client_ip_hash(), $ok ? 1 : 0]);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = (string)($_POST['_csrf'] ?? '');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $oh = (string)parse_url($origin, PHP_URL_HOST);
    $op = parse_url($origin, PHP_URL_PORT);
    $originOk = $origin === '' || strcasecmp($oh . ($op ? ':' . $op : ''), $host) === 0 || strcasecmp($oh, preg_replace('/:\d+$/', '', $host)) === 0 && !$op;
    if (!$originOk || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        if (erp_app() && ($_GET['p'] ?? '') === 'login') { flash('Please enter your PIN again.', 'info'); redirect('login'); } // the app was left open for a long time
        http_response_code(400);
        erp_plain('This form has expired', 'Go back, reload the page and try again.');
        exit;
    }
}

/** Ten one-off codes for when the phone isn't available. Returns [plain codes, stored hashes]. */
function make_recovery_codes(): array
{
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < 10; $i++) {
        $c = strtoupper(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)));
        $plain[] = $c;
        $hashes[] = password_hash($c, PASSWORD_DEFAULT);
    }
    return [$plain, $hashes];
}

/** Checks a 6-digit phone code or a recovery code, and marks it used. */
function erp_second_factor_ok(string $code): bool
{
    $o = erp_owner();
    $step = totp_verify($o['totp_secret'], $code, (int)$o['totp_last']);
    if ($step) {
        db()->prepare('UPDATE erp_owner SET totp_last = ? WHERE id = 1')->execute([$step]);
        return true;
    }
    $code = strtoupper(trim($code));
    if (!preg_match('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/', $code)) return false;
    $hashes = json_decode($o['recovery'], true) ?: [];
    foreach ($hashes as $i => $hsh) {
        if (password_verify($code, $hsh)) {
            unset($hashes[$i]);
            db()->prepare('UPDATE erp_owner SET recovery = ? WHERE id = 1')->execute([json_encode(array_values($hashes))]);
            erp_log('recovery_code_used', count($hashes) . ' left');
            return true;
        }
    }
    return false;
}

function setup_code_file(): string
{
    return CIRCULR_PRIVATE . '/erp-setup-code.txt';
}
