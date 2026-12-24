<?php
$money = sees_money(); $v = get('v') ?: 'month'; $who = get('who'); $st = get('st'); $ps = (int)get('partner'); $today = date('Y-m-d');
$mon = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', get('m')) ? get('m') : date('Y-m'); $keep = array_filter(['who' => $who, 'st' => $st, 'partner' => $ps ?: '']);
$f = '1'; $a = []; if ($who !== '') { $f .= ' AND d.owner_id = ?'; $a[] = $who === 'me' ? me()['id'] : (int)$who; } if ($ps) { $f .= ' AND d.partner_id = ?'; $a[] = $ps; }
$show = function ($L) use ($st) { return array_values(array_filter($L, function ($d) use ($st) { return $st === '' || ($st === 'open' ? $d['status'] !== 'Done' : delivery_state($d) === $st); })); };
page('Deliveries', 'deliveries', 'Deliver', $money ? btn(eu('deliveries'), 'Add a one-off', true) : '');
echo tabs('deliveries', $keep, ['month' => 'Month', 'list' => 'Season list'], $v) . '<form method="get" class="filters"><input type="hidden" name="p" value="deliveries"><input type="hidden" name="v" value="' . h($v) . '"><input type="hidden" name="m" value="' . h($mon) . '"><label>Who<select name="who" data-auto><option value="">Everyone</option><option value="me"' . ($who === 'me' ? ' selected' : '') . '>Me</option>' . options(choices('users'), $who, true) . '</select></label><label>Sponsor<select name="partner" data-auto><option value="">All</option>' . options(choices('partners'), $ps, true) . '</select></label><label>Status<select name="st" data-auto><option value="">All</option>' . options(['open' => 'Not done', 'Late' => 'Late', 'Waiting for approval' => 'Waiting for approval', 'Done' => 'Done'], $st, true) . '</select></label><noscript><button class="btn sm">Show</button></noscript></form>';
if ($v === 'list') echo '<section class="card">' . tbl(['Delivery', 'Sponsor', 'Due', 'Who', 'Status'], delivery_rows($show(season_deliveries(null, $f, $a))), 'Nothing matches.') . '</section>';
else {
    $first = $mon . '-01'; $last = date('Y-m-t', strtotime($first)); $D = [];
    $L = $show(q("SELECT d.*, r.category FROM {deliveries} d LEFT JOIN {rights} r ON r.id = d.right_id WHERE d.gone IS NULL AND d.due BETWEEN ? AND ? AND ($f) ORDER BY d.due, d.id", array_merge([$first, $last], $a))->fetchAll());
    foreach ($L as $d) $D[$d['due']][] = $d; $E = []; foreach (rows('events', 'date BETWEEN ? AND ?', [$first, $last]) as $e) $E[$e['date']][] = $e;
    echo '<section class="card"><div class="mh">' . a(u('deliveries', ['m' => date('Y-m', strtotime("$first -1 month"))] + $keep), '‹ ' . date('M', strtotime("$first -1 month")), 'btn sm') . '<h2>' . date('F Y', strtotime($first)) . '</h2>' . a(u('deliveries', ['m' => date('Y-m', strtotime("$first +1 month"))] + $keep), date('M', strtotime("$first +1 month")) . ' ›', 'btn sm') . '</div><div class="cal">';
    foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $w) echo '<b>' . $w . '</b>';
    for ($i = 1; $i < (int)date('N', strtotime($first)); $i++) echo '<div class="out"></div>';
    for ($i = 1; $i <= (int)substr($last, 8); $i++) { $k = $mon . '-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT); $x = $D[$k] ?? []; echo '<div class="' . ($k === $today ? 'now ' : '') . ($x || isset($E[$k]) ? '' : 'none') . '"><span>' . $i . '<em> ' . date('D', strtotime($k)) . '</em></span>'; foreach ($E[$k] ?? [] as $e) echo a(u('event', ['id' => $e['id']]), $e['name'], 'evt'); foreach (array_slice($x, 0, 4) as $d) echo a(u('delivery', ['id' => $d['id']]), $d['title'], 'dv ' . strtolower(explode(' ', delivery_state($d))[0])); if (count($x) > 4) echo '<small>' . a(u('deliveries', ['v' => 'list'] + $keep), '+' . (count($x) - 4) . ' more') . '</small>'; echo '</div>'; }
    echo '</div>' . ($L || $E ? '' : empty_box('Nothing this month.')) . '</section>';
}
page_end();
