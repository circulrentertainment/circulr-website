<?php
// Every deal, from first contact to money received.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = deal((int)post('id', 10));
    $to = post('stage', 12);
    if ($d && in_array($to, DEAL_STAGES, true)) redirect_after_stage($d, $to);
    redirect('deals', array_intersect_key($_GET, ['f' => 1, 't' => 1, 's' => 1]));
}
$f = in_array($_GET['f'] ?? '', array_merge(DEAL_STAGES, ['open', 'all']), true) ? $_GET['f'] : 'open';
$t = isset(DEAL_TYPES[$_GET['t'] ?? '']) ? $_GET['t'] : '';
$s = clean_text($_GET['s'] ?? '', 80);
$all = array_filter(deal_rows(), function ($d) use ($t, $s) {
    if ($t !== '' && $d['type'] !== $t) return false;
    return $s === '' || mb_stripos(implode(' ', [$d['title'], $d['client'], $d['contact'], $d['email'], $d['phone'], $d['city'], $d['venue'], deal_names($d)]), $s) !== false;
});
$count = array_fill_keys(DEAL_STAGES, 0);
$fee = $margin = array_fill_keys(DEAL_STAGES, 0.0);
foreach ($all as $d) { $count[$d['stage']]++; $fee[$d['stage']] += $d['client_fee']; $margin[$d['stage']] += $d['margin']; }
$open = ['Enquiry', 'Quoted', 'Confirmed', 'Done'];
$rows = array_filter($all, function ($d) use ($f, $open) { return $f === 'all' || ($f === 'open' ? in_array($d['stage'], $open, true) : $d['stage'] === $f); });
if ($f === 'open') uasort($rows, function ($a, $b) use ($open) { return array_search($a['stage'], $open, true) <=> array_search($b['stage'], $open, true) ?: strcmp((string)($a['event_date'] ?: '9999'), (string)($b['event_date'] ?: '9999')); });
$keep = array_filter(['t' => $t, 's' => $s], 'strlen');
page_start('Deals', 'deals');
echo head_row('FROM FIRST CONTACT TO MONEY RECEIVED', 'Deals', btn(url('calendar'), 'Artist calendar') . btn(url('deal_edit'), '+ New deal', true));
?>
<div class="stages" role="group" aria-label="Deals by stage"><?php foreach (['Enquiry', 'Quoted', 'Confirmed', 'Done', 'Paid'] as $x): ?>
  <a class="stage<?= $f === $x ? ' on" aria-current="true' : '' ?>" href="<?= h(url('deals', ['f' => $x] + $keep)) ?>"><span><?= $x ?></span><b><?= $count[$x] ?></b><small><?= $fee[$x] > 0 ? money($fee[$x]) : 'No fees yet' ?></small></a><?php endforeach; ?></div>
<div class="filters">
  <?php foreach (['open' => 'Open', 'all' => 'All', 'Lost' => 'Lost'] as $k => $l) echo '<a class="pill' . ($f === $k ? ' on' : '') . '" href="' . h(url('deals', ['f' => $k] + $keep)) . '">' . $l . ' (' . ($k === 'Lost' ? $count['Lost'] : ($k === 'all' ? count($all) : array_sum(array_intersect_key($count, array_flip($open))))) . ')</a>'; ?>
  <span class="gap"></span>
  <?php foreach (['' => 'Every kind'] + ['show' => 'Shows', 'brand' => 'Brand campaigns', 'other' => 'Other'] as $k => $l) echo '<a class="pill' . ($t === $k ? ' on' : '') . '" href="' . h(url('deals', array_filter(['f' => $f, 't' => $k, 's' => $s], 'strlen'))) . '">' . $l . '</a>'; ?>
  <form class="filters" method="get"><input type="hidden" name="p" value="deals"><input type="hidden" name="f" value="<?= h($f) ?>"><input type="hidden" name="t" value="<?= h($t) ?>"><label class="inline"><span class="sr">Search deals</span><input name="s" value="<?= h($s) ?>" placeholder="Artist, client, city…"></label><button class="btn sm" type="submit">Search</button></form>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $all ? 'No deals here.' : 'No deals yet. Website bookings come in here by themselves, or add one with “+ New deal”.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Deal</th><th scope="col">Date</th><th scope="col">Stage</th><th scope="col" class="r">Client fee</th><th scope="col" class="r">Artist fee</th><th scope="col" class="r">Your margin</th></tr></thead><tbody>
<?php $sum = [0.0, 0.0, 0.0]; foreach ($rows as $d): $sum[0] += $d['client_fee']; $sum[1] += $d['artist_fee']; $sum[2] += $d['margin']; $past = $d['stage'] === 'Confirmed' && $d['event_date'] && ($d['end_date'] ?: $d['event_date']) < date('Y-m-d'); ?>
<tr><td><a href="<?= h(url('deal', ['id' => $d['id']])) ?>"><b><?= h(deal_label($d)) ?></b></a><br><span class="muted small"><?= h(implode(' · ', array_filter([$d['title'] !== '' ? deal_names($d) : '', $d['title'] !== '' ? $d['client'] : '', $d['city'], $d['booking_id'] ? 'From the website' : ($d['contact_id'] ? 'From Outreach' : '')], 'strlen'))) ?></span></td>
<td class="nowrap"><?= h(deal_dates($d)) ?><?= $d['type'] === 'brand' && ($c = deal_checks_done($d)) && in_array($d['stage'], ['Confirmed', 'Done', 'Paid'], true) ? '<br><span class="small muted">Campaign ' . $c[0] . ' of ' . $c[1] . ' done</span>' : '' ?></td>
<td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><label class="sr" for="ds<?= (int)$d['id'] ?>">Stage</label><select class="stagesel" id="ds<?= (int)$d['id'] ?>" name="stage" data-autosubmit><?php foreach (DEAL_STAGES as $x) echo '<option' . ($x === $d['stage'] ? ' selected' : '') . '>' . $x . '</option>'; ?></select><noscript><button class="btn sm" type="submit">Save</button></noscript></form><?= $past ? '<span class="small neg">Date has passed: mark it Done</span>' : (deal_busy($d) === 'hold' ? '<span class="small muted">Date on hold</span>' : '') ?></td>
<td class="r"><?= $d['client_fee'] > 0 ? money($d['client_fee']) : '—' ?></td><td class="r"><?= $d['artist_fee'] > 0 ? money($d['artist_fee']) : '—' ?></td><td class="r"><b<?= $d['margin'] < 0 ? ' class="neg"' : '' ?>><?= $d['client_fee'] > 0 ? money($d['margin']) : '—' ?></b><?= $d['client_fee'] > 0 ? '<br><span class="muted small">' . round($d['margin'] / $d['client_fee'] * 100) . '%</span>' : '' ?></td></tr>
<?php endforeach; ?></tbody><tfoot><tr><th scope="row" colspan="3">Total of <?= count($rows) ?></th><td class="r"><?= money($sum[0]) ?></td><td class="r"><?= money($sum[1]) ?></td><td class="r"><b><?= money($sum[2]) ?></b></td></tr></tfoot></table></div><?php endif; ?>
</section>
<p class="hint">Fees here are before GST. New website bookings<?= erp_user() ? '' : ' and replies to your Outreach emails' ?> come in by themselves as enquiries. A deal that is Done moves to Paid when its invoice is paid.</p>
<?php
page_end();
