<?php
/**
 * functions.php
 * -----------------------------------------------------------------------
 * Shared helper functions: validation, sanitisation, registration-ID
 * generation, capacity tracking (with file-locking to avoid race
 * conditions), and CSRF helpers.
 * -----------------------------------------------------------------------
 */

if (!defined('FRIENDS_APP')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Escape output for safe HTML rendering.
 */
function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Start a secure session (call once, early).
 */
function friends_start_session() {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        ]);
        session_start();
    }
}

/**
 * Generate & store a CSRF token for the current session.
 */
function csrf_token() {
    friends_start_session();
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Validate a submitted CSRF token.
 */
function csrf_validate($token) {
    friends_start_session();
    if (empty($_SESSION[CSRF_TOKEN_NAME]) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

/**
 * Log technical errors server-side only. Never shown to the user.
 */
function friends_log_error($message) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Validate an Indian mobile number: exactly 10 digits, starting 6-9.
 */
function is_valid_indian_mobile($phone) {
    $phone = trim($phone);
    return (bool) preg_match('/^[6-9][0-9]{9}$/', $phone);
}

/**
 * Validate an email address.
 */
function is_valid_email($email) {
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Sanitise a plain text field (name, team name, etc).
 */
function clean_text($value, $maxLength = 100) {
    $value = trim((string) $value);
    $value = strip_tags($value);
    $value = preg_replace('/\s+/', ' ', $value);

    // mbstring isn't enabled on every shared host, so fall back to a
    // UTF-8-safe regex trim rather than letting the whole request fatal.
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }
    if (preg_match('/^(.{0,' . (int) $maxLength . '})/us', $value, $m)) {
        return $m[1];
    }
    return substr($value, 0, $maxLength);
}

/**
 * Acquire an exclusive file lock, run a callback with the decoded data,
 * write the result back, then release. This is the mechanism that
 * prevents two simultaneous submissions from both grabbing the last slot.
 */
function with_registration_lock(callable $callback) {
    $fp = fopen(LOCK_FILE, 'c');
    if (!$fp) {
        throw new RuntimeException('Could not open lock file.');
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        throw new RuntimeException('Could not acquire lock.');
    }

    try {
        $raw = @file_get_contents(REGISTRATIONS_FILE);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = ['next_id' => 1, 'teams' => [], 'solo_pool_count' => 0, 'entries' => []];
        }

        $result = $callback($data);

        // $callback returns the updated $data array (or false to abort without writing)
        if ($result !== false) {
            $bytesWritten = file_put_contents(REGISTRATIONS_FILE, json_encode($result, JSON_PRETTY_PRINT));
            if ($bytesWritten === false) {
                // This is the most common real-world cause of "everyone gets
                // the same registration ID": the web server can't write to
                // the data/ folder (wrong permissions on hosting), so the
                // counter never advances even though the page shows success.
                // Fail loudly here so the caller shows a proper error instead
                // of a false "confirmed" message.
                throw new RuntimeException(
                    'Could not write to ' . REGISTRATIONS_FILE . '. The data/ folder is likely not writable by the web server (check folder permissions on your hosting, e.g. chmod 755 or 775).'
                );
            }
        }

        return $result;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/**
 * Read the ledger without writing it back (for pages that only display data).
 * Takes a shared lock so it never reads a half-written file.
 */
function read_registrations() {
    $empty = ['next_id' => 1, 'teams' => [], 'solo_pool_count' => 0, 'entries' => []];
    $fp = @fopen(LOCK_FILE, 'c');
    if ($fp) { flock($fp, LOCK_SH); }
    $data = json_decode((string) @file_get_contents(REGISTRATIONS_FILE), true);
    if ($fp) { flock($fp, LOCK_UN); fclose($fp); }
    return is_array($data) ? $data : $empty;
}

/**
 * Registration IDs that never reached the Google Sheet.
 * New entries carry a 'synced' flag. Older entries (from before that flag
 * existed) are judged from the "recorded locally but Sheets sync failed"
 * lines in error.log.
 */
function unsynced_registration_ids($data) {
    $failedInLog = [];
    $log = (string) @file_get_contents(LOG_FILE);
    if (preg_match_all('/Registration (FRIENDS-\d+) recorded locally but Sheets sync failed/', $log, $m)) {
        $failedInLog = array_flip($m[1]);
    }
    $ids = [];
    foreach (($data['entries'] ?? []) as $e) {
        $id = $e['registration_id'] ?? '';
        $synced = array_key_exists('synced', $e) ? (bool) $e['synced'] : !isset($failedInLog[$id]);
        if (!$synced) { $ids[] = $id; }
    }
    return $ids;
}

/** Record whether the given registrations reached the sheet. */
function mark_synced(array $ids, $synced) {
    $ids = array_flip($ids);
    with_registration_lock(function (&$data) use ($ids, $synced) {
        foreach ($data['entries'] as &$e) {
            if (isset($ids[$e['registration_id'] ?? ''])) { $e['synced'] = (bool) $synced; }
        }
        unset($e);
        return $data;
    });
}

/** Sheet rows for one ledger entry, in the same shape submit.php sends. */
function rows_for_entry($e) {
    $date = !empty($e['created_at']) ? date('d-m-Y', strtotime($e['created_at'])) : date('d-m-Y');
    if ($e['type'] === 'SOLO') {
        $rows = build_solo_rows($e['registration_id'], $e['participants'][0]);
    } elseif ($e['type'] === 'DUO') {
        $rows = build_duo_rows($e['registration_id'], $e['participants']);
    } else {
        $rows = build_team_rows($e['registration_id'], $e['team_name'], $e['participants']);
    }
    foreach ($rows as &$r) { $r['registration_date'] = $date; $r['team_status'] = $e['status'] ?? 'Pending'; }
    unset($r);
    return $rows;
}

/**
 * Admin login limiter, stored on disk per IP address so it can't be
 * dodged by clearing cookies.
 */
function admin_attempts_load() {
    $a = json_decode((string) @file_get_contents(ADMIN_ATTEMPTS_FILE), true);
    return is_array($a) ? $a : [];
}
function admin_locked_minutes($ip) {
    $a = admin_attempts_load();
    $until = $a[$ip]['until'] ?? 0;
    return $until > time() ? (int) ceil(($until - time()) / 60) : 0;
}
function admin_record_attempt($ip, $success) {
    $a = admin_attempts_load();
    foreach ($a as $k => $v) {           // forget stale entries
        if (($v['until'] ?? 0) < time() && ($v['last'] ?? 0) < time() - 86400) { unset($a[$k]); }
    }
    if ($success) {
        unset($a[$ip]);
    } else {
        $n = (($a[$ip]['until'] ?? 0) > 0 && $a[$ip]['until'] < time()) ? 0 : ($a[$ip]['count'] ?? 0);
        $n++;
        $a[$ip] = ['count' => $n, 'last' => time(), 'until' => $n >= ADMIN_MAX_ATTEMPTS ? time() + ADMIN_LOCKOUT_MINUTES * 60 : 0];
        if ($n >= ADMIN_MAX_ATTEMPTS) { friends_log_error("Admin login locked for $ip after $n wrong passwords"); }
    }
    @file_put_contents(ADMIN_ATTEMPTS_FILE, json_encode($a), LOCK_EX);
}

/**
 * Compute current capacity stats from the ledger.
 * "Slots" are counted as teams: MAX_TEAMS total.
 *
 * Solo and duo registrants aren't a team on their own — they go into a shared
 * pool and get merged into teams on the night. `solo_pool_count` is therefore
 * the count of *pooled individuals* (a solo adds 1, a duo adds 2). Every
 * started batch of MAX_TEAM_SIZE pooled people reserves one team slot, so the
 * venue can never be oversold.
 */
function get_capacity_stats($data) {
    $teamsUsed = count($data['teams']);
    $pooledPeople = $data['solo_pool_count'];
    $soloTeamsReserved = (int) ceil($pooledPeople / MAX_TEAM_SIZE);
    $totalTeamsReserved = $teamsUsed + $soloTeamsReserved;

    return [
        'teams_registered' => $teamsUsed,
        'solo_participants' => $pooledPeople,
        'solo_teams_reserved' => $soloTeamsReserved,
        'total_teams_reserved' => $totalTeamsReserved,
        'slots_remaining' => max(0, MAX_TEAMS - $totalTeamsReserved),
        'is_full' => $totalTeamsReserved >= MAX_TEAMS,
    ];
}

/**
 * Generate the next sequential registration ID, e.g. FRIENDS-001.
 * MUST be called from within with_registration_lock() to avoid duplicates.
 *
 * Self-healing: rather than blindly trusting the stored "next_id" counter,
 * this also checks the highest number already used across existing entries
 * and picks whichever is higher. This means even if the counter ever drifted
 * out of sync (e.g. a past write failure), IDs still can't collide.
 */
function next_registration_id(&$data) {
    $highestUsed = 0;
    foreach (($data['entries'] ?? []) as $entry) {
        if (preg_match('/^FRIENDS-(\d+)$/', $entry['registration_id'] ?? '', $m)) {
            $highestUsed = max($highestUsed, (int) $m[1]);
        }
    }

    $n = max((int) ($data['next_id'] ?? 1), $highestUsed + 1);
    $data['next_id'] = $n + 1;
    return sprintf('FRIENDS-%03d', $n);
}

/**
 * Forward a batch of participant rows to the Google Apps Script Web App,
 * which writes them into the Google Sheet. Runs server-side only; the
 * shared secret and script URL never reach the browser.
 *
 * $rows: array of associative arrays matching the Google Sheet columns.
 * Returns true on success, false on failure (caller decides how to react).
 */
function push_to_google_sheets(array $rows) {
    if (GOOGLE_APPS_SCRIPT_URL === '' || SHARED_SECRET === '') {
        // Not configured yet — treat as a soft failure so local testing
        // still works, but log it so the organiser notices in production.
        friends_log_error('GOOGLE_APPS_SCRIPT_URL is not configured; skipping sheet push.');
        return false;
    }

    $payload = json_encode([
        'secret' => SHARED_SECRET,
        'rows' => $rows,
    ]);

    $ch = curl_init(GOOGLE_APPS_SCRIPT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        // Apps Script often takes 10+ seconds to answer (it redirects, then
        // runs the script), so a 10-second limit cut 7 of the first 17 syncs short.
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_FOLLOWLOCATION => true,
    ]);

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno || $httpCode < 200 || $httpCode >= 300) {
        friends_log_error("Google Sheets push failed. curl_errno=$errno http_code=$httpCode response=$response");
        return false;
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded) || empty($decoded['ok'])) {
        friends_log_error("Google Sheets push returned unexpected payload: $response");
        return false;
    }

    return true;
}

/**
 * Basic honeypot check — the field should always be empty for real users.
 */
function honeypot_tripped($value) {
    return !empty(trim((string) $value));
}

/**
 * Basic rate limiting per session to slow down accidental double
 * submissions and simple bot floods.
 */
function rate_limit_ok() {
    friends_start_session();
    $now = time();
    if (!empty($_SESSION['last_submit_time']) && ($now - $_SESSION['last_submit_time']) < RATE_LIMIT_SECONDS) {
        return false;
    }
    $_SESSION['last_submit_time'] = $now;
    return true;
}

/** List of selectable FRIENDS characters used in dropdowns. */
function character_options() {
    return ['Ross', 'Rachel', 'Monica', 'Chandler', 'Joey', 'Phoebe', 'Other'];
}
