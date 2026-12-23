<?php
$from = date('Y-m-01');
$to = date('Y-m-t');
$sum = function (string $kind) use ($from, $to): array {
    return q("SELECT COUNT(*) n, COALESCE(SUM(taxable),0) taxable, COALESCE(SUM(cgst+sgst+igst),0) tax FROM erp_invoices
              WHERE kind = ? AND status IN ('issued','paid') AND inv_date BETWEEN ? AND ?", [$kind, $from, $to])->fetch();
};
$s = $sum('sale');
$p = $sum('purchase');
$margin = (float)$s['taxable'] - (float)$p['taxable'];
$exp = expense_rows($from, $to);
$expCost = array_sum(array_map('expense_cost', $exp));
$expGst = array_sum(array_map(function ($r) { return $r['itc'] ? (float)$r['gst'] : 0.0; }, $exp));
$gstNet = (float)$s['tax'] - (float)$p['tax'] - $expGst;

$open = function (string $kind): array {
    $rows = invoice_rows($kind, "i.status IN ('issued','paid')");
    $due = 0.0; $over = 0.0; $n = 0;
    foreach ($rows as $r) {
        if ($r['balance'] <= 0.005) continue;
        $n++; $due += $r['balance'];
        if ($r['shown_status'] === 'overdue') $over += $r['balance'];
    }
    return [$due, $over, $n];
};
[$recv, $recvOver, $recvN] = $open('sale');
[$pay, , $payN] = $open('purchase');
$recent = invoice_rows('sale', '', [], 6);
$newBookings = (int)q("SELECT COUNT(*) FROM bookings WHERE status = 'New'")->fetchColumn();
$needsSetup = setting('biz_gstin') === '' || setting('bank_account_no') === '';

page_start('Dashboard', 'dashboard');
echo head_row(strtoupper(date('F Y')) . ' · FY ' . fy_of(date('Y-m-d')), 'Dashboard',
    btn(url('expense_edit'), '+ Expense') . btn(url('invoice_edit', ['kind' => 'purchase']), '+ Purchase bill') . btn(url('invoice_edit', ['kind' => 'sale']), '+ New sales invoice', true));
if ($needsSetup) echo '<div class="flash warn">Add your GSTIN, address and bank details in <a href="' . h(url('settings')) . '">Settings</a> so they print on your invoices.</div>';
?>
<div class="kpis">
  <div class="kpi"><div class="lab">Sales this month</div><div class="val"><?= money((float)$s['taxable']) ?></div><div class="sub"><?= (int)$s['n'] ?> invoice<?= $s['n'] == 1 ? '' : 's' ?> · excl. GST</div></div>
  <div class="kpi"><div class="lab">Purchases this month</div><div class="val"><?= money((float)$p['taxable']) ?></div><div class="sub"><?= (int)$p['n'] ?> bill<?= $p['n'] == 1 ? '' : 's' ?> · excl. GST</div></div>
  <div class="kpi"><div class="lab">Gross margin</div><div class="val acc"><?= money($margin) ?></div><div class="sub"><?= (float)$s['taxable'] > 0 ? round($margin / (float)$s['taxable'] * 100, 1) . '% of sales' : '—' ?></div></div>
  <div class="kpi dark"><div class="lab">GST payable (net)</div><div class="val"><?= money($gstNet) ?></div><div class="sub">Output <?= money((float)$s['tax']) ?> − input <?= money((float)$p['tax'] + $expGst) ?></div></div>
  <div class="kpi"><div class="lab">Expenses this month</div><div class="val"><?= money($expCost) ?></div><div class="sub"><a href="<?= h(url('expenses', ['m' => date('Y-m')])) ?>"><?= count($exp) ?> expense<?= count($exp) === 1 ? '' : 's' ?></a> · less GST claimed</div></div>
  <div class="kpi"><div class="lab">Left after expenses</div><div class="val <?= $margin - $expCost < 0 ? 'neg' : 'acc' ?>"><?= money($margin - $expCost) ?></div><div class="sub">Gross margin − expenses</div></div>
</div>
<div class="grid-main">
  <section class="card flush">
    <div class="card-h"><h2>Recent sales invoices</h2><a href="<?= h(url('invoices')) ?>">View all</a></div>
    <?php if (!$recent): ?><p class="empty">No invoices yet. <a href="<?= h(url('invoice_edit', ['kind' => 'sale'])) ?>">Create your first one</a>.</p>
    <?php else: ?>
    <div class="tw"><table class="t"><thead><tr><th scope="col">Invoice</th><th scope="col">Client</th><th scope="col">Date</th><th scope="col" class="r">Total</th><th scope="col">Status</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?>
      <tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a></td><td><?= h($r['party_name']) ?></td><td><?= h(nice_date($r['inv_date'])) ?></td><td class="r"><?= money((float)$r['total']) ?></td><td><?= status_chip($r['shown_status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <section class="card stack">
    <h2>Money to collect</h2>
    <div class="big"><?= money($recv) ?></div>
    <div class="muted">from <?= $recvN ?> invoice<?= $recvN === 1 ? '' : 's' ?><?= $recvOver > 0 ? ' · <b class="neg">' . money($recvOver) . ' overdue</b>' : '' ?></div>
    <hr>
    <div class="row"><span>Artist fees to pay</span><b><?= money($pay) ?></b></div>
    <div class="muted"><?= $payN ?> unpaid bill<?= $payN === 1 ? '' : 's' ?></div>
    <hr>
    <div class="row"><span>New website bookings</span><b><?= $newBookings ?></b></div>
    <a href="<?= h(url('bookings')) ?>">See bookings →</a>
  </section>
</div>
<?php
page_end();
