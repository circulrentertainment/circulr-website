<?php
/**
 * submit.php
 * -----------------------------------------------------------------------
 * Handles the registration form POST. Performs full server-side
 * validation independent of the client-side JS, checks & reserves
 * capacity atomically (file-locked), generates a registration ID,
 * persists the registration locally (source of truth), then forwards
 * the rows to Google Sheets for the organiser's view.
 * -----------------------------------------------------------------------
 */

define('FRIENDS_APP', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/google-sheets.php';

friends_start_session();

function fail_redirect($message) {
    friends_start_session();
    $_SESSION['submit_error'] = $message;
    header('Location: index.php#register');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    fail_redirect('Invalid request method.');
}

// ---------------------------------------------------------------------
// 1. CSRF
// ---------------------------------------------------------------------
if (!csrf_validate($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    fail_redirect('Your session expired. Please try submitting again.');
}

// ---------------------------------------------------------------------
// 2. Honeypot & basic rate limiting (anti-spam)
// ---------------------------------------------------------------------
if (honeypot_tripped($_POST['website'] ?? '')) {
    // Silently pretend success to not tip off bots, but do not record anything.
    friends_log_error('Honeypot tripped from IP ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    header('Location: index.php');
    exit;
}

if (!rate_limit_ok()) {
    http_response_code(429);
    fail_redirect("Looks like you already submitted moments ago. If this wasn't you, please wait a bit and try again.");
}

if (!REGISTRATION_OPEN) {
    fail_redirect('Registrations for this event are closed. Join the community to hear about the next one first.');
}

// ---------------------------------------------------------------------
// 3. Collect & validate "Registering As"
// ---------------------------------------------------------------------
$regType = strtoupper(trim($_POST['reg_type'] ?? ''));
if (!in_array($regType, ['SOLO', 'DUO', 'TEAM'], true)) {
    fail_redirect('Looks like you skipped something. Please check the highlighted fields.');
}

/**
 * Extract & validate one participant's fields from POST, given an index.
 * Returns an array on success, or a string error message on failure.
 */
function extract_participant($index, $required = true) {
    $prefix = 'member' . $index . '_';
    $name = clean_text($_POST[$prefix . 'name'] ?? '', 100);
    $phone = trim($_POST[$prefix . 'phone'] ?? '');
    $email = trim($_POST[$prefix . 'email'] ?? '');
    $character = trim($_POST[$prefix . 'character'] ?? '');
    $characterOther = clean_text($_POST[$prefix . 'character_other'] ?? '', 40);

    if ($required || $name !== '' || $phone !== '' || $email !== '') {
        if ($name === '') {
            return "Looks like you skipped something. Please check the highlighted fields.";
        }
        if (!is_valid_indian_mobile($phone)) {
            return "Please enter a valid 10-digit Indian mobile number.";
        }
        if (!is_valid_email($email)) {
            return "That email doesn't look quite right. Please check it once.";
        }
    }

    $finalCharacter = ($character === 'Other' && $characterOther !== '') ? $characterOther : $character;
    if ($finalCharacter === '') {
        $finalCharacter = 'Not specified';
    }

    return [
        'name' => $name,
        'phone' => $phone,
        'email' => strtolower($email),
        'character' => clean_text($finalCharacter, 40),
    ];
}

// ---------------------------------------------------------------------
// 4. Branch: SOLO / DUO / TEAM
// ---------------------------------------------------------------------
$member1 = extract_participant(1, true);
if (is_string($member1)) {
    fail_redirect($member1);
}

$participants = [];
$teamName = null;

if ($regType === 'SOLO') {
    $participants = [$member1];

} elseif ($regType === 'DUO') {
    // A duo is two people who'll be merged into a team on the night, so
    // there's no team name — just a second set of details.
    $partner = extract_participant(2, true);
    if (is_string($partner)) {
        fail_redirect($partner);
    }
    $participants = [$member1, $partner];

    if ($member1['email'] === $partner['email'] || $member1['phone'] === $partner['phone']) {
        fail_redirect('Both people in a duo need their own WhatsApp number and email address.');
    }

} else {
    $teamName = clean_text($_POST['team_name'] ?? '', 60);
    if ($teamName === '') {
        fail_redirect('Looks like you skipped something. Please check the highlighted fields.');
    }

    $participants[] = $member1;
    for ($i = 2; $i <= MAX_TEAM_SIZE; $i++) {
        $hasAny = trim($_POST['member' . $i . '_name'] ?? '') !== ''
            || trim($_POST['member' . $i . '_phone'] ?? '') !== ''
            || trim($_POST['member' . $i . '_email'] ?? '') !== '';
        if (!$hasAny) {
            continue;
        }
        $p = extract_participant($i, true);
        if (is_string($p)) {
            fail_redirect($p);
        }
        $participants[] = $p;
    }

    $teamSize = count($participants);
    if ($teamSize < MIN_TEAM_SIZE) {
        fail_redirect('Your team needs at least ' . MIN_TEAM_SIZE . ' members to enter the trivia.');
    }
    if ($teamSize > MAX_TEAM_SIZE) {
        fail_redirect('Easy there! Teams can have a maximum of ' . MAX_TEAM_SIZE . ' members.');
    }

    // Every team member needs their own WhatsApp number and email
    $emails = array_map(function ($p) { return $p['email']; }, $participants);
    $phones = array_map(function ($p) { return $p['phone']; }, $participants);
    if (count($emails) !== count(array_unique($emails)) || count($phones) !== count(array_unique($phones))) {
        fail_redirect('Each team member needs their own WhatsApp number and email address — a couple are repeated.');
    }
}

// ---------------------------------------------------------------------
// 5. Consent is implied by submitting the form (no separate checkbox) —
//    every submission is registered into the Google Sheet by default.
// ---------------------------------------------------------------------

// ---------------------------------------------------------------------
// 6. Atomic capacity check + reservation + ID generation
//    Everything inside this lock is the single source of truth, so two
//    simultaneous submissions cannot both take the last slot.
// ---------------------------------------------------------------------
$registrationId = null;
try {
    $registrationOutcome = with_registration_lock(function (&$data) use ($regType, $teamName, $participants, &$registrationId) {
        $stats = get_capacity_stats($data);

        if ($regType === 'TEAM') {
            if ($stats['total_teams_reserved'] >= MAX_TEAMS) {
                return false; // signal: full, do not write
            }
            $registrationId = next_registration_id($data);
            $data['teams'][] = [
                'registration_id' => $registrationId,
                'team_name' => $teamName,
                'size' => count($participants),
                'created_at' => date('c'),
            ];
        } else {
            // SOLO or DUO: these people aren't a team on their own, they go
            // into the shared pool and get merged into teams on the night.
            // A solo adds 1 person to the pool, a duo adds 2.
            $poolAdds = count($participants);
            $projectedPool = $data['solo_pool_count'] + $poolAdds;
            $projectedPoolTeams = (int) ceil($projectedPool / MAX_TEAM_SIZE);
            $projectedTotal = count($data['teams']) + $projectedPoolTeams;
            if ($projectedTotal > MAX_TEAMS) {
                return false; // signal: full
            }
            $registrationId = next_registration_id($data);
            $data['solo_pool_count'] = $projectedPool;
        }

        $data['entries'][] = [
            'registration_id' => $registrationId,
            'type' => $regType,
            'team_name' => $teamName,
            'participants' => $participants,
            'created_at' => date('c'),
            'status' => 'Pending',
        ];

        return $data;
    });
} catch (Throwable $e) {
    // Most commonly: the data/ folder isn't writable by the web server.
    // Fail loudly to the log, but keep the visitor-facing message generic
    // and friendly — never expose server paths/permissions to them.
    friends_log_error('Registration save failed: ' . $e->getMessage());
    fail_redirect('Something went wrong while submitting your registration. Please try again.');
}

if ($registrationOutcome === false || $registrationId === null) {
    fail_redirect('Looks like all ' . MAX_TEAMS . ' teams are already filled! Stay connected with the community for future events.');
}

// ---------------------------------------------------------------------
// 7. Push to Google Sheets (organiser-facing view).
//    A failure here does NOT roll back the reservation above — the
//    registration is already safely recorded locally. We simply flag it
//    so the organiser can reconcile, and tell the user submission worked.
// ---------------------------------------------------------------------
try {
    if ($regType === 'SOLO') {
        $rows = build_solo_rows($registrationId, $participants[0]);
    } elseif ($regType === 'DUO') {
        $rows = build_duo_rows($registrationId, $participants);
    } else {
        $rows = build_team_rows($registrationId, $teamName, $participants);
    }

    $synced = sync_rows_to_sheet($rows);
    mark_synced([$registrationId], $synced);
    if (!$synced) {
        friends_log_error("Registration $registrationId recorded locally but Sheets sync failed.");
    }
} catch (Throwable $e) {
    friends_log_error('Sheets sync exception: ' . $e->getMessage());
}

// ---------------------------------------------------------------------
// 8. Success
// ---------------------------------------------------------------------
$_SESSION['last_registration_id'] = $registrationId;
header('Location: success.php');
exit;
