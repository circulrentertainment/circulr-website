<?php
$per = period_get('month');
$from = $per['a'];
$to = $per['b'];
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
    header('Content-Disposition: attachment; filename="circulr-' . ($kind === 'sale' ? 'sales' : 'purchases') . '-' . $per['file'] . '.csv"');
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
$noteRows = ['sale' => notes_between('sale', $from, $to), 'purchase' => notes_between('purchase', $from, $to)];
$SN = notes_sum($noteRows['sale']);
$PN = notes_sum($noteRows['purchase']);
$out = $S['cgst'] + $S['sgst'] + $S['igst'] + $SN['tax'];
$vGroups = voucher_groups(voucher_where($from, $to), false);
$V = voucher_sum($vGroups);
$out += $V['tax'];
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
$in = $P['cgst'] + $P['sgst'] + $P['igst'] + $X['cgst'] + $X['sgst'] + $X['igst'] + $PN['tax'];

page_start('GST reports', 'reports');
echo head_row(strtoupper($per['label']), 'GST reports');
echo period_bar('reports', $per);
?>
<div class="filters">
  <a class="btn sm" href="<?= h(url('reports', $per['q'] + ['csv' => 'sale'])) ?>">Download sales (CSV)</a>
  <a class="btn sm" href="<?= h(url('reports', $per['q'] + ['csv' => 'purchase'])) ?>">Download purchases (CSV)</a>
</div>
<div class="kpis">
  <div class="kpi"><div class="lab">GST you charged (output)</div><div class="val"><?= money($out) ?></div><div class="sub">CGST <?= money($S['cgst'] + $SN['cgst'] + $V['cgst']) ?> · SGST <?= money($S['sgst'] + $SN['sgst'] + $V['sgst']) ?> · IGST <?= money($S['igst'] + $SN['igst'] + $V['igst']) ?><?= $noteRows['sale'] ? ' · notes ' . money($SN['tax']) : '' ?><?= $V['n'] ? ' · includes ' . money($V['tax']) . ' from event vouchers' : '' ?></div></div>
  <div class="kpi"><div class="lab">GST you paid (input credit)</div><div class="val"><?= money($in) ?></div><div class="sub">CGST <?= money($P['cgst'] + $X['cgst'] + $PN['cgst']) ?> · SGST <?= money($P['sgst'] + $X['sgst'] + $PN['sgst']) ?> · IGST <?= money($P['igst'] + $X['igst'] + $PN['igst']) ?><?= $noteRows['purchase'] ? ' · notes ' . money($PN['tax']) : '' ?><?= $claims ? ' · includes ' . money($X['cgst'] + $X['sgst'] + $X['igst']) . ' from expenses' : '' ?></div></div>
  <div class="kpi dark"><div class="lab">Net GST for <?= h($per['key'] === 'all' ? 'all dates' : $per['label']) ?></div><div class="val"><?= money($out - $in) ?></div><div class="sub">Before any other credits. Confirm with your CA before filing.</div></div>
  <div class="kpi"><div class="lab">TDS deducted on bills</div><div class="val"><?= money($P['tds']) ?></div><div class="sub"><?= $per['one_month'] ? 'To deposit by the 7th of the next month' : 'Each month’s TDS is due by the 7th of the next' ?></div></div>
</div>
<?php foreach (['sale' => [$sales, $S, 'Sales register'], 'purchase' => [$buys, $P, 'Purchase register']] as $kind => [$rows, $T, $label]): ?>
<section class="card flush">
  <div class="card-h"><h2><?= h($label) ?></h2><span class="muted small"><?= count($rows) ?> document<?= count($rows) === 1 ? '' : 's' ?></span></div>
  <?php if (!$rows): ?><p class="empty">None in this period.</p><?php else: ?>
  <div class="tw"><table class="t neat tight"><thead><tr><th scope="col">No.</th><th scope="col">Date</th><th scope="col">Party</th><th scope="col">GSTIN</th><th scope="col">POS</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a></td><td class="nowrap"><?= h(nice_date($r['inv_date'])) ?></td><td><?= h($r['party_name']) ?></td><td class="mono"><?= h($r['party_gstin'] ?: 'Unregistered') ?></td><td><?= h($r['pos']) ?></td>
    <td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= money((float)$r['cgst']) ?></td><td class="r"><?= money((float)$r['sgst']) ?></td><td class="r"><?= money((float)$r['igst']) ?></td><td class="r"><?= money((float)$r['total']) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><th scope="row" colspan="5">Total</th><td class="r"><b><?= money($T['taxable']) ?></b></td><td class="r"><b><?= money($T['cgst']) ?></b></td><td class="r"><b><?= money($T['sgst']) ?></b></td><td class="r"><b><?= money($T['igst']) ?></b></td><td class="r"><b><?= money($T['total']) ?></b></td></tr></tfoot></table></div>
  <div class="card-f"><b>By GST rate:</b>
  <?php foreach ($byRate($kind) as $b) echo ' <span class="chip">' . h(rtrim(rtrim((string)$b['gst_rate'], '0'), '.')) . '% ' . ($b['intra'] ? 'in Assam' : 'outside Assam') . ': ' . money((float)$b['taxable']) . ' + ' . money((float)$b['tax']) . ' tax</span>'; ?></div>
  <?php endif; ?>
