<?php
$id = (int)get('id'); $a = asset_stats()[$id] ?? null; if (!$a) { need(null); }
page($a['name'], 'inventory', a(u('inventory'), 'Inventory') . ' / ' . h($a['category']), btn(eu('assets', $id), 'Edit', true));
echo '<div class="tiles">' . tile('Sold', $a['sold'] . ' of ' . $a['total']) . tile('In proposals', (string)$a['held']) . tile('Free', (string)$a['free']) . tile('Signed value', short($a['worth'])) . '</div>'; $R = [];
foreach (asset_days($a) as $x) $R[] = [h($x['name']), $a['unit'] === 'event' ? h(day($x['date'])) : '', bar($x['n'], (int)$a['capacity'], $x['n'] > $a['capacity'] ? 'late' : ''), $x['n'] . ' of ' . (int)$a['capacity'] . ($x['n'] > $a['capacity'] ? ' ' . chip('Oversold', 'late') : ''), h(implode(', ', array_unique($x['who'])) ?: '—')];
echo '<section class="card"><h2>Where it is used</h2>' . tbl(['When', 'Date', 'Full', 'Sold', 'Sponsors'], $R, 'Add events for this season to see where it is used.') . '</section>';
if ($a['details']) echo '<section class="card"><h2>Details</h2><p>' . nl2br(h($a['details'])) . '</p></section>';
page_end();
