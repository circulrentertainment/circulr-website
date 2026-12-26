<?php
/**
 * Circulr ERP: billing and invoicing for the owner, and the people they add (lib/access.php).
 * Lives in ~/circulr-app/erp (outside public_html). public_html/erp/index.php only calls erp_main().
 * Works on PHP 7.4 and 8.x.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/lib/totp.php';
require_once __DIR__ . '/lib/money.php';
require_once __DIR__ . '/lib/gst.php';
require_once __DIR__ . '/lib/period.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/access.php';
require_once __DIR__ . '/lib/ui.php';
require_once __DIR__ . '/lib/data.php';
require_once __DIR__ . '/lib/party.php';
require_once __DIR__ . '/lib/invoice_doc.php';
require_once __DIR__ . '/lib/bin.php';
require_once __DIR__ . '/lib/import.php';
require_once __DIR__ . '/lib/expense.php';
require_once __DIR__ . '/lib/note.php';
require_once __DIR__ . '/lib/commission.php';
require_once __DIR__ . '/lib/voucher.php';
require_once __DIR__ . '/lib/cash.php';
require_once __DIR__ . '/lib/bank.php';
require_once __DIR__ . '/lib/users.php';
require_once __DIR__ . '/lib/outreach.php';
require_once __DIR__ . '/lib/outreach_ab.php';
require_once __DIR__ . '/lib/outreach_talk.php';
foreach (['lines', 'deals', 'quotes', 'contracts', 'remind', 'tds', 'statement', 'profit', 'backup', 'profile', 'sheets', 'showday', 'search', 'app', 'theme'] as $f) require_once __DIR__ . '/lib/' . $f . '.php';

const ERP_ASSET_VER = '58';

const ERP_PAGES = [
    // route => [file, needs sign-in]
    'login' => ['login', false], 'setup' => ['setup', false], 'logout' => ['logout', true],
    'sheet' => ['sheet', false], // a quote sheet the owner shared by link
    'dashboard' => ['dashboard', true],
    'invoices' => ['invoices', true], 'bills' => ['invoices', true],
    'invoice' => ['invoice_view', true], 'invoice_edit' => ['invoice_edit', true], 'invoice_print' => ['invoice_print', true],
    'invoice_import' => ['invoice_import', true], 'invoicefile' => ['invoicefile', true],
    'products' => ['products', true], 'product_edit' => ['product_edit', true],
    'expenses' => ['expenses', true], 'expense_edit' => ['expense_edit', true],
    'commissions' => ['commissions', true], 'notes' => ['notes', true], 'note_edit' => ['note_edit', true], 'note_print' => ['note_print', true],
    'vouchers' => ['vouchers', true], 'voucher_edit' => ['voucher_edit', true], 'voucher_print' => ['voucher_print', true],
    'events' => ['events', true], 'event_edit' => ['event_edit', true], 'cash' => ['cash', true], 'bank' => ['bank', true],
    'bin' => ['bin', true],
    'parties' => ['parties', true], 'party_edit' => ['party_edit', true],
    'reports' => ['reports', true], 'bookings' => ['bookings', true], 'visitors' => ['visitors', true],
    'outreach' => ['outreach', true], 'outreach_fees' => ['outreach_fees', true], 'outreach_contact' => ['outreach_contact', true], 'outreach_brands' => ['outreach_brands', true], 'outreach_brand' => ['outreach_brand', true], 'outreach_settings' => ['outreach_settings', true], 'outreach_artist' => ['outreach_artist', true], 'outreach_profile' => ['outreach_profile', true], 'outreach_profile_pdf' => ['outreach_profile_pdf', true], 'outreach_photo' => ['outreach_photo', true], 'outreach_artists' => ['outreach_artists', true], 'outreach_sheets' => ['outreach_sheets', true], 'outreach_sheet' => ['outreach_sheet', true], 'outreach_counts' => ['outreach_counts', true], 'outreach_start' => ['outreach_start', true], 'outreach_mode' => ['outreach_mode', true],
    'deals' => ['deals', true], 'deal' => ['deal', true], 'deal_edit' => ['deal_edit', true], 'calendar' => ['calendar', true], 'showday' => ['showday', true], 'search' => ['search', true],
    'quotes' => ['quotes', true], 'quote' => ['quote', true], 'quote_edit' => ['quote_edit', true], 'quote_print' => ['quote_print', true],
    'agreement_text' => ['agreement_text', true], 'contract' => ['contract', true], 'contract_print' => ['contract_print', true], 'docfile' => ['docfile', true],
    'reminders' => ['reminders', true], 'reminder' => ['reminder', true], 'party' => ['party', true], 'statement' => ['statement', true], 'artist' => ['artist', true],
    'profit' => ['profit', true], 'tds' => ['tds', true], 'outreach_results' => ['outreach_results', true], 'outreach_tests' => ['outreach_tests', true], 'outreach_test' => ['outreach_test', true], 'outreach_planned' => ['outreach_planned', true], 'outreach_replies' => ['outreach_replies', true], 'backups' => ['backups', true],
    'users' => ['users', true], 'user_edit' => ['user_edit', true],
    'theme' => ['theme', true], 'settings' => ['settings', true], 'security' => ['security', true], 'signature' => ['signature', true], 'gstcert' => ['gstcert', true],
];

function erp_main(): void
{
    erp_headers();
    if (erp_force_https()) return;
    if (!db()) {
        erp_plain('The database is not connected', 'Check the database details in circulr-private/config.php.');
        return;
    }
    theme_fonts_allow();
    look_keep();
    erp_session_start();
    $route = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'dashboard';
    if (erp_app() && !in_array($route, APP_PAGES, true)) $route = 'outreach_sheets'; // the phone app opens quote sheets and nothing else
    if (!isset(ERP_PAGES[$route])) $route = 'dashboard';
    [$file, $needsAuth] = ERP_PAGES[$route];

    if (!erp_owner() && erp_app()) { erp_plain('Not ready yet', 'Set up the ERP first.'); return; }
    if (!erp_owner() && $route !== 'setup') redirect('setup');
    if ($needsAuth && !erp_signed_in()) redirect('login');
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($isPost) {
        csrf_check();
        if (isset($_POST['act'])) $_POST['act'] = clean_text($_POST['act']); // so the access check and the page read the same thing
    }
    if ($needsAuth && erp_user()) {
        if (!access_ok(access_needs($route, $_GET, $isPost ? $_POST : null))) {
            if ($route === 'dashboard' && !$isPost) redirect(home_route());
            access_denied($route);
            return;
        }
        ob_start('team_html');
    }

    if ($needsAuth) backup_daily();
    if (!$isPost && in_array($route, ['dashboard', 'deals', 'deal', 'calendar', 'bookings', 'profit'], true)) deal_sync();
    require __DIR__ . '/pages/' . $file . '.php';
}

function erp_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; worker-src 'self' blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

function setting(string $k, string $default = ''): string
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query('SELECT k, v FROM erp_settings') as $r) $all[$r['k']] = $r['v'];
    }
    return array_key_exists($k, $all) ? (string)$all[$k] : $default;
}

function set_setting(string $k, string $v): void
{
    db()->prepare('INSERT INTO erp_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
}

function erp_log(string $action, string $detail = ''): void
{
    db()->prepare('INSERT INTO erp_log (at, action, detail, ip_hash, who) VALUES (NOW(), ?, ?, ?, ?)')->execute([$action, mb_substr($detail, 0, 500), client_ip_hash(), erp_user()['username'] ?? '']);
}