</section>
<?php endforeach;
if ($vGroups): ?>
<section class="card flush">
  <div class="card-h"><h2>Event vouchers</h2><span class="small"><a href="<?= h(url('vouchers', $per['q'] + ['csv' => 'daily'])) ?>">Day by day (CSV)</a> · <a href="<?= h(url('vouchers', $per['q'] + ['csv' => 'register'])) ?>">Every voucher (CSV)</a></span></div>
  <div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Place of supply</th><th scope="col">GST rate</th><th scope="col" class="r">Vouchers</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($vGroups as $g): ?><tr><td><?= h($g['state_code'] . ' ' . state_name($g['state_code'])) ?></td><td><?= h(plain_num($g['gst_rate'])) ?>%</td><td class="r"><?= (int)$g['n'] ?></td><?php foreach (['taxable', 'cgst', 'sgst', 'igst', 'total'] as $k) echo '<td class="r">' . money((float)$g[$k]) . '</td>'; ?></tr><?php endforeach; ?>
  </tbody><tfoot><tr><th scope="row" colspan="2">Total</th><td class="r"><?= $V['n'] ?></td><?php foreach (['taxable', 'cgst', 'sgst', 'igst', 'total'] as $k) echo '<td class="r"><b>' . money($V[$k]) . '</b></td>'; ?></tr></tfoot></table></div>
  <div class="card-f muted">Sales to customers with no GSTIN (B2C), one line for each state and rate.</div>
</section>
<?php endif;
foreach (['sale' => [$SN, 'Notes against sales'], 'purchase' => [$PN, 'Notes against purchases']] as $kind => [$NT, $label]): if (!$noteRows[$kind]) continue; ?>
<section class="card flush">
  <div class="card-h"><h2><?= h($label) ?></h2><a class="small" href="<?= h(url('notes', ['kind' => $kind, 'csv' => 1] + $per['q'])) ?>">Download these notes (CSV)</a></div>
  <div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Note</th><th scope="col">Date</th><th scope="col">Against</th><th scope="col">Party</th><th scope="col">GSTIN</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($noteRows[$kind] as $r): ?><tr><td><a class="mono" href="<?= h(url('note_edit', ['id' => $r['id']])) ?>"><?= h(note_label($r)) ?></a><br><span class="muted small"><?= h(note_kind($kind, $r)[3]) ?></span></td><td><?= h(nice_date($r['note_date'])) ?></td><td class="mono"><?= h($r['inv_label']) ?></td><td><?= h($r['party_name']) ?></td><td class="mono"><?= h($r['party_gstin'] ?: 'Unregistered') ?></td>
    <td class="r"><?= money($r['s_amount']) ?></td><td class="r"><?= money($r['s_cgst']) ?></td><td class="r"><?= money($r['s_sgst']) ?></td><td class="r"><?= money($r['s_igst']) ?></td><td class="r"><?= money((float)$r['adj']) ?></td></tr><?php endforeach; ?>
  </tbody><tfoot><tr><th scope="row" colspan="5">Total</th><td class="r"><b><?= money($NT['amount']) ?></b></td><td class="r"><b><?= money($NT['cgst']) ?></b></td><td class="r"><b><?= money($NT['sgst']) ?></b></td><td class="r"><b><?= money($NT['igst']) ?></b></td><td class="r"><b><?= money($NT['total']) ?></b></td></tr></tfoot></table></div>
</section>
<?php endforeach;
if ($claims): ?>
<section class="card flush">
  <div class="card-h"><h2>Expenses with GST claimed</h2><a class="small" href="<?= h(url('expenses', $per['q'] + ['csv' => 1])) ?>">Download all expenses in this period (CSV)</a></div>
  <div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Bill no.</th><th scope="col">Date</th><th scope="col">Paid to</th><th scope="col">GSTIN</th><th scope="col" class="r">Taxable</th><th scope="col" class="r">CGST</th><th scope="col" class="r">SGST</th><th scope="col" class="r">IGST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
  <?php foreach ($claims as $r): ?><tr><td><a class="mono" href="<?= h(url('expense_edit', ['id' => $r['id']])) ?>"><?= h($r['bill_no'] ?: 'Expense #' . $r['id']) ?></a></td><td><?= h(nice_date($r['exp_date'])) ?></td><td><?= h(expense_label($r)) ?></td><td class="mono"><?= h($r['gstin'] ?: 'Not given') ?></td>
    <td class="r"><?= money((float)$r['amount']) ?></td><td class="r"><?= money($r['cgst']) ?></td><td class="r"><?= money($r['sgst']) ?></td><td class="r"><?= money($r['igst']) ?></td><td class="r"><?= money((float)$r['total']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif;
page_end();
