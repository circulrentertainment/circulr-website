<?php
$m = me(); $today = date('Y-m-d'); $first = explode(' ', $m['name'])[0]; $hr = (int)date('G');
page(($hr < 12 ? 'Good morning, ' : ($hr < 17 ? 'Good afternoon, ' : 'Good evening, ')) . $first, 'home', h(date('l, j F Y')), sees_money() ? btn(u('reader'), 'Read a contract') . btn(eu('deals'), 'New deal', true) : '');
if (sees_money() && setting('demo') === '1') echo '<p class="flash info">You are looking at dummy data: none of these brands or people are real.' . (is_owner() ? ' ' . a(u('settings', ['v' => 'data']), 'Clear it when you’re ready') : '') . '</p>';
$mine = q("SELECT d.*, r.category FROM {deliveries} d LEFT JOIN {rights} r ON r.id = d.right_id WHERE d.gone IS NULL AND d.status <> 'Done' AND d.due <= ?" . (sees_money() ? '' : ' AND d.owner_id = ' . (int)$m['id']) . ' ORDER BY d.due LIMIT 9', [date('Y-m-d', strtotime('+7 days'))])->fetchAll();
if (sees_money()) {
    $H = partner_health(); $all = $done = $late = 0; $value = 0.0; $n = 0;
    foreach ($H as $x) { $all += $x['due']; $done += min($x['done'], $x['due']); $late += $x['late']; $value += $x['value']; if ($x['contract']) $n++; }
    $ren = array_filter(renewals(), function ($r) { return $r['days'] >= 0 && $r['days'] <= 120 && !in_array($r['c']['renewal'], ['Renewed', 'Not renewing'], true); });
    $rv = 0; foreach ($ren as $r) $rv += $r['c']['value'];
    $V = deal_values(); $pipe = $fore = 0; $open = 0; foreach (rows('deals', "stage IN ('Lead','Contacted','Proposal','Negotiation')") as $d) { $v = (float)($V[$d['id']] ?? 0); $pipe += $v; $fore += $v * STAGES[$d['stage']] / 100; $open++; }
    $owed = $od = 0; foreach (invoice_sums() as $i) { $owed += $i['left']; if ($i['state'] === 'Overdue') $od += $i['left']; }
    echo '<div class="tiles">' . tile('Signed for ' . season(), short($value), n_of($n, 'sponsor'), u('contracts'))
        . tile('Due and delivered', $all ? round($done / $all * 100) . '%' : '—', $late ? n_of($late, 'delivery', 'deliveries') . ' late' : 'nothing late', u('deliveries'))
        . tile('Up for renewal', short($rv), n_of(count($ren), 'contract') . ' in 120 days', u('renewals'))
        . tile('Open pipeline', short($pipe), short($fore) . ' likely, ' . n_of($open, 'deal'), u('pipeline'))
        . tile('To be paid', short($owed), $od > 0 ? short($od) . ' overdue' : 'nothing overdue', u('invoices')) . '</div>';
    $A = alerts();
    echo '<div class="two wide"><section class="card"><h2>Needs someone <small>' . count($A) . '</small></h2>';
    if (!$A) echo empty_box('All clear. Nothing is late, oversold or waiting.');
    else { echo '<ul class="alerts">'; foreach ($A as $i => $x) echo '<li class="l' . $x[0] . ($i > 7 ? ' more' : '') . '"><i aria-hidden="true"></i><span>' . h($x[1]) . '</span>' . a($x[2], $x[3], 'btn sm') . '</li>'; echo '</ul>' . (count($A) > 8 ? '<button type="button" class="link" data-more>Show all ' . count($A) . '</button>' : ''); }
    echo '</section><section class="card"><h2>Sponsor health</h2><div class="hl">';
    $L = array_filter($H, function ($x) { return $x['score'] !== null; }); uasort($L, function ($a, $b) { return $a['score'] <=> $b['score']; });
    foreach (array_slice($L, 0, 7, true) as $x) echo '<div>' . partner_link($x['p']['id']) . health_chip($x['score']) . '<small>' . h($x['why'][0] ?? 'On track') . '</small></div>';
    echo ($L ? '' : empty_box('Sponsors show here once a contract is signed.')) . '</div></section></div>';
}
echo '<section class="card"><h2>' . (sees_money() ? 'Due this week' : 'Yours to deliver') . '</h2>' . tbl(['Delivery', 'Sponsor', 'Due', 'Who', 'Status'], delivery_rows($mine), 'Nothing is due in the next seven days.') . '</section>';
$T = rows('tasks', 'done_at IS NULL' . (sees_money() ? '' : ' AND owner_id = ' . (int)$m['id']), [], 'due LIMIT 6');
echo '<div class="two"><section class="card"><h2>Tasks ' . a(u('tasks'), 'All tasks', 'more') . '</h2>' . ($T ? '' : empty_box('No open tasks.')) . '<ul class="todo">';
foreach ($T as $t) echo '<li>' . do_btn('task_done', ['id' => $t['id']], '<span class="sr">Done: ' . h($t['title']) . '</span>', 'tick') . '<span>' . a(eu('tasks', $t['id']), $t['title']) . '<small class="' . ($t['due'] < $today ? 'late' : '') . '">' . h(ago($t['due'])) . ' · ' . h(name_of('users', $t['owner_id']) ?: 'no one yet') . '</small></span></li>';
echo '</ul></section><section class="card"><h2>Next events ' . a(u('events'), 'All events', 'more') . '</h2><ul class="ev">';
$E = rows('events', 'date >= ?', [$today], 'date, time LIMIT 4');
foreach ($E as $e) { [$s, $g] = seat_count((int)$e['id']); echo '<li><time><b>' . date('j', strtotime($e['date'])) . '</b>' . date('M', strtotime($e['date'])) . '</time><span>' . a(u('event', ['id' => $e['id']]), $e['name'], 'main') . '<small>' . h($e['venue'] . ', ' . $e['city']) . ' · ' . $g . ' of ' . $s . ' seats named</small></span></li>'; }
echo '</ul>' . ($E ? '' : empty_box('No events planned yet.')) . '</section></div>';
page_end();
