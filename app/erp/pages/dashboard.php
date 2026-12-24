<?php
$per = period_get('month');
$from = $per['a'];
$to = $per['b'];
$sum = function (string $kind) use ($from, $to): array {
    return q("SELECT COUNT(*) n, COALESCE(SUM(taxable),0) taxable, COALESCE(SUM(cgst+sgst+igst),0) tax FROM erp_invoices
              WHERE kind = ? AND status IN ('issued','paid') AND inv_date BETWEEN ? AND ?", [$kind, $from, $to])->fetch();
};
$s = $sum('sale');
$p = $sum('purchase');
// Credit and debit notes dated in the period change its sales, purchases and GST.
$sn = notes_sum(notes_between('sale', $from, $to));
$pn = notes_sum(notes_between('purchase', $from, $to));
$s['taxable'] += $sn['amount'];
$s['tax'] += $sn['tax'];
$p['taxable'] += $pn['amount'];
$p['tax'] += $pn['tax'];
// Event vouchers are sales too.
$vs = voucher_sum(voucher_groups(voucher_where($from, $to), false));
$s['taxable'] += $vs['taxable'];
$s['tax'] += $vs['tax'];
$cashNow = cash_balance(date('Y-m-d'));
$margin = (float)$s['taxable'] - (float)$p['taxable'];
$exp = expense_rows($from, $to);
$expCost = array_sum(array_map('expense_cost', $exp));
$expGst = array_sum(array_map(function ($r) { return $r['itc'] ? (float)$r['gst'] : 0.0; }, $exp));
$commRows = commission_rows($from, $to);
$commission = array_sum(array_map(function ($r) { return (float)$r['commission']; }, $commRows));
$otherIn = bank_income($from, $to);
$inBank = bank_balances();
$toCheck = (int)q("SELECT COUNT(*) FROM erp_bank WHERE kind = ''")->fetchColumn();
$left = $margin + $commission + $otherIn - $expCost;
$gstNet = (float)$s['tax'] - (float)$p['tax'] - $expGst;

$open = function (string $kind): array {
    $rows = invoice_rows($kind, "i.status IN ('issued','paid')", [], 5000);
    $due = 0.0; $over = 0.0; $n = 0; $back = 0.0;
    foreach ($rows as $r) {
        if ($r['balance'] < -0.005) $back -= $r['balance'];
        if ($r['balance'] <= 0.005) continue;
        $n++; $due += $r['balance'];
        if ($r['shown_status'] === 'overdue') $over += $r['balance'];
    }
    return [$due, $over, $n, $back];
};
[$recv, $recvOver, $recvN, $recvBack] = $open('sale');
[$pay, , $payN, $payBack] = $open('purchase');
$recent = invoice_rows('sale', 'i.inv_date BETWEEN ? AND ?', [$from, $to], 6);
$newBookings = (int)q("SELECT COUNT(*) FROM bookings WHERE status = 'New'")->fetchColumn();
$needsSetup = setting('biz_gstin') === '' || setting('bank_account_no') === '';

page_start('Dashboard', 'dashboard');
echo head_row(strtoupper($per['label']), 'Dashboard',
    btn(url('expense_edit'), '+ Expense') . btn(url('voucher_edit'), '+ Event vouchers') . btn(url('invoice_edit', ['kind' => 'purchase']), '+ Purchase bill') . btn(url('invoice_edit', ['kind' => 'sale']), '+ New sales invoice', true));
if ($needsSetup && !erp_user()) echo '<div class="flash warn">Add your GSTIN, address and bank details in <a href="' . h(url('settings')) . '">Settings</a> so they print on your invoices.</div>';
if (($bw = backup_warning()) !== '') echo '<div class="flash warn">' . h($bw) . ' <a href="' . h(url('backups')) . '">Open Backups</a></div>';
echo period_bar('dashboard', $per);
?>
<div class="kpis">
  <div class="kpi"><div class="lab">Cash in hand</div><div class="val<?= $cashNow < 0 ? ' neg' : '' ?>"><?= money($cashNow) ?></div><div class="sub">Today, whatever the period · <a href="<?= h(url('cash')) ?>"><?= cash_open()['set'] ? 'Cash book' : 'Set your opening cash' ?></a></div></div>
  <?php if ($inBank): ?><div class="kpi"><div class="lab">In the bank</div><div class="val"><?= money(array_sum(array_column($inBank, 'balance'))) ?></div><div class="sub">Statement of <?= h(nice_date(max(array_column($inBank, 'bdate')))) ?> · <a href="<?= h(url('bank')) ?>"><?= $toCheck ? $toCheck . ' line' . ($toCheck === 1 ? '' : 's') . ' to check' : 'All checked' ?></a></div></div><?php endif; ?>
  <div class="kpi"><div class="lab">Sales</div><div class="val"><?= money((float)$s['taxable']) ?></div><div class="sub"><?= (int)$s['n'] ?> invoice<?= $s['n'] == 1 ? '' : 's' ?><?= $vs['n'] ? ' + <a href="' . h(url('vouchers', $per['q'])) . '">' . $vs['n'] . ' voucher' . ($vs['n'] === 1 ? '' : 's') . '</a> (' . money($vs['taxable']) . ')' : '' ?> · excl. GST<?= abs($sn['amount']) > 0.005 ? ' · notes ' . ($sn['amount'] > 0 ? '+' : '') . money($sn['amount']) : '' ?></div></div>
  <div class="kpi"><div class="lab">Purchases</div><div class="val"><?= money((float)$p['taxable']) ?></div><div class="sub"><?= (int)$p['n'] ?> bill<?= $p['n'] == 1 ? '' : 's' ?> · excl. GST<?= abs($pn['amount']) > 0.005 ? ' · notes ' . ($pn['amount'] > 0 ? '+' : '') . money($pn['amount']) : '' ?></div></div>
  <div class="kpi"><div class="lab">Gross margin</div><div class="val acc"><?= money($margin) ?></div><div class="sub"><?= (float)$s['taxable'] > 0 ? round($margin / (float)$s['taxable'] * 100, 1) . '% of sales' : '—' ?></div></div>
  <div class="kpi dark"><div class="lab">GST payable (net)</div><div class="val"><?= money($gstNet) ?></div><div class="sub">Output <?= money((float)$s['tax']) ?> − input <?= money((float)$p['tax'] + $expGst) ?></div></div>
  <div class="kpi"><div class="lab">Commission earned</div><div class="val"><?= money($commission) ?></div><div class="sub"><a href="<?= h(url('commissions', $per['q'])) ?>"><?= count($commRows) ?> bill<?= count($commRows) === 1 ? '' : 's' ?></a> · counted as income</div></div>
  <div class="kpi"><div class="lab">Expenses</div><div class="val"><?= money($expCost) ?></div><div class="sub"><a href="<?= h(url('expenses', $per['q'])) ?>"><?= count($exp) ?> expense<?= count($exp) === 1 ? '' : 's' ?></a> · less GST claimed</div></div>
  <div class="kpi"><div class="lab">Left after expenses</div><div class="val <?= $left < 0 ? 'neg' : 'acc' ?>"><?= money($left) ?></div><div class="sub">Gross margin + commission<?= $otherIn > 0 ? ' + ' . money($otherIn) . ' other income' : '' ?> − expenses</div></div>
</div>
<div class="grid-main">
  <?php if (can('invoices')): ?><section class="card flush">
    <div class="card-h"><h2>Latest sales invoices</h2><a href="<?= h(url('invoices', $per['q'])) ?>">View all</a></div>
    <?php if (!$recent): ?><p class="empty">No sales invoices in this period. <a href="<?= h(url('invoice_edit', ['kind' => 'sale'])) ?>">Create one</a>.</p>
    <?php else: ?>
    <div class="tw"><table class="t"><thead><tr><th scope="col">Invoice</th><th scope="col">Client</th><th scope="col">Date</th><th scope="col" class="r">Total</th><th scope="col">Status</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?>
      <tr><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a></td><td><?= h($r['party_name']) ?></td><td><?= h(nice_date($r['inv_date'])) ?></td><td class="r"><?= money((float)$r['total']) ?></td><td><?= status_chip($r['shown_status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section><?php endif; ?>
  <section class="card stack">
    <h2>Money to collect</h2>
    <div class="muted small">Everything unpaid as of today, whatever the period</div>
    <div class="big"><?= money($recv) ?></div>
    <div class="muted">from <?= $recvN ?> invoice<?= $recvN === 1 ? '' : 's' ?><?= $recvOver > 0 ? ' · <b class="neg">' . money($recvOver) . ' overdue</b>' : '' ?></div>
    <?php if ($recvN && can('reminders')): ?><a href="<?= h(url('reminders')) ?>">Prepare payment reminders →</a><?php endif; ?>
    <hr>
    <div class="row"><span>Artist fees to pay</span><b><?= money($pay) ?></b></div>
    <div class="muted"><?= $payN ?> unpaid bill<?= $payN === 1 ? '' : 's' ?></div>
    <?php if ($recvBack > 0.005): ?><div class="row"><span><a href="<?= h(url('invoices', ['f' => 'refund'])) ?>">To refund to clients</a></span><b><?= money($recvBack) ?></b></div><?php endif; ?>
    <?php if ($payBack > 0.005): ?><div class="row"><span><a href="<?= h(url('bills', ['f' => 'refund'])) ?>">Due back from vendors</a></span><b><?= money($payBack) ?></b></div><?php endif; ?>
    <hr>
    <div class="row"><span>New website bookings</span><b><?= $newBookings ?></b></div>
    <a href="<?= h(url('bookings')) ?>">See bookings →</a>
  </section>
</div>
<?php
echo $auto = can('outreach') ? pf_auto() : '';
page_end($auto !== '' ? ['profile.js'] : '');
