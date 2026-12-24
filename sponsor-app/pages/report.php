<?php
$p = need(one('partners', (int)get('partner'))); $s = in_array(get('season'), season_list(), true) ? get('season') : season();
page('Season report', 'reports', a(u('partner', ['id' => $p['id']]), $p['name']), '<button type="button" class="btn pri" data-print>Print or save as PDF</button>');
echo '<section class="card noprint">' . share_row((int)$p['id'], site() . u('portal', ['k' => $p['token'], 'v' => 'report', 'season' => $s]), 'Your season report', 'Your season report is ready, with everything we delivered and the proof:') . '</section>' . season_report($p, $s); page_end();
