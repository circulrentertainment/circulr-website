<?php
// The period picker: current or previous month, financial years (April to March), or any dates.
// Pages read it with period_get() and show it with period_bar(). Links carry $p['q'].

function fy_start_year(): int
{
    return (int)date('n') < 4 ? (int)date('Y') - 1 : (int)date('Y');
}

/** ['2026-27', '2026-04-01', '2027-03-31'] for the financial year starting in $y. */
function fy_range(int $y): array
{
    return [$y . '-' . sprintf('%02d', ($y + 1) % 100), $y . '-04-01', ($y + 1) . '-03-31'];
}

function period_month(string $ym): array
{
    $from = $ym . '-01';
    return [$from, date('Y-m-t', strtotime($from)), date('F Y', strtotime($from))];
}

/** GST quarters: 0 is the current one, 1 the one before. */
function period_quarter(int $back): array
{
    $first = intdiv((int)date('n') - 1, 3) * 3 + 1 - 3 * $back;
    $from = date('Y-m-d', mktime(0, 0, 0, $first, 1, (int)date('Y')));
    $to = date('Y-m-t', mktime(0, 0, 0, $first + 2, 1, (int)date('Y')));
    return [$from, $to, date('M', strtotime($from)) . ' to ' . date('M Y', strtotime($to))];
}

/**
 * The period asked for in the address. 'from' and 'to' are '' when open; 'a' and 'b' are always real
 * dates for the database. 'q' goes into links so other pages open on the same period.
 */
