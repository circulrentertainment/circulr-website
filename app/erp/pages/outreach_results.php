<?php
// Which artists, categories and wording get the most replies. Real emails only, never tests.
$per = period_get('all');
$rows = q("SELECT c.artist_name, c.category, c.followups, IF(c.status IN ('Bounced', 'You took over'), NULL, c.reply_at) reply_at, c.wording_id, w.subject, w.intro FROM outreach_contacts c LEFT JOIN outreach_wordings w ON w.id = c.wording_id
    WHERE c.test = 0 AND c.sent_at IS NOT NULL AND c.sent_at BETWEEN ? AND ?", [$per['a'] . ' 00:00:00', $per['b'] . ' 23:59:59'])->fetchAll();
$group = function (callable $key) use ($rows): array {
    $g = [];
    foreach ($rows as $r) {
        $k = $key($r);
        if (!isset($g[$k])) $g[$k] = [0, 0, $r];
        $g[$k][0]++;
        if ($r['reply_at']) $g[$k][1]++;
    }
    uasort($g, function ($a, $b) { return $b[1] / $b[0] <=> $a[1] / $a[0] ?: $b[0] <=> $a[0]; });
    return $g;
};
$n = count($rows);
$rep = count(array_filter($rows, function ($r) { return (bool)$r['reply_at']; }));
$pct = function (int $a, int $b): string { return $b ? rtrim(rtrim(number_format($a / $b * 100, 1), '0'), '.') . '%' : '—'; };
$won = q("SELECT SUM(d.stage IN ('Confirmed','Done','Paid')) won, COUNT(*) n FROM erp_deals d JOIN outreach_contacts c ON c.id = d.contact_id WHERE c.sent_at BETWEEN ? AND ?", [$per['a'] . ' 00:00:00', $per['b'] . ' 23:59:59'])->fetch();
$first = count(array_filter($rows, function ($r) { return $r['reply_at'] && (int)$r['followups'] === 0; }));
$table = function (string $title, string $head, array $g, callable $name, string $hint = '') use ($pct) {
    echo '<section class="card flush"><div class="card-h"><h2>' . $title . '</h2></div><div class="tw"><table class="t"><thead><tr><th scope="col">' . $head . '</th><th scope="col" class="r">Brands emailed</th><th scope="col" class="r">Replied</th><th scope="col" class="r">Reply rate</th><th scope="col"><span class="sr">Chart</span></th></tr></thead><tbody>';
    foreach ($g as $k => [$s, $r, $x]) echo '<tr><td>' . $name((string)$k, $x) . '</td><td class="r">' . $s . '</td><td class="r">' . $r . '</td><td class="r"><b>' . $pct($r, $s) . '</b>' . ($s < 20 ? '<br><span class="small muted">Too few to judge</span>' : '') . '</td><td class="bar-c"><span class="hb-t"><i style="width:' . round($r / $s * 100, 1) . '%"></i></span></td></tr>';
    echo '</tbody></table></div>' . ($hint !== '' ? '<p class="card-f hint">' . $hint . '</p>' : '') . '</section>';
};
page_start('Outreach results', 'outreach');
echo head_row('WHAT GETS REPLIES', 'Outreach results', btn(url('outreach_tests'), 'A/B tests') . btn(url('outreach'), 'Back to Outreach'));
echo period_card('outreach_results', $per);
if (!$rows): ?><section class="card"><p class="empty">No real emails sent <?= $per['key'] === 'all' ? 'yet. Test emails are not counted' : 'in this period' ?>. Results show up here once brands start getting your emails.</p></section><?php else: ?>
<div class="kpis"><div class="kpi dark"><div class="lab">Reply rate</div><div class="val"><?= $pct($rep, $n) ?></div><div class="sub"><?= $rep ?> of <?= $n ?> brands</div></div><div class="kpi"><div class="lab">Replied to the first email</div><div class="val"><?= $first ?></div><div class="sub"><?= $rep - $first ?> after a follow-up</div></div><div class="kpi"><div class="lab">Became deals</div><div class="val"><?= (int)$won['won'] ?></div><div class="sub">Confirmed, of <?= (int)$won['n'] ?> in your deals</div></div></div>
<?php if ($n < 50): ?><div class="flash warn">Only <?= $n ?> brand<?= $n === 1 ? ' has' : 's have' ?> been emailed so far. Treat this as an early hint: one more reply can change the order.</div><?php endif;
$table('By artist', 'Artist', $group(function ($r) { return $r['artist_name']; }), function ($k) { return '<b>' . h($k) . '</b>'; });
$table('By brand category', 'Category', $group(function ($r) { return $r['category'] !== '' ? $r['category'] : 'No category'; }), function ($k) { return '<b>' . h($k) . '</b>'; });
$table('By wording', 'First email', $group(function ($r) { return (string)(int)$r['wording_id']; }), function ($k, $x) { return $k === '0' ? '<span class="muted">Sent before the wording was tracked</span>' : '<b>' . h($x['subject']) . '</b><details><summary class="small">See the opening</summary><p class="small pre">' . h($x['intro']) . '</p></details>'; }, 'A fair test changes one thing at a time, on similar brands, with at least 20 to 30 brands for each wording.');
endif;
page_end();
