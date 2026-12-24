<?php
declare(strict_types=1);

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function u(string $p, array $a = []): string { return '/erp-sponsorships/?' . http_build_query(['p' => $p] + $a); }
function hu(string $p, array $a = []): string { return h(u($p, $a)); }
function site(): string { return (is_https() ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')); }
function go(string $p, array $a = []): void { header('Location: ' . u($p, $a), true, 303); exit; }
/** Back to the page the form was on. */
function back(string $p = 'home', array $a = []): void
{
    $r = parse_url(post('back', 400));
    if (is_array($r) && !isset($r['host']) && ($r['path'] ?? '') === '/erp-sponsorships/') { header('Location: /erp-sponsorships/' . (isset($r['query']) ? '?' . $r['query'] : '') . (isset($r['fragment']) ? '#' . $r['fragment'] : ''), true, 303); exit; }
    go($p, $a);
}
function flash(string $m, string $k = 'ok'): void { $_SESSION['flash'][] = [$k, $m]; }
function flashes(): string { $o = ''; foreach ($_SESSION['flash'] ?? [] as [$k, $m]) $o .= '<div class="flash ' . h($k) . '" role="' . ($k === 'err' ? 'alert' : 'status') . '">' . h($m) . '</div>'; unset($_SESSION['flash']); return $o; }

/** ₹12,34,567 (paise only when there are any). Hidden from delivery-only people. */
function money(float $n, bool $public = false): string
{
    if (!$public && !sees_money()) return '•••';
    $a = abs(round($n, 2)); $i = (string)floor($a); $d = (int)round(($a - floor($a)) * 100);
    $l = substr($i, -3); $r = substr($i, 0, -3);
    return ($n < -0.004 ? '−' : '') . '₹' . ($r !== '' && $r !== false ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $r) . ',' : '') . $l . ($d ? '.' . str_pad((string)$d, 2, '0', STR_PAD_LEFT) : '');
}
/** 5,73,000 */
function cnt($n): string { return ltrim(money((float)round((float)$n), true), '₹'); }
/** ₹12.5L, ₹1.2Cr: for tiles. */
function short(float $n): string
{
    if (!sees_money()) return '•••';
    foreach ([[1e7, 'Cr'], [1e5, 'L'], [1e3, 'K']] as [$v, $s]) if (abs($n) >= $v) return '₹' . rtrim(rtrim(number_format($n / $v, 2, '.', ''), '0'), '.') . $s;
    return '₹' . round($n);
}
function plain_n($n): string { return (float)$n ? rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.') : ''; }
function day(?string $d, bool $year = true): string { return $d ? date($year ? 'j M Y' : 'j M', strtotime($d)) : '—'; }
/** "today", "in 3 days", "5 days ago" */
function ago(?string $d): string
{
    if (!$d) return 'never';
    $n = (int)round((strtotime(substr($d, 0, 10)) - strtotime(date('Y-m-d'))) / 86400);
    if ($n === 0) return 'today'; if ($n === 1) return 'tomorrow'; if ($n === -1) return 'yesterday';
    return $n > 0 ? "in $n days" : (-$n) . ' days ago';
}
function n_of(int $n, string $one, string $many = ''): string { return $n . ' ' . ($n === 1 ? $one : ($many ?: $one . 's')); }

function chip(string $t, string $k = ''): string { return $t === '' ? '' : '<span class="chip ' . h($k !== '' ? $k : strtolower(preg_replace('/\W+/', '-', $t))) . '">' . h($t) . '</span>'; }
function btn(string $href, string $t, bool $pri = false, string $more = ''): string { return '<a class="btn' . ($pri ? ' pri' : '') . '" href="' . h($href) . '"' . $more . '>' . h($t) . '</a>'; }
function bar(float $part, float $all, string $k = ''): string { $w = $all > 0 ? min(100, round($part / $all * 100)) : 0; return '<span class="bar ' . h($k) . '" role="img" aria-label="' . $w . '%"><i style="width:' . $w . '%"></i></span>'; }
function logo(array $p): string { return '<span class="logo" style="background:' . h(preg_match('/^#[0-9a-f]{6}$/i', $p['colour'] ?? '') ? $p['colour'] : '#141414') . '" aria-hidden="true">' . h(mb_strtoupper(mb_substr($p['name'] ?? '?', 0, 1))) . '</span>'; }
function partner_link($id): string { $p = by_id('partners')[(int)$id] ?? null; if (!$p) return '—'; $in = logo($p) . '<span>' . h($p['name']) . '</span>'; return sees_money() ? '<a class="plink" href="' . hu('partner', ['id' => $p['id']]) . '">' . $in . '</a>' : '<span class="plink">' . $in . '</span>'; }
function person($id): string { $n = name_of('users', $id); return $n === '' ? '<span class="muted">No one yet</span>' : '<span class="who1" title="' . h($n) . '"><i>' . h(mb_strtoupper(implode('', array_map(function ($w) { return mb_substr($w, 0, 1); }, array_slice(explode(' ', $n), 0, 2))))) . '</i>' . h(explode(' ', $n)[0]) . '</span>'; }
function empty_box(string $t, string $btn = ''): string { return '<div class="empty"><p>' . h($t) . '</p>' . $btn . '</div>'; }

/** One small form with one button. $f: hidden fields. */
function do_btn(string $do, array $f, string $label, string $class = 'btn sm', string $ask = ''): string
{
    $o = '<form method="post" class="inl"' . ($ask !== '' ? ' data-ask="' . h($ask) . '"' : '') . '>' . csrf() . back_field() . '<input type="hidden" name="do" value="' . h($do) . '">';
    foreach ($f as $k => $v) $o .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $o . '<button class="' . h($class) . '" type="submit">' . $label . '</button></form>';
}
function back_field(): string { return '<input type="hidden" name="back" value="' . h($_SERVER['REQUEST_URI'] ?? '') . '">'; }
function form_open(string $do, array $f = [], string $class = 'fields', bool $file = false): string
{
    $o = '<form method="post" class="' . h($class) . '"' . ($file ? ' enctype="multipart/form-data"' : '') . '>' . csrf() . back_field() . '<input type="hidden" name="do" value="' . h($do) . '">';
    foreach ($f as $k => $v) $o .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $o;
}
function options(array $list, $sel = null, bool $keys = false): string
{
    $o = '';
    foreach ($list as $k => $v) { $x = $keys ? $k : $v; $o .= '<option value="' . h($x) . '"' . ((string)$x === (string)$sel ? ' selected' : '') . '>' . h($v) . '</option>'; }
    return $o;
}
/** id => name for a select, without what is in the bin (unless chosen already). */
function choices(string $t, $keep = 0): array
{
    $o = []; $n = NAME_OF[$t] ?? 'name';
    foreach (by_id($t) as $id => $r) {
        if ($r['gone'] && $id !== (int)$keep) continue;
        if ($t === 'users' && !$r['active'] && $id !== (int)$keep) continue;
        $o[$id] = $r[$n] . ($t === 'events' ? ' · ' . day($r['date']) : ($t === 'contracts' ? ' · ' . name_of('partners', $r['partner_id']) : ''));
    }
    asort($o, SORT_NATURAL | SORT_FLAG_CASE);
    return $o;
}
function is_req(array $d): bool { return end($d) === 'req'; }

/** The form field for one line of the schema. */
function field(string $f, array $d, $v): string
{
    [$t, $label] = $d; $req = is_req($d) ? ' required' : ''; $x = $d[2] ?? null; $n = 'name="' . h($f) . '"';
    if ($t === 'bool') return '<label class="check span2"><input type="checkbox" ' . $n . ' value="1"' . ($v ? ' checked' : '') . '><span>' . h($label) . '</span></label>';
    $in = '';
    if ($t === 'pick') { $keys = array_keys($x) !== range(0, count($x) - 1); $in = '<select ' . $n . '>' . (end($d) === 'blank' ? '<option value="">Any</option>' : '') . options($x, $v, $keys) . '</select>'; }
    elseif ($t === 'season') $in = '<select ' . $n . '>' . options(season_list(), $v ?: season()) . '</select>';
    elseif ($t === 'ref') $in = '<select ' . $n . $req . '><option value="">' . ($req ? 'Choose…' : '—') . '</option>' . options(choices($x, $v), $v, true) . '</select>';
    elseif ($t === 'long') return '<label class="span2">' . h($label) . '<textarea ' . $n . ' rows="' . ($f === 'body' ? 16 : 3) . '" maxlength="60000">' . h($v) . '</textarea></label>';
    else {
        $type = ['date' => 'date', 'time' => 'time', 'email' => 'email', 'url' => 'url', 'phone' => 'tel', 'colour' => 'color'][$t] ?? 'text';
        $in = '<input type="' . $type . '" ' . $n . ' value="' . h($t === 'money' ? plain_n($v) : ($t === 'colour' ? ($v ?: '#ec5100') : $v)) . '"' . $req . (in_array($t, ['num', 'money'], true) ? ' inputmode="decimal"' : '') . ' maxlength="255">';
    }
    return '<label>' . h($label) . ($req ? '' : '') . $in . '</label>';
}

const NAV = [
    '' => ['home' => 'Home', 'cue' => 'Ask Cue'],
    'Sell' => ['pipeline' => 'Pipeline', 'inventory' => 'Inventory', 'mailings' => 'Mailings'],
    'Sponsors' => ['partners' => 'All sponsors', 'contracts' => 'Contracts', 'reader' => 'Read a contract', 'renewals' => 'Renewals'],
    'Deliver' => ['deliveries' => 'Calendar', 'tasks' => 'Tasks', 'events' => 'Events'],
    'Hospitality' => ['hospitality' => 'Packages & tables', 'leads' => 'Guest leads'],
    'Prove' => ['reports' => 'Reports', 'audience' => 'Audience match'],
    'Money' => ['invoices' => 'Invoices'],
    'Set-up' => ['team' => 'Team', 'settings' => 'Settings', 'bin' => 'Bin'],
];
const NAV_OF = ['deal' => 'pipeline', 'asset' => 'inventory', 'mailing' => 'mailings', 'partner' => 'partners', 'contract' => 'contracts', 'delivery' => 'deliveries', 'event' => 'events', 'invoice' => 'invoices', 'report' => 'reports', 'activation' => 'reports', 'export' => 'settings'];
const ICONS = ['home' => 'M3 11l9-8 9 8v10h-6v-6H9v6H3z', 'partners' => 'M4 21V8l8-5 8 5v13M9 21v-6h6v6M9 10h.01M15 10h.01', 'deliveries' => 'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5M8.5 15l2.5 2.5 4.5-4.5', 'events' => 'M4 7h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4zM14 7v12', 'menu' => 'M4 6h16M4 12h16M4 18h16'];
function icon(string $k): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . ICONS[$k] . '"/></svg>'; }

function html_head(string $title, string $body = ''): string
{
    $v = SPO_ASSETS;
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Circulr Sponsorships</title>'
        . '<meta name="theme-color" content="#ffffff"><link rel="manifest" href="/erp-sponsorships/app.webmanifest"><link rel="apple-touch-icon" href="/erp-sponsorships/assets/icon-180.png"><link rel="icon" href="/erp-sponsorships/assets/icon-192.png"><link rel="stylesheet" href="/erp-sponsorships/assets/app.css?v=' . $v . '"></head><body class="' . h($body) . '">';
}
function scripts(array $more = []): string { $o = ''; foreach (array_merge($more, ['app']) as $s) $o .= '<script src="/erp-sponsorships/assets/' . $s . '.js?v=' . SPO_ASSETS . '"></script>'; return $o . '</body></html>'; }

function page(string $title, string $at = '', string $eyebrow = '', string $actions = ''): void
{
    $at = $at !== '' ? $at : (string)($_GET['p'] ?? 'home'); $at = NAV_OF[$at] ?? $at; $m = me();
    echo html_head($title) . '<a class="skip" href="#main">Skip to the page</a><div class="shell"><nav class="side" id="menu" aria-label="Menu"><a class="brand" href="' . hu('home') . '"><img src="/erp-sponsorships/assets/logo.png" alt="Circulr" width="120"><span>Sponsorships</span></a>';
    foreach (NAV as $g => $in) {
        $in = array_filter($in, 'allowed', ARRAY_FILTER_USE_KEY);
        if (!$in) continue;
        echo ($g !== '' ? '<p>' . h($g) . '</p>' : '');
        foreach ($in as $k => $t) echo '<a href="' . hu($k) . '"' . ($k === $at ? ' class="on" aria-current="page"' : '') . '>' . h($t) . '</a>';
    }
    echo '<div class="acc"><b>' . h($m['name'] ?? '') . '</b><a href="' . hu('account') . '">Password & sign-in</a><a href="' . hu('logout') . '">Sign out</a></div></nav><div class="wrap"><header class="top">'
        . (sees_money() ? '<form method="get" role="search" class="find"><input type="hidden" name="p" value="find"><input type="search" name="q" value="' . h(get('q')) . '" placeholder="Search sponsors, people, contracts, rights" aria-label="Search"></form>' : '<span></span>')
        . '<form method="post" class="season">' . csrf() . back_field() . '<input type="hidden" name="do" value="season"><label><span class="sr">Season</span><select name="season" data-auto>' . options(season_list(), season()) . '</select></label><noscript><button class="btn sm">Go</button></noscript></form></header><main id="main">'
        . '<div class="head"><div>' . ($eyebrow !== '' ? '<p class="eyebrow">' . $eyebrow . '</p>' : '') . '<h1>' . h($title) . '</h1></div>' . ($actions !== '' ? '<div class="acts">' . $actions . '</div>' : '') . '</div>' . flashes();
}
function page_end(array $js = []): void
{
    $at = NAV_OF[$_GET['p'] ?? 'home'] ?? ($_GET['p'] ?? 'home');
    echo '</main></div></div><nav class="bottom" aria-label="Quick menu">';
    foreach (['home' => 'Home', 'partners' => 'Sponsors', 'deliveries' => 'Calendar', 'events' => 'Events'] as $k => $t) if (allowed($k)) echo '<a href="' . hu($k) . '"' . ($k === $at ? ' class="on" aria-current="page"' : '') . '>' . icon($k) . $t . '</a>';
    echo '<button type="button" data-menu aria-controls="menu" aria-expanded="false">' . icon('menu') . 'Menu</button></nav>' . scripts($js);
}
function bare(string $title, string $class = 'bare'): void { echo html_head($title, $class) . '<main class="solo"><img class="solo-logo" src="/erp-sponsorships/assets/logo.png" alt="Circulr" width="130"><p class="eyebrow">Sponsorships</p>' . flashes(); }
function plain(string $t, string $m): void { echo html_head($t, 'bare') . '<main class="solo"><section class="card stack"><h1>' . h($t) . '</h1><p>' . h($m) . '</p></section></main></body></html>'; }
function tabs(string $p, array $a, array $list, string $on): string { $o = '<nav class="tabs" aria-label="Sections">'; foreach ($list as $k => $t) $o .= '<a href="' . hu($p, $a + ['v' => $k]) . '"' . ($k === $on ? ' class="on" aria-current="page"' : '') . '>' . h($t) . '</a>'; return $o . '</nav>'; }
function files_list(array $files, bool $public = false, string $token = ''): string
{
    if (!$files) return '';
    $o = '<div class="proofs">';
    foreach ($files as $f) {
        $href = $f['url'] !== '' ? $f['url'] : u($public ? 'portal' : 'file', $public ? ['k' => $token, 'v' => 'file', 'id' => $f['id']] : ['id' => $f['id']]);
        $img = $f['url'] === '' && strncmp($f['mime'], 'image/', 6) === 0;
        $o .= '<a class="proof" href="' . h($href) . '" target="_blank" rel="noopener">' . ($img ? '<img src="' . h($href) . '" alt="" loading="lazy">' : '<span class="pf">' . ($f['url'] !== '' ? 'Link' : 'PDF') . '</span>') . '<span>' . h($f['name']) . ($f['note'] !== '' ? '<br><em>' . h($f['note']) . '</em>' : '') . '</span></a>';
    }
    return $o . '</div>';
}

/** A table that turns into cards on a phone. A heading that starts with ">" is a number column. */
function tbl(array $heads, array $rows, string $none = 'Nothing here yet.', string $btn = ''): string
{
    if (!$rows) return empty_box($none, $btn);
    $o = '<div class="tw"><table class="tbl"><thead><tr>';
    foreach ($heads as $x) $o .= '<th' . (($x[0] ?? '') === '>' ? ' class="n"' : '') . '>' . h(ltrim($x, '>')) . '</th>';
    $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach (array_values($r) as $i => $c) $o .= '<td' . (($heads[$i][0] ?? '') === '>' ? ' class="n"' : '') . ' data-l="' . h(ltrim($heads[$i] ?? '', '>')) . '">' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</tbody></table></div>';
}
function here(): string { return (string)($_SERVER['REQUEST_URI'] ?? ''); }
/** Link to the form for a record; comes back to this page afterwards. */
function eu(string $t, $id = 0, array $a = []): string { return u('edit', ['t' => $t] + ($id ? ['id' => $id] : []) + $a + ['then' => here()]); }
function tile(string $label, string $n, string $sub = '', string $href = ''): string { $in = '<span>' . h($label) . '</span><b>' . $n . '</b>' . ($sub !== '' ? '<small>' . h($sub) . '</small>' : ''); return $href !== '' ? '<a class="tile" href="' . h($href) . '">' . $in . '</a>' : '<div class="tile">' . $in . '</div>'; }
function a(string $href, $t, string $c = ''): string { return '<a' . ($c !== '' ? ' class="' . $c . '"' : '') . ' href="' . h($href) . '">' . h($t) . '</a>'; }
function facts(array $x): string { $o = '<dl class="facts">'; foreach ($x as $k => $v) if ($v !== '' && $v !== '—') $o .= '<div><dt>' . h($k) . '</dt><dd>' . $v . '</dd></div>'; return $o . '</dl>'; }
function copy_btn(string $text, string $label = 'Copy link'): string { return '<button type="button" class="btn sm" data-copy="' . h($text) . '">' . h($label) . '</button>'; }
/** Horizontal bars with the figure written beside each. [[label, value, text, href]] */
function bars(array $rows, string $k = ''): string
{
    $max = 0; foreach ($rows as $r) $max = max($max, $r[1]);
    $o = '<div class="hbars">';
    foreach ($rows as $r) $o .= '<div title="' . h(strip_tags($r[0])) . ': ' . h($r[2]) . '"><span>' . (isset($r[3]) ? a($r[3], $r[0]) : h($r[0])) . '</span>' . bar((float)$r[1], (float)$max, $k) . '<b>' . h($r[2]) . '</b></div>';
    return $o . '</div>';
}
/** Buttons to send a link by WhatsApp or email, or copy it. */
function share_row(int $partner, string $link, string $subject, string $text): string
{
    $c = rows('contacts', 'partner_id = ?', [$partner], 'main DESC, id')[0] ?? []; $t = 'Hi ' . (explode(' ', $c['name'] ?? '')[0] ?: 'there') . ",\n\n" . $text . "\n" . $link . "\n\n" . (me()['name'] ?? '') . "\n" . setting('company');
    return '<div class="share"><input class="linkbox" readonly value="' . h($link) . '" aria-label="Link" data-select>' . copy_btn($link) . '<a class="btn sm" target="_blank" rel="noopener" href="' . h(wa($c['phone'] ?? '', $t)) . '">WhatsApp</a><a class="btn sm" href="mailto:' . h(rawurlencode($c['email'] ?? '')) . '?subject=' . h(rawurlencode($subject)) . '&amp;body=' . h(rawurlencode($t)) . '">Email</a><a class="btn sm" target="_blank" rel="noopener" href="' . h($link) . '">See what they see</a></div>';
}
/** Staff looking at a sponsor's page shouldn't count as the sponsor opening it. */
function staff_here(): bool { return isset($_COOKIE[(is_https() ? '__Host-' : '') . 'circulr_spo_erp']); }
function delivery_rows(array $list, bool $partner = true, bool $event = false): array
{
    $o = []; $has = array_flip(q("SELECT DISTINCT ref_id FROM {files} WHERE kind = 'proof' AND gone IS NULL")->fetchAll(PDO::FETCH_COLUMN));
    foreach ($list as $d) {
        $r = [a(u('delivery', ['id' => $d['id']]), $d['title'], 'main') . ($d['category'] ? '<br><small class="cat"><i style="background:' . (CAT_COLOURS[$d['category']] ?? '#777') . '"></i>' . h($d['category']) . '</small>' : '')];
        if ($partner) $r[] = partner_link($d['partner_id']);
        $r[] = h(day($d['due'], false)) . '<br><small>' . h($d['status'] === 'Done' ? 'done ' . ago($d['done_at']) : ago($d['due'])) . '</small>';
        $r[] = person($d['owner_id']); $r[] = chip(delivery_state($d)) . (isset($has[$d['id']]) ? ' <small class="ok">Proof</small>' : '');
        $o[] = $r;
    }
    return $o;
}
function words(int $n): string
{
    if ($n === 0) return 'Zero';
    $o = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen']; $t = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety']; $s = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$v, $w]) if ($n >= $v) { $s[] = words(intdiv($n, $v)) . ' ' . $w; $n %= $v; }
    if ($n >= 20) $s[] = $t[intdiv($n, 10)] . ($n % 10 ? ' ' . $o[$n % 10] : ''); elseif ($n) $s[] = $o[$n];
    return implode(' ', $s);
}
/** The printable invoice, the same for staff and the sponsor. */
function invoice_sheet(array $i): string
{
    $p = by_id('partners')[(int)$i['partner_id']]; $same = $p['state'] === '' || strcasecmp(trim($p['state']), trim(setting('state'))) === 0; $m = function ($n) { return money((float)$n, true); };
    $o = '<article class="sheet"><header><div><img src="/erp-sponsorships/assets/logo.png" alt="" width="120"><p><b>' . h(setting('company', 'Your company')) . '</b><br>' . nl2br(h(setting('address'))) . (setting('gstin') !== '' ? '<br>GSTIN ' . h(setting('gstin')) : '') . (setting('pan') !== '' ? ' · PAN ' . h(setting('pan')) : '') . '</p></div><div class="r"><h2>' . ($i['status'] === 'Draft' ? 'Draft invoice' : 'Tax invoice') . '</h2><p><b>' . h($i['no']) . '</b><br>Date ' . h(day($i['date'])) . '<br>Due ' . h(day($i['due'])) . '</p></div></header><section><small>Bill to</small><p><b>' . h($p['name']) . '</b><br>' . nl2br(h($p['address'])) . ($p['gstin'] !== '' ? '<br>GSTIN ' . h($p['gstin']) : '') . ($p['state'] !== '' ? '<br>Place of supply ' . h($p['state']) : '') . '</p></section>';
    $o .= '<table><thead><tr><th>Description</th><th>HSN/SAC</th><th class="n">Amount</th></tr></thead><tbody><tr><td><b>' . h($i['title']) . '</b>' . ($i['notes'] ? '<br><small>' . nl2br(h($i['notes'])) . '</small>' : '') . '</td><td>' . h($i['sac']) . '</td><td class="n">' . $m($i['amount']) . '</td></tr></tbody><tfoot><tr><td colspan="2">Before GST</td><td class="n">' . $m($i['amount']) . '</td></tr>';
    if ($i['tax'] > 0) $o .= $same ? '<tr><td colspan="2">CGST ' . $i['gst'] / 2 . '%</td><td class="n">' . $m(round($i['tax'] / 2, 2)) . '</td></tr><tr><td colspan="2">SGST ' . $i['gst'] / 2 . '%</td><td class="n">' . $m($i['tax'] - round($i['tax'] / 2, 2)) . '</td></tr>' : '<tr><td colspan="2">IGST ' . h($i['gst']) . '%</td><td class="n">' . $m($i['tax']) . '</td></tr>';
    $o .= '<tr class="all"><td colspan="2">Total</td><td class="n">' . $m($i['total']) . '</td></tr>' . ($i['paid'] > 0 ? '<tr><td colspan="2">Received</td><td class="n">' . $m($i['paid']) . '</td></tr><tr class="all"><td colspan="2">Left to pay</td><td class="n">' . $m($i['total'] - $i['paid']) . '</td></tr>' : '') . '</tfoot></table>';
    $r = (int)floor($i['total']); $ps = (int)round(($i['total'] - $r) * 100);
    return $o . '<p class="words">Rupees ' . words($r) . ($ps ? ' and ' . words($ps) . ' Paise' : '') . ' Only</p>' . (setting('bank') !== '' ? '<section><small>Pay to</small><p>' . nl2br(h(setting('bank'))) . '</p></section>' : '') . (setting('terms') !== '' ? '<section><small>Terms</small><p>' . nl2br(h(setting('terms'))) . '</p></section>' : '') . '</article>';
}
/** A sponsor's season in one page: used by the team and on the sponsor's page. */
function season_report(array $p, string $s, bool $public = false): string
{
    $L = season_deliveries($s, 'd.partner_id = ?', [$p['id']]); $done = array_filter($L, function ($d) { return $d['status'] === 'Done'; }); $reach = 0; $by = []; $proof = []; $today = date('Y-m-d');
    foreach ($L as $d) { $c = $d['category'] ?: 'Other'; $by[$c] = $by[$c] ?? [0, 0]; $by[$c][0]++; if ($d['status'] === 'Done') { $by[$c][1]++; $reach += (int)$d['reach']; } }
    foreach (q("SELECT f.*, d.title t FROM {files} f JOIN {deliveries} d ON d.id = f.ref_id WHERE f.kind = 'proof' AND f.gone IS NULL AND d.gone IS NULL AND d.partner_id = ? AND d.due BETWEEN ? AND ? ORDER BY d.due DESC LIMIT 24", array_merge([$p['id']], season_days($s)))->fetchAll() as $f) $proof[] = ['name' => $f['t']] + $f;
    [$x, $y] = season_days($s); $g = q('SELECT COUNT(*) n, SUM(g.came_at IS NOT NULL) c FROM {guests} g JOIN {events} e ON e.id = g.event_id WHERE g.partner_id = ? AND g.gone IS NULL AND g.status <> ? AND e.date BETWEEN ? AND ?', [$p['id'], 'Declined', $x, min($y, $today)])->fetch();
    $o = '<article class="sheet report"><header><div><p class="eyebrow">Season ' . h($s) . ($y > $today ? ', so far' : '') . '</p><h2>' . h($p['name']) . '</h2></div><div class="r"><img src="/erp-sponsorships/assets/logo.png" alt="" width="110"></div></header><div class="tiles">' . tile('Delivered', count($done) . ' of ' . count($L)) . tile('Reach', $reach ? cnt($reach) : '—', 'as recorded') . tile('Guests hosted', (string)(int)$g['c'], 'of ' . (int)$g['n'] . ' invited') . tile('Proof on file', (string)count($proof)) . '</div><h3>What we delivered</h3>';
    $R = []; foreach ($by as $c => $n) $R[] = [$c, $n[0], $n[1] . ' of ' . $n[0]]; $o .= '<div class="hbars">'; foreach ($by as $c => $n) $o .= '<div><span>' . h($c) . '</span>' . bar($n[1], $n[0]) . '<b>' . $n[1] . ' of ' . $n[0] . '</b></div>'; $o .= '</div>';
    $T = []; foreach (rows('rights', 'partner_id = ?', [$p['id']]) as $r) { $a = $b = $q = 0; foreach ($L as $d) if ((int)$d['right_id'] === (int)$r['id']) { $a++; if ($d['status'] === 'Done') $b++; $q += (int)$d['reach']; } if ($a) $T[] = [h($r['name']), h(FREQS[$r['freq']] ?? ''), $b . ' of ' . $a, $q ? cnt($q) : '—']; }
    $o .= tbl(['Right', 'How often', 'Delivered', '>Reach'], $T, 'Nothing planned this season.');
    foreach (rows('activations', 'partner_id = ?' . ($public ? ' AND shared = 1' : ''), [$p['id']], 'start_on') as $a) if ($a['start_on'] && season_of($a['start_on']) === $s) $o .= '<h3>' . h($a['title']) . ' ' . goal_chip($a) . '</h3><p>' . h($a['goal']) . '</p>' . ($a['target'] ? '<div class="hbars"><div><span>' . h($a['metric'] ?: 'Result') . '</span>' . bar((float)$a['actual'], (float)$a['target']) . '<b>' . cnt((float)$a['actual']) . ' of ' . cnt((float)$a['target']) . '</b></div></div>' : '') . ($a['what'] ? '<p>' . nl2br(h($a['what'])) . '</p>' : '');
    return $o . ($proof ? '<h3>Proof</h3>' . files_list($proof, $public, $p['token']) : '') . '<p class="words">' . h(setting('thanks', 'Thank you for a great season together.')) . '</p></article>';
}
function goal_chip(array $a): string { if (!(int)$a['target'] || $a['actual'] === null) return chip('Running', 'plan'); return $a['actual'] >= $a['target'] ? chip('Goal met', 'done') : chip('Goal not met', 'waiting'); }
function guest_fields(array $g): string { $o = ''; foreach (['name' => 'Name', 'company' => 'Company', 'title' => 'Job title', 'email' => 'Email', 'phone' => 'Phone', 'allergy' => 'Allergies'] as $k => $l) $o .= '<label>' . $l . '<input name="' . $k . '" maxlength="120"' . ($k === 'name' ? ' required' : '') . ($k === 'email' ? ' type="email"' : '') . ' value="' . h($g[$k] ?? '') . '"></label>'; return $o . '<label>Food<select name="diet">' . options(DIETS, $g['diet'] ?? '') . '</select></label>'; }