function period_get(string $default): array
{
    $isDate = function ($d): bool { return is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
    $isMonth = function ($m): bool { return is_string($m) && (bool)preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $m); };
    $key = is_string($_GET['per'] ?? null) ? $_GET['per'] : '';
    if ($key === '' && $isMonth($_GET['m'] ?? null)) $key = $_GET['m']; // older links
    $from = $to = '';
    $q = ['per' => $key];
    if ($key === 'custom') {
        $from = $isDate($_GET['from'] ?? null) ? $_GET['from'] : '';
        $to = $isDate($_GET['to'] ?? null) ? $_GET['to'] : '';
        if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
        if ($from === '' && $to === '') $key = $default;
        else {
            $q = ['per' => 'custom', 'from' => $from, 'to' => $to];
            $label = $from === '' ? 'Up to ' . nice_date($to) : ($to === '' ? 'From ' . nice_date($from) : ($from === $to ? nice_date($from) : nice_date($from) . ' to ' . nice_date($to)));
        }
    }
    if ($key !== 'custom') {
        if (!in_array($key, ['month', 'last', 'q0', 'q1', 'fy0', 'fy1', 'fy2', 'all'], true) && !$isMonth($key)) $key = $default;
        if ($key === 'all') $label = 'All dates';
        elseif ($key[0] === 'q') [$from, $to, $label] = period_quarter((int)$key[1]);
        elseif (strpos($key, 'fy') === 0) { [$l, $from, $to] = fy_range(fy_start_year() - (int)$key[2]); $label = 'FY ' . $l; }
        else {
            $ym = $key === 'month' ? date('Y-m') : ($key === 'last' ? date('Y-m', strtotime('first day of last month')) : $key);
            [$from, $to, $label] = period_month($ym);
            if ($ym === date('Y-m')) $key = 'month';
            elseif ($ym === date('Y-m', strtotime('first day of last month'))) $key = 'last';
        }
        $q = ['per' => $key];
    }
    return ['key' => $key, 'from' => $from, 'to' => $to, 'a' => $from !== '' ? $from : '1900-01-01', 'b' => $to !== '' ? $to : '9999-12-31',
        'label' => $label, 'q' => $q, 'one_month' => $from !== '' && $to === date('Y-m-t', strtotime($from)) && substr($from, 8) === '01',
        'file' => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-')];
}

/** The quick choices: each period's key and name. */
function period_quick(): array
{
    $y = fy_start_year();
    return ['month' => 'Current month', 'last' => 'Previous month', 'fy0' => 'FY ' . fy_range($y)[0], 'fy1' => 'FY ' . fy_range($y - 1)[0], 'fy2' => 'FY ' . fy_range($y - 2)[0], 'all' => 'All dates'];
}

/** The two small forms: any other month or quarter, and dates of your own. */
function period_forms(string $route, array $p, array $keep = []): string
{
    $y = fy_start_year();
    $hidden = '<input type="hidden" name="p" value="' . h($route) . '">';
    foreach ($keep as $k => $v) $hidden .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    $opts = '<option value="q0"' . ($p['key'] === 'q0' ? ' selected' : '') . '>This quarter (' . h(period_quarter(0)[2]) . ')</option>'
        . '<option value="q1"' . ($p['key'] === 'q1' ? ' selected' : '') . '>Previous quarter (' . h(period_quarter(1)[2]) . ')</option>';
    // Every month back to the start of the oldest year on offer.
    $found = in_array($p['key'], ['q0', 'q1'], true);
    for ($t = strtotime(date('Y-m-01') . ' -2 months'); $t >= strtotime(($y - 2) . '-04-01'); $t = strtotime(date('Y-m-d', $t) . ' -1 month')) {
        $sel = date('Y-m', $t) === $p['key'];
        $found = $found || $sel;
        $opts .= '<option value="' . date('Y-m', $t) . '"' . ($sel ? ' selected' : '') . '>' . date('F Y', $t) . '</option>';
    }
    if (!$found && preg_match('/^\d{4}-\d{2}$/', $p['key'])) { $found = true; $opts .= '<option value="' . h($p['key']) . '" selected>' . h($p['label']) . '</option>'; }
    return '<form class="filters" method="get">' . $hidden . '<label class="inline">More <select name="per" data-autosubmit' . ($found ? ' class="on"' : '') . '>'
        . ($found ? '' : '<option value="' . h($p['key'] === 'custom' ? 'all' : $p['key']) . '" selected>Other month or quarter…</option>') . $opts . '</select></label><noscript><button class="btn sm" type="submit">Show</button></noscript></form>'
        . '<form class="filters" method="get">' . $hidden . '<input type="hidden" name="per" value="custom">'
        . '<label class="inline">From <input type="date" name="from" value="' . h($p['from']) . '"></label><label class="inline">To <input type="date" name="to" value="' . h($p['to']) . '"></label>'
        . '<button class="btn sm" type="submit">Show dates</button></form>';
}

/** The same choices in one button, for pages that should stay uncluttered. */
function period_menu(string $route, array $p): string
{
    $o = '';
    foreach (period_quick() as $k => $l) $o .= '<a' . ($k === $p['key'] ? ' class="on" aria-current="true"' : '') . ' href="' . h(url($route, ['per' => $k])) . '">' . h($l) . '</a>';
    return '<details class="dh-menu" data-pop><summary class="btn" aria-label="' . h('Period: ' . $p['label']) . '">' . h($p['label']) . '</summary><div class="dh-pop">' . $o . '<div class="dh-more">' . period_forms($route, $p) . '</div></div></details>';
}

/** The picker: the quick choices in one row, with every other date behind one button. $keep holds the page's other choices (status, category), so they stay when the period changes. */
function period_bar(string $route, array $p, array $keep = []): string
{
    $keep = array_filter($keep, function ($v) { return (string)$v !== ''; });
    $o = '<section class="per" aria-label="Period"><div class="filters">';
    foreach (period_quick() as $k => $l) $o .= '<a class="pill' . ($k === $p['key'] ? ' on" aria-current="true' : '') . '" href="' . h(url($route, $keep + ['per' => $k])) . '">' . h($l) . '</a>';
    $other = !isset(period_quick()[$p['key']]);
    return $o . '</div><details class="dh-menu" data-pop><summary class="pill' . ($other ? ' on' : '') . '">' . h($other ? $p['label'] : 'Other dates') . '</summary><div class="dh-pop"><div class="dh-more">' . period_forms($route, $p, $keep) . '</div></div></details></section>';
}

/** The same choices all open in a card, as the Outreach results show them. */
function period_card(string $route, array $p, array $keep = []): string
{
    $keep = array_filter($keep, function ($v) { return (string)$v !== ''; });
    $o = '<section class="period" aria-label="Period"><div class="filters">';
    foreach (period_quick() as $k => $l) $o .= '<a class="pill' . ($k === $p['key'] ? ' on" aria-current="true' : '') . '" href="' . h(url($route, $keep + ['per' => $k])) . '">' . h($l) . '</a>';
    return $o . '</div><div class="filters">' . period_forms($route, $p, $keep) . '</div>'
        . '<p class="period-now">Showing <b>' . h($p['label']) . '</b>' . ($p['from'] !== '' && $p['to'] !== '' && $p['key'] !== 'custom' ? ' <span class="muted">(' . h(nice_date($p['from'])) . ' to ' . h(nice_date($p['to'])) . ')</span>' : '') . '</p></section>';
}
