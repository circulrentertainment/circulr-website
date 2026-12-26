<?php
declare(strict_types=1);

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $route, array $q = []): string
{
    return (erp_app() ? '/quotes/?' : '/erp/?') . http_build_query(['p' => $route] + $q);
}

function redirect(string $route, array $q = []): void
{
    header('Location: ' . url($route, $q), true, 303);
    exit;
}

function flash(string $msg, string $kind = 'ok'): void
{
    $_SESSION['flash'] = [$kind, $msg];
}

function take_flash(): string
{
    if (empty($_SESSION['flash'])) return '';
    [$kind, $msg] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="flash ' . h($kind) . '" role="status">' . h($msg) . '</div>';
}

function post(string $k, int $max = 500): string
{
    return clean_text($_POST[$k] ?? '', $max);
}

function get_int(string $k): int
{
    return max(0, (int)($_GET[$k] ?? 0));
}

const ERP_NAV = [
    'dashboard' => 'Dashboard', 'deals' => 'Deals', 'calendar' => 'Artist calendar', 'quotes' => 'Quotes', 'invoices' => 'Sales invoices', 'reminders' => 'Payment reminders', 'bills' => 'Purchase bills', 'vouchers' => 'Event vouchers', 'commissions' => 'Commission', 'expenses' => 'Expenses', 'cash' => 'Cash book', 'bank' => 'Bank statement',
    'products' => 'Fees & services', 'parties' => 'Clients & vendors', 'bookings' => 'Website bookings', 'visitors' => 'Website visitors', 'outreach' => 'Overview',
    'profit' => 'Profit', 'tds' => 'TDS', 'reports' => 'GST reports', 'settings' => 'Settings', 'theme' => 'Theme', 'users' => 'Users', 'backups' => 'Backups', 'bin' => 'Bin',
    'outreach_start' => 'Start Outreach', 'outreach_planned' => 'Scheduled Emails', 'outreach_replies' => 'Replies', 'outreach_brands' => 'Brands & categories', 'outreach_tests' => 'A/B tests', 'outreach_artists' => 'Manage Artists', 'outreach_sheets' => 'Quote Sheets', 'outreach_counts' => 'Follower counts',
];
// The menu's sections. The Dashboard stands on its own above them.
const ERP_NAV_GROUPS = [
    'Sales' => ['deals', 'quotes', 'bookings', 'invoices', 'reminders', 'vouchers', 'clients'],
    'Purchases' => ['bills', 'expenses', 'vendors'],
    'Artists' => ['outreach_artists', 'calendar', 'products', 'outreach_sheets', 'outreach_counts'],
    'Bank & cash' => ['bank', 'cash', 'commissions'],
    'Reports' => ['profit', 'reports', 'tds', 'visitors'],
    'Outreach' => ['outreach', 'outreach_start', 'outreach_planned', 'outreach_replies', 'outreach_brands', 'outreach_tests'],
    'Admin' => ['settings', 'theme', 'users', 'backups', 'bin'],
];
// One page that is two items of the menu, each opening on its own part.
const ERP_NAV_PARTS = ['clients' => ['parties', ['k' => 'client'], 'Clients'], 'vendors' => ['parties', ['k' => 'vendor'], 'Vendors']];
// Pages opened from inside another one. They are items of the menu only for someone who can't open that one.
const ERP_NAV_INSIDE = ['products' => 'outreach_artists', 'outreach_counts' => 'outreach_artists'];
// Pages that belong to another item of the menu than Outreach's own.
const ERP_NAV_UNDER = ['outreach_artists' => 'outreach_artists', 'outreach_artist' => 'outreach_artists', 'outreach_profile' => 'outreach_artists', 'outreach_sheets' => 'outreach_sheets', 'outreach_sheet' => 'outreach_sheets',
    'outreach_counts' => 'outreach_counts', 'outreach_start' => 'outreach_start', 'outreach_planned' => 'outreach_planned', 'outreach_replies' => 'outreach_replies', 'outreach_brands' => 'outreach_brands', 'outreach_brand' => 'outreach_brands', 'outreach_tests' => 'outreach_tests', 'outreach_test' => 'outreach_tests'];

/** The menu, with only the pages this person may open. The section you are in is open; erp.js remembers the others. */
function nav_html(string $active): string
{
    if ($active === 'outreach') $active = ERP_NAV_UNDER[is_string($_GET['p'] ?? null) ? $_GET['p'] : ''] ?? $active;
    $item = function (string $k): array { return ERP_NAV_PARTS[$k] ?? [$k, [], ERP_NAV[$k]]; };
    $may = function (string $k) use ($item): bool { return access_ok(access_needs($item($k)[0], [])); };
    $inside = function (string $k) use ($may): bool { return isset(ERP_NAV_INSIDE[$k]) && $may(ERP_NAV_INSIDE[$k]); };
    if ($inside($active)) $active = ERP_NAV_INSIDE[$active];
    $link = function (string $k) use ($item, $active): string {
        [$r, $q, $l] = $item($k);
        return '<a href="' . h(url($r, $q)) . '"' . ($k === $active ? ' class="on" aria-current="page"' : '') . '>' . h($l) . '</a>';
    };
    $groups = array_filter(array_map(function ($in) use ($may, $inside) { return array_values(array_filter($in, function ($k) use ($may, $inside) { return $may($k) && !$inside($k); })); }, ERP_NAV_GROUPS));
    $few = array_sum(array_map('count', $groups)) <= 8;
    $o = $may('dashboard') ? $link('dashboard') : '';
    foreach ($groups as $name => $in) {
        $here = in_array($active, $in, true);
        $o .= '<details data-nav="' . h($name) . '"' . ($here ? ' data-here' : '') . ($here || $few ? ' open' : '') . '><summary>' . h($name) . '</summary>' . implode('', array_map($link, $in)) . '</details>';
    }
    return $o;
}

