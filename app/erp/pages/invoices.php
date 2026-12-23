<?php
$kind = ($_GET['p'] ?? '') === 'bills' ? 'purchase' : 'sale';
$route = $kind === 'sale' ? 'invoices' : 'bills';
$filter = (string)($_GET['f'] ?? 'all');
$per = period_get('all');
$rows = invoice_rows($kind, 'i.inv_date BETWEEN ? AND ?', [$per['a'], $per['b']], 5000);
if ($filter !== 'all') {
    $rows = array_values(array_filter($rows, function ($r) use ($filter) {
        if ($filter === 'part') return $r['status'] === 'issued' && $r['paid'] > 0 && $r['balance'] > 0.005; // overdue ones too
        if ($filter === 'paid') return in_array($r['shown_status'], ['paid', 'settled'], true);
        if ($filter === 'open') return in_array($r['shown_status'], ['issued', 'part', 'overdue'], true);
        return $r['shown_status'] === $filter;
    }));
}
$title = $kind === 'sale' ? 'Sales invoices' : 'Purchase bills';
page_start($title, $route);
echo head_row($kind === 'sale' ? 'SALES' : 'PURCHASES · ARTIST FEES AND OTHER COSTS', $title,
    btn(url('notes', ['kind' => $kind]), 'Credit & debit notes') . btn(url('invoice_import', ['kind' => $kind]), $kind === 'sale' ? 'Upload past invoices' : 'Upload bills')
    . btn(url('invoice_edit', ['kind' => $kind]), $kind === 'sale' ? '+ New sales invoice' : '+ New purchase bill', true));
$tabs = ['all' => 'All', 'draft' => 'Drafts', 'open' => 'Unpaid', 'part' => 'Part paid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'refund' => 'Refund due', 'cancelled' => 'Cancelled'];
echo period_bar($route, $per, ['f' => $filter === 'all' ? '' : $filter]);
echo '<div class="filters">';
foreach ($tabs as $k => $l) echo '<a class="pill' . ($k === $filter ? ' on' : '') . '" href="' . h(url($route, ['f' => $k] + $per['q'])) . '">' . h($l) . '</a>';
echo '</div>';
// Totals leave out drafts and cancelled invoices, as the dashboard and GST reports do.
$sum = ['n' => 0, 'taxable' => 0.0, 'gst' => 0.0, 'total' => 0.0, 'balance' => 0.0];
foreach ($rows as $r) {
    if (in_array($r['status'], ['draft', 'cancelled'], true)) continue;
    $sum['n']++;
    $sum['taxable'] += (float)$r['taxable'];
    $sum['gst'] += (float)$r['cgst'] + (float)$r['sgst'] + (float)$r['igst'];
    $sum['total'] += (float)$r['total'];
    $sum['balance'] += max(0, $r['balance']);
}
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $per['key'] === 'all' ? 'Nothing here yet.' : 'Nothing in this period.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr>
  <th scope="col"><?= $kind === 'sale' ? 'Invoice' : 'Their bill no.' ?></th><th scope="col">Date</th><th scope="col"><?= $kind === 'sale' ? 'Client' : 'Vendor' ?></th>
  <th scope="col" class="r">Taxable</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col" class="r">Balance</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a><?= $r['uploaded'] ? '<br><span class="muted small">Uploaded</span>' : '' ?></td><td><?= h(nice_date($r['inv_date'])) ?></td><td><?= h($r['party_name']) ?></td>
  <td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= money((float)$r['cgst'] + (float)$r['sgst'] + (float)$r['igst']) ?></td><td class="r"><b><?= money((float)$r['total']) ?></b></td>
  <td class="r"><?= in_array($r['status'], ['draft', 'cancelled'], true) ? '—' : money(max(0, $r['balance'])) . ($r['balance'] < -0.005 ? '<br><span class="small neg">Refund ' . money(-$r['balance']) . '</span>' : '') . ((float)$r['commission'] > 0 ? '<br><span class="muted small">Commission ' . money((float)$r['commission']) . '</span>' : '') . ((float)$r['adj'] != 0 ? '<br><span class="muted small">Notes ' . ((float)$r['adj'] > 0 ? '+' : '') . money((float)$r['adj']) . '</span>' : '') . ($r['paid'] > 0 && $r['balance'] > 0.005 ? '<br><span class="muted small">' . money($r['paid']) . ($kind === 'sale' ? ' received' : ' paid') . '</span>' : '') ?></td><td><?= status_chip($r['shown_status']) ?><?= $r['status'] === 'issued' && $r['balance'] > 0.005 ? '<br><a class="small nowrap" href="' . h(url('invoice', ['id' => $r['id']])) . '#pay">Record payment</a>' : '' ?></td></tr>
<?php endforeach; ?>
</tbody><?php if ($sum['n']): ?><tfoot><tr><th scope="row" colspan="3">Total of <?= $sum['n'] ?> <span class="muted small">(without drafts and cancelled)</span></th><td class="r"><?= money($sum['taxable']) ?></td><td class="r"><?= money($sum['gst']) ?></td><td class="r"><b><?= money($sum['total']) ?></b></td><td class="r"><?= money($sum['balance']) ?></td><td></td></tr></tfoot><?php endif; ?></table></div><?php endif; ?>
</section>
<?php
page_end();
