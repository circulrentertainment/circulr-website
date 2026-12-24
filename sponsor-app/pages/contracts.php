<?php
$R = []; $late = date('Y-m-d');
foreach (rows('contracts', 'season = ? OR status <> ?', [season(), 'Signed'], 'end_on') as $c) $R[] = [a(u('contract', ['id' => $c['id']]), $c['title'], 'main') . '<br><small>' . n_of((int)val('SELECT COUNT(*) FROM {rights} WHERE contract_id = ? AND gone IS NULL', [$c['id']]), 'right') . '</small>', partner_link($c['partner_id']), h(day($c['start_on'], false) . ' – ' . day($c['end_on'])), chip($c['status']), h($c['exclusive'] ?: '—'), money((float)$c['value'])];
page('Contracts', 'contracts', 'Sponsors', btn(eu('contracts'), 'Add by hand') . btn(u('reader'), 'Read a contract', true));
echo '<section class="card">' . tbl(['Contract', 'Sponsor', 'Term', 'Status', 'Exclusive', '>Value'], $R, 'No contracts this season.', btn(u('reader'), 'Read a contract', true)) . '</section>';
page_end();