/** The menu item the page belongs to, kept for the tabs at the end of the page. */
function nav_active(?string $set = null): string { static $a = ''; if ($set !== null) $a = $set; return $a; }

function page_start(string $title, string $active): void
{
    bin_purge(); // anything in the Bin longer than 30 days is deleted for good
    if (erp_app()) { app_start($title); return; }
    nav_active($active);
    echo '<!doctype html><html lang="en"' . look_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr ERP</title>'
        . app_meta() . '<link rel="stylesheet" href="/erp/assets/erp.css?v=' . ERP_ASSET_VER . '">'
        . '<link rel="stylesheet" href="/erp/assets/invoice.css?v=' . ERP_ASSET_VER . '"><link rel="stylesheet" href="/erp/assets/phone.css?v=' . ERP_ASSET_VER . '">' . theme_erp_head() . '</head><body>' . mob_bar()
        . '<div class="shell"><nav class="side" id="menu" aria-label="ERP"><button type="button" class="side-x" data-menu-close>Close</button><a class="brand" href="' . h(url('dashboard')) . '"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>ERP · PRIVATE</span></a>'
        . '<div class="links">' . nav_html($active) . '</div>'
        . '<div class="who">' . (($u = erp_user()) ? '<span>' . h($u['name'] !== '' ? $u['name'] : $u['username']) . '</span>' : '') . '<a href="' . h(url('security')) . '">Password &amp; sign-in</a>'
        . '<form method="post" action="' . h(url('logout')) . '">' . csrf_field() . '<button type="submit" class="linkbtn">Sign out</button></form></div>' . app_hint() . '</nav>'
        . '<main class="main">' . '<div class="top-row">' . find_box($active === 'search' && is_string($_GET['q'] ?? null) ? clean_text($_GET['q'], 80) : '') . look_switch() . '</div>' . mob_row() . take_flash();
}

/** $script: one more script, or several in order. */
function page_end($script = ''): void
{
    if (erp_app()) { app_end(array_filter((array)$script)); return; }
    echo '</main></div>' . mob_tabs(nav_active()) . '<script src="/erp/assets/erp.js?v=' . ERP_ASSET_VER . '"></script><script src="/erp/assets/app.js?v=' . ERP_ASSET_VER . '"></script>'
        . implode('', array_map(function ($s) { return '<script src="/erp/assets/' . h($s) . '?v=' . ERP_ASSET_VER . '"></script>'; }, array_merge(array_filter((array)$script), ['pick.js', 'search.js']))) . '</body></html>';
}

/** A bare page (sign-in, set-up, errors). */
function bare_start(string $title): void
{
    echo '<!doctype html><html lang="en"' . look_attr() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr ERP</title>'
        . app_meta() . '<link rel="stylesheet" href="/erp/assets/erp.css?v=' . ERP_ASSET_VER . '"><link rel="stylesheet" href="/erp/assets/phone.css?v=' . ERP_ASSET_VER . '">' . theme_erp_head() . '</head><body class="bare">'
        . '<div class="bare-wrap"><div class="bare-brand"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>ERP</span></div>'
        . (session_status() === PHP_SESSION_ACTIVE ? take_flash() : '');
}

function bare_end(bool $qr = false): void
{
    echo '</div>' . ($qr ? '<script src="/erp/assets/qrcode.js?v=' . ERP_ASSET_VER . '"></script>' : '')
        . '<script src="/erp/assets/erp.js?v=' . ERP_ASSET_VER . '"></script><script src="/erp/assets/app.js?v=' . ERP_ASSET_VER . '"></script></body></html>';
}

function erp_plain(string $title, string $msg): void
{
    if (erp_app()) { app_start($title, false); echo '<div class="card stack app-pin"><h1>' . h($title) . '</h1><p>' . h($msg) . '</p><p><a class="btn pri" href="/quotes/">Open the app</a></p></div>'; app_end(); return; }
    bare_start($title);
    echo '<div class="card narrow"><h1>' . h($title) . '</h1><p>' . h($msg) . '</p></div>';
    bare_end();
}

function head_row(string $eyebrow, string $title, string $actions = ''): string
{
    return '<div class="head"><div><div class="eyebrow">' . h($eyebrow) . '</div><h1>' . h($title) . '</h1></div>'
        . ($actions !== '' ? '<div class="actions">' . $actions . '</div>' : '') . '</div>';
}

function btn(string $href, string $label, bool $primary = false): string
{
    return '<a class="btn' . ($primary ? ' pri' : '') . '" href="' . h($href) . '">' . h($label) . '</a>';
}

/** The name of a row in a list, as a button that opens it, with a second line under it. */
function name_btn(string $href, string $name, string $sub = ''): string
{
    return '<a class="or-name sm" href="' . h($href) . '"><b>' . h($name) . '</b>' . ($sub !== '' ? '<span>' . h($sub) . '</span>' : '') . '</a>';
}

function state_options(string $selected): string
{
    $o = '';
    foreach (GST_STATES as $c => $n) {
        $c = str_pad((string)$c, 2, '0', STR_PAD_LEFT); // PHP stores keys like '18' as numbers
        $o .= '<option value="' . $c . '"' . ($c === $selected ? ' selected' : '') . '>' . h($n) . ' (' . $c . ')</option>';
    }
    return $o;
}

function status_chip(string $status): string
{
    $labels = ['draft' => 'Draft', 'issued' => 'Unpaid', 'part' => 'Part paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'overdue' => 'Overdue', 'settled' => 'Settled', 'refund' => 'Refund due'];
    return '<span class="chip s-' . h($status) . '">' . h($labels[$status] ?? ucfirst($status)) . '</span>';
}
