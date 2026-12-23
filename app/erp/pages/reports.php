<?php
$m = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : date('Y-m');
$from = $m . '-01';
$to = date('Y-m-t', strtotime($from));
$reg = function (string $kind) use ($from, $to): array {
    return q("SELECT i.*, COALESCE(NULLIF(i.bill_name, ''), p.name) party_name, IF(i.bill_name <> '', i.bill_gstin, p.gstin) party_gstin FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id
              WHERE i.kind = ? AND i.status IN ('issued','paid') AND i.inv_date BETWEEN ? AND ? ORDER BY i.inv_date, i.id", [$kind, $from, $to])->fetchAll();
};
$byRate = function (string $kind) use ($from, $to): array {
    return q("SELECT l.gst_rate, i.intra, SUM(l.amount) taxable, SUM(l.tax) tax FROM erp_invoice_lines l JOIN erp_invoices i ON i.id = l.invoice_id
              WHERE i.kind = ? AND i.status IN ('issued','paid') AND i.inv_date BETWEEN ? AND ? GROUP BY l.gst_rate, i.intra ORDER BY l.gst_rate", [$kind, $from, $to])->fetchAll();
};
$sales = $reg('sale');
$buys = $reg('purchase');

if (in_array($_GET['csv'] ?? '', ['sale', 'purchase'], true)) {
    $kind = $_GET['csv'];
    $rows = $kind === 'sale' ? $sales : $buys;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-' . ($kind === 'sale' ? 'sales' : 'purchases') . '-' . $m . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $head = [$kind === 'sale' ? 'Invoice no' : 'Bill no', 'Date', $kind === 'sale' ? 'Client' : 'Vendor', 'GSTIN', 'Place of supply', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total', 'TDS'];
    fwrite($out, implode(',', array_map('csv_cell', $head)) . "\r\n");
    foreach ($rows as $r) {
        fwrite($out, implode(',', array_map('csv_cell', [invoice_label($r), $r['inv_date'], $r['party_name'], $r['party_gstin'], $r['pos'] . '-' . state_name($r['pos']),
            $r['taxable'], $r['cgst'], $r['sgst'], $r['igst'], $r['total'], $r['tds']])) . "\r\n");
    }
    fclose($out);
    exit;
}

$tot = function (array $rows): array {
    $t = ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 0, 'tds' => 0];
    foreach ($rows as $r) foreach ($t as $k => $_) $t[$k] += (float)$r[$k];
    return $t;
};
$S = $tot($sales);
$P = $tot($buys);
$out = $S['cgst'] + $S['sgst'] + $S['igst'];
$claims = array_reverse(array_values(array_filter(expense_rows($from, $to), function ($r) { return $r['itc'] && (float)$r['gst'] > 0; })));
$X = ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'amount' => 0.0, 'total' => 0.0];
foreach ($claims as &$r) {
    $half = $r['gst_intra'] ? round((float)$r['gst'] / 2, 2) : 0.0;
    $r['cgst'] = $half;
    $r['sgst'] = $r['gst_intra'] ? round((float)$r['gst'] - $half, 2) : 0.0;
    $r['igst'] = $r['gst_intra'] ? 0.0 : (float)$r['gst'];
    foreach ($X as $k => $_) $X[$k] += (float)$r[$k];
}
unset($r);
$in = $P['cgst'] + $P['sgst'] + $P['igst'] + $X['cgst'] + $X['sgst'] + $X['igst'];

page_start('GST reports', 'reports');
echo head_row('MONTHLY SUMMARY FOR GST FILING', 'GST reports');
?>
<form class="filters" method="get"><input type="hidden" name="p" value="reports">
  <label class="inline">Month <input type="month" name="m" value="<?= h($m) ?>"></label><button class="btn sm" type="submit">Show</button>
  <a class="btn sm" href="<?= h(url('reports', ['m' => $m, 'csv' => 'sale'])) ?>">Download sales (CSV)</a>
  <a class="btn sm" href="<?= h(url('reports', ['m' => $m, 'csv' => 'purchase'])) ?>">Download purchases (CSV)</a>
