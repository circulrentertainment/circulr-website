<?php
$kind = ($_GET['p'] ?? '') === 'bills' ? 'purchase' : 'sale';
$route = $kind === 'sale' ? 'invoices' : 'bills';
$filter = (string)($_GET['f'] ?? 'all');
$month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : '';
$where = []; $args = [];
if ($month !== '') { $where[] = "DATE_FORMAT(i.inv_date, '%Y-%m') = ?"; $args[] = $month; }
$rows = invoice_rows($kind, implode(' AND ', $where), $args);
if ($filter !== 'all') {
    $rows = array_values(array_filter($rows, function ($r) use ($filter) {
        if ($filter === 'open') return in_array($r['shown_status'], ['issued', 'part', 'overdue'], true);
        return $r['shown_status'] === $filter;
    }));
}
$title = $kind === 'sale' ? 'Sales invoices' : 'Purchase bills';
page_start($title, $route);
echo head_row($kind === 'sale' ? 'SALES' : 'PURCHASES · ARTIST FEES AND OTHER COSTS', $title,
    btn(url('invoice_import', ['kind' => $kind]), $kind === 'sale' ? 'Upload past invoices' : 'Upload bills')
    . btn(url('invoice_edit', ['kind' => $kind]), $kind === 'sale' ? '+ New sales invoice' : '+ New purchase bill', true));
$tabs = ['all' => 'All', 'draft' => 'Drafts', 'open' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
echo '<form class="filters" method="get"><input type="hidden" name="p" value="' . h($route) . '">';
foreach ($tabs as $k => $l) echo '<a class="pill' . ($k === $filter ? ' on' : '') . '" href="' . h(url($route, ['f' => $k, 'm' => $month])) . '">' . h($l) . '</a>';
echo '<label class="inline">Month <input type="month" name="m" value="' . h($month) . '"></label><input type="hidden" name="f" value="' . h($filter) . '"><button class="btn sm" type="submit">Show</button></form>';
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">Nothing here yet.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr>
  <th scope="col"><?= $kind === 'sale' ? 'Invoice' : 'Their bill no.' ?></th><th scope="col">Date</th><th scope="col"><?= $kind === 'sale' ? 'Client' : 'Vendor' ?></th>
  <th scope="col" class="r">Taxable</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col" class="r">Balance</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a><?= $r['uploaded'] ? '<br><span class="muted small">Uploaded</span>' : '' ?></td><td><?= h(nice_date($r['inv_date'])) ?></td><td><?= h($r['party_name']) ?></td>
  <td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= money((float)$r['cgst'] + (float)$r['sgst'] + (float)$r['igst']) ?></td><td class="r"><b><?= money((float)$r['total']) ?></b></td>
  <td class="r"><?= in_array($r['status'], ['draft', 'cancelled'], true) ? '—' : money(max(0, $r['balance'])) ?></td><td><?= status_chip($r['shown_status']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
