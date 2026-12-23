<?php
// Commission earned on purchase bills, as income.
$per = period_get('all');
$rows = commission_rows($per['a'], $per['b']);
$total = 0.0; $held = 0.0; $due = 0.0;
foreach ($rows as $r) {
    $total += (float)$r['commission'];
    $held += commission_held($r);
    if ($r['commission_mode'] === 'separate' && !$r['commission_got']) $due += (float)$r['commission'];
}
$how = function (array $r): string { return $r['commission_mode'] === 'deduct' ? 'Kept back from the bill' : ($r['commission_got'] ? 'Received ' . nice_date($r['commission_got']) : 'To collect'); };
$pct = function (array $r): string { return (float)$r['commission_rate'] > 0 ? rtrim(rtrim((string)$r['commission_rate'], '0'), '.') . '%' : 'Custom'; };
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-commission-' . $per['file'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', ['Bill no', 'Date', 'Vendor', 'Bill before GST', 'Rate', 'Commission', 'How'])) . "\r\n");
    foreach ($rows as $r) fwrite($out, implode(',', array_map('csv_cell', [invoice_label($r), $r['inv_date'], $r['party_name'], $r['taxable'], $pct($r), $r['commission'], $how($r)])) . "\r\n");
    exit;
}
page_start('Commission income', 'commissions');
echo head_row('INCOME · EARNED ON PURCHASE BILLS', 'Commission', '<a class="btn" href="' . h(url('commissions', ['csv' => 1] + $per['q'])) . '">Download (CSV)</a>' . btn(url('bills'), 'Go to purchase bills'));
echo period_bar('commissions', $per);
?>
<div class="kpis">
  <div class="kpi dark"><div class="lab">Commission earned</div><div class="val"><?= money($total) ?></div><div class="sub"><?= h($per['label']) ?> · <?= count($rows) ?> bill<?= count($rows) === 1 ? '' : 's' ?></div></div>
  <div class="kpi"><div class="lab">Kept back from bills</div><div class="val"><?= money($held) ?></div><div class="sub">You paid the vendor this much less</div></div>
  <div class="kpi"><div class="lab">Still to collect</div><div class="val"><?= money($due) ?></div><div class="sub">Paid to you separately, not received yet</div></div>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No commission <?= $per['key'] === 'all' ? 'yet. Open a purchase bill and set your commission there.' : 'in this period.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Bill</th><th scope="col">Date</th><th scope="col">Vendor</th><th scope="col" class="r">Bill before GST</th><th scope="col" class="r">Rate</th><th scope="col" class="r">Commission</th><th scope="col">How</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>#commission"><?= h(invoice_label($r)) ?></a></td><td><?= h(nice_date($r['inv_date'])) ?></td><td><?= h($r['party_name']) ?></td>
<td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= h($pct($r)) ?></td><td class="r"><b><?= money((float)$r['commission']) ?></b></td><td><?= h($how($r)) ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><th scope="row" colspan="5">Total</th><td class="r"><b><?= money($total) ?></b></td><td></td></tr></tfoot></table></div><?php endif; ?>
</section>
<p class="hint">Commission you earn for a service normally carries GST, and the vendor may need a tax invoice for it. This page records the income only and adds no GST: check with your CA.</p>
<?php
page_end();
