<?php
// What the monthly follower check found. Owner only.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    count_decide(post('link', 150), post('day', 10), post('act') === 'use');
    flash(post('act') === 'use' ? 'Updated everywhere.' : 'Left out. The old number stays.');
    redirect('outreach_counts');
}
$links = count_links(); $all = [];
foreach (q('SELECT * FROM outreach_counts ORDER BY day DESC')->fetchAll() as $r) $all[$r['link']][] = $r;
$held = []; $rows = []; $none = [];
foreach ($links as $k => [$name, $where, $u]) {
    $l = $all[$k] ?? [];
    foreach ($l as $r) if ((int)$r['held'] === 1) $held[] = [$name, $where, $u, $r];
    $ok = array_values(array_filter($l, function ($r) { return !(int)$r['held']; }));
    if ($ok) $rows[] = [$name, $where, $u, $ok[0]];
    if (!$ok || $ok[0]['day'] < date('Y-m-d', strtotime('-40 days'))) $none[] = '<a href="' . h($u) . '" target="_blank" rel="noopener">' . h($name) . ' (' . $where . ')</a>';
}
$ver = (int)or_get('version'); $n = function (array $r): string { return count_short((int)$r['n'], $r['link'][0] === 'y'); };
$moved = count(array_filter($rows, function ($x) use ($n) { return $x[3]['was'] !== '' && $x[3]['was'] !== $n($x[3]); }));
page_start('Follower counts', 'outreach');
echo head_row('ARTISTS', 'Follower counts', btn(url('outreach_artists'), 'Back to artists') . btn(url('outreach_sheets'), 'Quote Sheets')) . pf_auto();
if ($ver < COUNT_SCRIPT) echo '<div class="flash warn">One step is left: paste version ' . COUNT_SCRIPT . ' of the script into the outreach Gmail. The follower counts come in through it.</div>';
?>
<p class="lead">On the 1st of each month, every artist’s Instagram and YouTube is checked. New numbers go into Manage Artists, profile PDFs, emails that haven’t gone yet, quote sheets and your Google Sheet.</p>
<section class="card"><p><?= or_get('counts_at') !== '' ? h('Last check: ' . nice_date(substr(or_get('counts_at'), 0, 10)) . '. ' . count($rows) . ' of ' . count($links) . ' profiles have a count, ' . $moved . ' changed.') : 'No check has come in yet.' ?></p></section>
<?php if ($held): ?><section class="card flush"><div class="card-h"><h2>Please check these</h2></div><p class="or-pad hint qs-in">The number moved more than usual, so it isn’t used yet. Open the profile to see if it’s right.</p><div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col">Was</th><th scope="col">Now</th><th scope="col">Checked</th><th scope="col"><span class="sr">Decide</span></th></tr></thead><tbody>
<?php foreach ($held as [$name, $where, $u, $r]): ?><tr><th scope="row"><a href="<?= h($u) ?>" target="_blank" rel="noopener"><?= h($name) ?></a><br><span class="small muted"><?= h($where) ?></span></th><td><?= h($r['was']) ?></td><td><b><?= h($n($r)) ?></b></td><td class="nowrap"><?= h(nice_date($r['day'])) ?></td><td><form method="post" class="row-actions"><?= csrf_field() ?><input type="hidden" name="link" value="<?= h($r['link']) ?>"><input type="hidden" name="day" value="<?= h($r['day']) ?>"><button class="btn sm pri" name="act" value="use">Use it</button><button class="btn sm" name="act" value="leave">Keep the old one</button></form></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if ($none): ?><section class="card"><details><summary><?= count($none) ?> without a recent count</summary><p class="or-pad">Their numbers stay as they were. A private or renamed profile can’t be read, so check that the link is right.</p><p><?= implode(', ', $none) ?></p></details></section><?php endif; ?>
<section class="card flush"><?php if (!$rows): ?><p class="empty">Counts show here after the first check.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col">Where</th><th scope="col">Before</th><th scope="col">Now</th><th scope="col">Checked</th></tr></thead><tbody>
<?php foreach ($rows as [$name, $where, $u, $r]): $now = $n($r); ?><tr><th scope="row"><?= h($name) ?></th><td><a href="<?= h($u) ?>" target="_blank" rel="noopener"><?= h($where) ?></a></td><td><?= h($r['was']) ?: '—' ?></td><td><?= $r['was'] !== '' && $r['was'] !== $now ? '<b>' . h($now) . '</b>' : h($now) ?></td><td class="nowrap"><?= h(nice_date($r['day'])) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end(['profile.js']);
