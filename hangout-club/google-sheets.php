<?php
/**
 * google-sheets.php
 * -----------------------------------------------------------------------
 * Builds the row(s) for a registration in the exact column shape the
 * Google Sheet expects, then hands them to push_to_google_sheets()
 * (defined in functions.php) to actually send them.
 *
 * Sheet columns (in order):
 * Registration ID | Registration Date | Registration Type | Team Name |
 * Team Size | Name | Phone | Email | Favourite Character | Team Status
 * -----------------------------------------------------------------------
 */

if (!defined('FRIENDS_APP')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Build sheet rows for a SOLO registration (single row).
 */
function build_solo_rows($registrationId, $participant) {
    return [[
        'registration_id' => $registrationId,
        'registration_date' => date('d-m-Y'),
        'registration_type' => 'SOLO',
        'team_name' => '—',
        'team_size' => 1,
        'name' => $participant['name'],
        'phone' => $participant['phone'],
        'email' => $participant['email'],
        'favourite_character' => $participant['character'],
        'team_status' => 'Pending',
    ]];
}

/**
 * Build sheet rows for a TEAM registration (one row per member, sharing
 * the same Registration ID and Team Name).
 */
function build_team_rows($registrationId, $teamName, array $members) {
    $rows = [];
    $teamSize = count($members);
    foreach ($members as $member) {
        $rows[] = [
            'registration_id' => $registrationId,
            'registration_date' => date('d-m-Y'),
            'registration_type' => 'TEAM',
            'team_name' => $teamName,
            'team_size' => $teamSize,
            'name' => $member['name'],
            'phone' => $member['phone'],
            'email' => $member['email'],
            'favourite_character' => $member['character'],
            'team_status' => 'Pending',
        ];
    }
    return $rows;
}

/**
 * Build sheet rows for a DUO registration (two rows sharing one Registration
 * ID). There's no team name — the pair gets merged into a team on the night.
 */
function build_duo_rows($registrationId, array $participants) {
    $rows = [];
    foreach ($participants as $p) {
        $rows[] = [
            'registration_id' => $registrationId,
            'registration_date' => date('d-m-Y'),
            'registration_type' => 'DUO',
            'team_name' => '— (to be allotted)',
            'team_size' => count($participants),
            'name' => $p['name'],
            'phone' => $p['phone'],
            'email' => $p['email'],
            'favourite_character' => $p['character'],
            'team_status' => 'Pending',
        ];
    }
    return $rows;
}

/**
 * Send rows to the sheet. Returns true/false. Does not throw — the caller
 * (submit.php) decides how to handle a failed push (registration is still
 * recorded locally as the source of truth for capacity).
 */
function sync_rows_to_sheet(array $rows) {
    return push_to_google_sheets($rows);
}
