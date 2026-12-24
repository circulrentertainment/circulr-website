<?php
$H = partner_health(); $t = get('v') ?: 'all'; $R = [];
page('Sponsors', 'partners', 'Sponsors', btn(eu('partners'), 'Add a sponsor', true));
echo tabs('partners', [], ['all' => 'All', 'Active' => 'Active', 'Prospect' => 'Prospects', 'Paused' => 'Paused', 'Past' => 'Past'], $t);
foreach ($H as $id => $x) { $p = $x['p']; if ($t !== 'all' && $p['status'] !== $t) continue;
    $R[] = [partner_link($id) . '<small class="sub">' . h($p['category'] . ($p['city'] !== '' ? ' · ' . $p['city'] : '')) . '</small>', chip($p['tier']), $x['all'] ? bar($x['done'], $x['all']) . '<small>' . $x['done'] . ' of ' . $x['all'] . ' delivered</small>' : '<span class="muted">No contract this season</span>', health_chip($x['score']) . ($x['why'] ? '<br><small>' . h($x['why'][0]) . '</small>' : ''), $x['ends'] ? h(day($x['ends'])) : '—', $x['value'] ? money($x['value']) : '—']; }
echo '<section class="card">' . tbl(['Sponsor', 'Tier', 'Season', 'Health', 'Contract ends', '>Value'], $R, 'No sponsors here yet.', btn(eu('partners'), 'Add a sponsor', true)) . '</section>';
page_end();
