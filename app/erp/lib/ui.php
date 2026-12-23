<?php
declare(strict_types=1);

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $route, array $q = []): string
{
    return '/erp/?' . http_build_query(['p' => $route] + $q);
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
    'products' => 'Artists & services', 'parties' => 'Clients & vendors', 'bookings' => 'Website bookings', 'visitors' => 'Website visitors', 'outreach' => 'Outreach',
    'profit' => 'Profit', 'tds' => 'TDS', 'reports' => 'GST reports', 'settings' => 'Settings', 'users' => 'Users', 'backups' => 'Backups', 'bin' => 'Bin',
];

function page_start(string $title, string $active): void
{
    bin_purge(); // anything in the Bin longer than 30 days is deleted for good
    $nav = '';
    foreach (ERP_NAV as $r => $label) {
        if (!access_ok(access_needs($r, []))) continue;
        $nav .= '<a href="' . h(url($r)) . '"' . ($r === $active ? ' class="on" aria-current="page"' : '') . '>' . h($label) . '</a>';
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr ERP</title>'
        . '<link rel="icon" href="/img/favicon-32.png"><link rel="stylesheet" href="/erp/assets/erp.css?v=' . ERP_ASSET_VER . '">'
        . '<link rel="stylesheet" href="/erp/assets/invoice.css?v=' . ERP_ASSET_VER . '"></head><body>'
        . '<div class="shell"><nav class="side" aria-label="ERP"><a class="brand" href="' . h(url('dashboard')) . '"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>ERP · PRIVATE</span></a>'
        . '<div class="links">' . $nav . '</div>'
        . '<div class="who">' . (($u = erp_user()) ? '<span>' . h($u['name'] !== '' ? $u['name'] : $u['username']) . '</span>' : '') . '<a href="' . h(url('security')) . '">Password &amp; sign-in</a>'
        . '<form method="post" action="' . h(url('logout')) . '">' . csrf_field() . '<button type="submit" class="linkbtn">Sign out</button></form></div></nav>'
        . '<main class="main">' . take_flash();
}

/** $script: one more script, or several in order. */
function page_end($script = ''): void
{
    echo '</main></div><script src="/erp/assets/erp.js?v=' . ERP_ASSET_VER . '"></script>'
        . implode('', array_map(function ($s) { return '<script src="/erp/assets/' . h($s) . '?v=' . ERP_ASSET_VER . '"></script>'; }, array_merge(array_filter((array)$script), ['pick.js']))) . '</body></html>';
}

/** A bare page (sign-in, set-up, errors). */
function bare_start(string $title): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr ERP</title>'
        . '<link rel="icon" href="/img/favicon-32.png"><link rel="stylesheet" href="/erp/assets/erp.css?v=' . ERP_ASSET_VER . '"></head><body class="bare">'
        . '<div class="bare-wrap"><div class="bare-brand"><img src="/img/circulr-wordmark.png" alt="Circulr"><span>ERP</span></div>'
        . (session_status() === PHP_SESSION_ACTIVE ? take_flash() : '');
}

function bare_end(bool $qr = false): void
{
    echo '</div>' . ($qr ? '<script src="/erp/assets/qrcode.js?v=' . ERP_ASSET_VER . '"></script>' : '')
        . '<script src="/erp/assets/erp.js?v=' . ERP_ASSET_VER . '"></script></body></html>';
}

function erp_plain(string $title, string $msg): void
{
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
