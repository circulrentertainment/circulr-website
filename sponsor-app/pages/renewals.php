<?php
$H = partner_health(); $G = ['Next 30 days' => [], '31 to 60 days' => [], '61 to 90 days' => [], 'Later' => [], 'Already ended' => []]; $risk = 0;
foreach (renewals() as $r) { $k = $r['days'] < 0 ? 'Already ended' : ($r['days'] <= 30 ? 'Next 30 days' : ($r['days'] <= 60 ? '31 to 60 days' : ($r['days'] <= 90 ? '61 to 90 days' : 'Later'))); $G[$k][] = $r; if ($r['days'] >= 0 && $r['days'] <= 90) $risk += $r['c']['value']; }
page('Renewals', 'renewals', 'Sponsors');
echo '<div class="tiles">' . tile('Ending in 90 days', short($risk), n_of(count($G['Next 30 days']) + count($G['31 to 60 days']) + count($G['61 to 90 days']), 'contract')) . '</div>';
foreach ($G as $k => $list) { if (!$list) continue; $R = [];
    foreach ($list as $r) { $c = $r['c']; $x = $H[(int)$r['p']['id']];
        $R[] = [partner_link($r['p']['id']) . '<small class="sub">' . a(u('contract', ['id' => $c['id']]), $c['title']) . '</small>', h(day($c['end_on'])) . '<br><small>' . h(ago($c['end_on'])) . '</small>', health_chip($x['score']) . ($x['why'] ? '<br><small>' . h(implode(', ', array_slice($x['why'], 0, 2))) . '</small>' : ''), money((float)$c['value']), form_open('renewal', ['id' => $c['id']], 'inl') . '<select name="renewal" data-auto aria-label="Renewal">' . options(['Not started', 'Talking', 'Offer sent', 'Renewed', 'Not renewing'], $c['renewal'] ?: 'Not started') . '</select></form>', a(u('report', ['partner' => $r['p']['id'], 'season' => $c['season']]), 'Report', 'btn sm') . (in_array($c['renewal'], ['Offer sent', 'Renewed', 'Not renewing'], true) ? '' : form_open('renew', ['id' => $c['id']], 'inl') . '<label class="upl">+<input name="up" value="10" size="2" inputmode="numeric" aria-label="Change in price, percent">%</label><button class="btn sm pri">Make the offer</button></form>')]; }
    echo '<section class="card"><h2>' . h($k) . '</h2>' . tbl(['Sponsor', 'Ends', 'Health', '>Value', 'Renewal', ''], $R) . '</section>'; }
if (!array_filter($G)) echo empty_box('Signed contracts show here by the day they end.');
page_end();
