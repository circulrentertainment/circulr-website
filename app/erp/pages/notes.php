<?php
// Every credit and debit note, for sales or for purchases.
$kind = ($_GET['kind'] ?? '') === 'purchase' ? 'purchase' : 'sale';
$isSale = $kind === 'sale';
$per = period_get('all');
$rows = notes_between($kind, $per['a'], $per['b']);
$sum = notes_sum($rows);
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-' . ($isSale ? 'sales' : 'purchase') . '-notes-' . $per['file'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', ['Note no', 'Date', 'Kind', 'Against', $isSale ? 'Client' : 'Vendor', 'GSTIN', 'Place of supply', 'What for', 'GST rate', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total'])) . "\r\n");
    foreach ($rows as $r) fwrite($out, implode(',', array_map('csv_cell', [note_label($r), $r['note_date'], note_kind($kind, $r)[3], $r['inv_label'], $r['party_name'], $r['party_gstin'], $r['pos'] . '-' . state_name($r['pos']), $r['reason'], $r['gst_rate'],
        $r['s_amount'], $r['s_cgst'], $r['s_sgst'], $r['s_igst'], $r['adj']])) . "\r\n");
    exit;
}
page_start('Credit and debit notes', $isSale ? 'invoices' : 'bills');
echo head_row($isSale ? 'AGAINST SALES INVOICES' : 'AGAINST PURCHASE BILLS', 'Credit & debit notes',
    btn(url($isSale ? 'invoices' : 'bills'), $isSale ? 'Back to invoices' : 'Back to bills') . btn(url('note_edit', ['kind' => $kind]), '+ New note', true));
echo period_bar('notes', $per, ['kind' => $kind]);
?>
<div class="filters">
  <a class="pill<?= $isSale ? ' on' : '' ?>" href="<?= h(url('notes', ['kind' => 'sale'] + $per['q'])) ?>">Sales</a>
  <a class="pill<?= $isSale ? '' : ' on' ?>" href="<?= h(url('notes', ['kind' => 'purchase'] + $per['q'])) ?>">Purchases</a>
  <a class="btn sm" href="<?= h(url('notes', ['kind' => $kind, 'csv' => 1] + $per['q'])) ?>">Download (CSV)</a>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No notes <?= $per['key'] === 'all' ? 'yet' : 'in this period' ?>.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Note</th><th scope="col">Date</th><th scope="col">Against</th><th scope="col"><?= $isSale ? 'Client' : 'Vendor' ?></th><th scope="col" class="r">Before GST</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><a class="mono" href="<?= h(url('note_edit', ['id' => $r['id']])) ?>"><?= h(note_label($r)) ?></a><br><span class="muted small"><?= h(note_kind($kind, $r)[3]) ?></span></td><td><?= h(nice_date($r['note_date'])) ?></td>
<td><a class="mono" href="<?= h(url('invoice', ['id' => $r['inv_id']])) ?>"><?= h($r['inv_label']) ?></a></td><td><?= h($r['party_name']) ?><br><span class="muted small"><?= h($r['reason']) ?></span></td>
<td class="r"><?= money($r['s_amount']) ?></td><td class="r"><?= money($r['s_cgst'] + $r['s_sgst'] + $r['s_igst']) ?></td><td class="r"><b><?= money((float)$r['adj']) ?></b></td></tr>
<?php endforeach; ?></tbody><tfoot><tr><th scope="row" colspan="4">Net effect on <?= $isSale ? 'sales' : 'purchases' ?></th><td class="r"><?= money($sum['amount']) ?></td><td class="r"><?= money($sum['tax']) ?></td><td class="r"><b><?= money($sum['total']) ?></b></td></tr></tfoot></table></div><?php endif; ?>
</section>
<?php
page_end();
