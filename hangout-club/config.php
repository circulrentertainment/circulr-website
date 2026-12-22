<?php
/**
 * config.php
 * -----------------------------------------------------------------------
 * CENTRAL CONFIGURATION
 * Every editable event setting lives here. Change values in this file only —
 * nothing else in the codebase should hardcode these numbers/strings.
 * -----------------------------------------------------------------------
 */

// Prevent direct access
if (!defined('FRIENDS_APP')) {
    define('FRIENDS_APP', true);
}

// ---------------------------------------------------------------------
// EVENT CAPACITY
// ---------------------------------------------------------------------
define('MAX_TEAMS', 8);          // Total number of teams the venue can hold
define('MIN_TEAM_SIZE', 3);      // Minimum people per team
define('MAX_TEAM_SIZE', 8);      // Maximum people per team

// ---------------------------------------------------------------------
// PRICING
// ---------------------------------------------------------------------
define('ENTRY_FEE', 750);       // Rupees, per person
define('COVER_AMOUNT', 500);     // Rupees, cover charge included in entry fee

// ---------------------------------------------------------------------
// EVENT DETAILS
// ---------------------------------------------------------------------
define('EVENT_NAME', 'F.R.I.E.N.D.S. Trivia Night');
define('EVENT_DATE', 'September 27th, Sunday');
define('EVENT_TIME', '5:00 PM onwards');
define('VENUE', "AB's Social, Dighalipukhuri");
define('EVENT_YEAR', '2026');

// Set to true when the next event's details above are filled in.
// While false, the page shows the event as finished and the form is replaced
// by a "join the community" message; submit.php also refuses new entries.
define('REGISTRATION_OPEN', false);

// Full web address of this page, used for link previews on WhatsApp etc.
define('SITE_URL', 'https://circulrentertainment.com/the-hangout-club/');

// ---------------------------------------------------------------------
// BRAND
// ---------------------------------------------------------------------
define('ORGANISER_NAME', 'Circulr Entertainment');
define('LOGO_PATH', 'assets/images/circulr-logo.png');

// ---------------------------------------------------------------------
// COMMUNITY / SOCIAL
// ---------------------------------------------------------------------
define('COMMUNITY_LINK', 'https://chat.whatsapp.com/FZE2sFg0kLG0MPNhZTaiVO');

// ---------------------------------------------------------------------
// GOOGLE SHEETS INTEGRATION
// ---------------------------------------------------------------------
// The Apps Script URL, its shared secret and the admin password hash are kept
// in a private file outside public_html (and outside the public GitHub repo):
//   ~/thc-private/secrets.php
// That file holds three define() lines: GOOGLE_APPS_SCRIPT_URL, SHARED_SECRET
// and ADMIN_PASSWORD_HASH. If it is missing, sheet sync and admin login stay off.
$thcSecrets = dirname(__DIR__, 2) . '/thc-private/secrets.php';
if (is_readable($thcSecrets)) {
    require_once $thcSecrets;
}
foreach (['GOOGLE_APPS_SCRIPT_URL', 'SHARED_SECRET', 'ADMIN_PASSWORD_HASH'] as $k) {
    if (!defined($k)) { define($k, ''); }
}

// "Send them to the sheet" button on admin.php. Off until the updated
// apps-script.gs (which skips rows already in the sheet) is deployed,
// so a resend can't create duplicates.
define('SHEET_RESEND_ENABLED', false);

// ---------------------------------------------------------------------
// ADMIN DASHBOARD
// ---------------------------------------------------------------------
// ADMIN_PASSWORD_HASH lives in ~/thc-private/secrets.php (see above).
define('ADMIN_SESSION_NAME', 'friends_admin_session');

// ---------------------------------------------------------------------
// STORAGE
// ---------------------------------------------------------------------
// Local JSON file acting as the authoritative capacity ledger (source of
// truth for validation & race-condition protection). Google Sheets is the
// organiser-facing view; this file is what the PHP backend trusts.
define('DATA_DIR', __DIR__ . '/data');
define('REGISTRATIONS_FILE', DATA_DIR . '/registrations.json');
define('LOCK_FILE', DATA_DIR . '/registrations.lock');
define('LOG_FILE', DATA_DIR . '/error.log');
define('ADMIN_ATTEMPTS_FILE', DATA_DIR . '/admin_attempts.json');
define('ADMIN_MAX_ATTEMPTS', 5);      // wrong passwords allowed...
define('ADMIN_LOCKOUT_MINUTES', 15);  // ...before that address is locked out for this long

// Optional MySQL settings (only used if you switch USE_MYSQL to true and
// implement db.php using these — see README.md "Using MySQL instead").
define('USE_MYSQL', false);
define('DB_HOST', 'localhost');
define('DB_NAME', 'friends_trivia');
define('DB_USER', 'db_user');
define('DB_PASS', 'db_password');

// ---------------------------------------------------------------------
// SECURITY
// ---------------------------------------------------------------------
define('RATE_LIMIT_SECONDS', 30); // Minimum seconds between submissions from same session
define('CSRF_TOKEN_NAME', 'friends_csrf_token');

// Ensure data directory exists (created on first run)
if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0755, true);
}
if (!file_exists(REGISTRATIONS_FILE)) {
    @file_put_contents(REGISTRATIONS_FILE, json_encode(['next_id' => 1, 'teams' => [], 'solo_pool_count' => 0, 'entries' => []]));
}