</form>
<div class="kpis">
  <div class="kpi"><div class="lab">GST you charged (output)</div><div class="val"><?= money($out) ?></div><div class="sub">CGST <?= money($S['cgst']) ?> · SGST <?= money($S['sgst']) ?> · IGST <?= money($S['igst']) ?></div></div>
  <div class="kpi"><div class="lab">GST you paid (input credit)</div><div class="val"><?= money($in) ?></div><div class="sub">CGST <?= money($P['cgst'] + $X['cgst']) ?> · SGST <?= money($P['sgst'] + $X['sgst']) ?> · IGST <?= money($P['igst'] + $X['igst']) ?><?= $claims ? ' · includes ' . money($X['cgst'] + $X['sgst'] + $X['igst']) . ' from expenses' : '' ?></div></div>
  <div class="kpi dark"><div class="lab">Net GST for <?= h(date('F Y', strtotime($from))) ?></div><div class="val"><?= money($out - $in) ?></div><div class="sub">Before any other credits. Confirm with your CA before filing.</div></div>
  <div class="kpi"><div class="lab">TDS deducted on bills</div><div class="val"><?= money($P['tds']) ?></div><div class="sub">To deposit by the 7th of next month</div></div>
</div>
<?php foreach (['sale' => [$sales, $S, 'Sales register'], 'purchase' => [$buys, $P, 'Purchase register']] as $kind => [$rows, $T, $label]): ?>
<section class="card flush">
  <div class="card-h"><h2><?= h($label) ?></h2><span class="muted small"><?= count($rows) ?> document<?= count($rows) === 1 ? '' : 's' ?></span></div>
  <?php if (!$rows): ?><p class="empty">None this month.</p><?php else: ?>
  <div class="tw"><table class="t"><thead><tr><th scope="col">No.</th><th scope="col">Date</th><th scope="col">Party</th><th scope="col">GSTIN</th><th scope="col">POS</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a></td><td><?= h(nice_date($r['inv_date'])) ?></td><td><?= h($r['party_name']) ?></td><td class="mono"><?= h($r['party_gstin'] ?: 'Unregistered') ?></td><td><?= h($r['pos']) ?></td>
    <td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= money((float)$r['cgst']) ?></td><td class="r"><?= money((float)$r['sgst']) ?></td><td class="r"><?= money((float)$r['igst']) ?></td><td class="r"><?= money((float)$r['total']) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><th scope="row" colspan="5">Total</th><td class="r"><b><?= money($T['taxable']) ?></b></td><td class="r"><b><?= money($T['cgst']) ?></b></td><td class="r"><b><?= money($T['sgst']) ?></b></td><td class="r"><b><?= money($T['igst']) ?></b></td><td class="r"><b><?= money($T['total']) ?></b></td></tr></tfoot></table></div>
  <div class="card-f"><b>By GST rate:</b>
  <?php foreach ($byRate($kind) as $b) echo ' <span class="chip">' . h(rtrim(rtrim((string)$b['gst_rate'], '0'), '.')) . '% ' . ($b['intra'] ? 'in Assam' : 'outside Assam') . ': ' . money((float)$b['taxable']) . ' + ' . money((float)$b['tax']) . ' tax</span>'; ?></div>
  <?php endif; ?>
</section>
<?php endforeach;
if ($claims): ?>
<section class="card flush">
  <div class="card-h"><h2>Expenses with GST claimed</h2><a class="small" href="<?= h(url('expenses', ['m' => $m, 'csv' => 1])) ?>">Download this month’s expenses (CSV)</a></div>
  <div class="tw"><table class="t"><thead><tr><th scope="col">Bill no.</th><th scope="col">Date</th><th scope="col">Paid to</th><th scope="col">GSTIN</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($claims as $r): ?><tr><td><a class="mono" href="<?= h(url('expense_edit', ['id' => $r['id']])) ?>"><?= h($r['bill_no'] ?: 'Expense #' . $r['id']) ?></a></td><td><?= h(nice_date($r['exp_date'])) ?></td><td><?= h(expense_label($r)) ?></td><td class="mono"><?= h($r['gstin'] ?: 'Not given') ?></td>
    <td class="r"><?= money((float)$r['amount']) ?></td><td class="r"><?= money($r['cgst']) ?></td><td class="r"><?= money($r['sgst']) ?></td><td class="r"><?= money($r['igst']) ?></td><td class="r"><?= money((float)$r['total']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif;
page_end();
