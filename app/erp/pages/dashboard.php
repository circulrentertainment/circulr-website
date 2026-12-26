<?php
// The four main figures, the latest sales and purchases, and what clients still owe. Margin, GST and the rest are on Profit and GST reports.
$per = period_get('fy0');
$t = business_totals($per['a'], $per['b']);
$bank = bank_balances();
$toCheck = (int)q("SELECT COUNT(*) FROM erp_bank WHERE kind = ''")->fetchColumn();
$due = $over = $back = 0.0; $n = 0;
foreach (invoice_rows('sale', "i.status IN ('issued','paid')", [], 5000) as $r) {
    if ($r['balance'] < -0.005) $back -= $r['balance'];
    if ($r['balance'] <= 0.005) continue;
    $n++; $due += $r['balance'];
    if ($r['shown_status'] === 'overdue') $over += $r['balance'];
}
$latest = function (string $kind) use ($per): array { return invoice_rows($kind, 'i.inv_date BETWEEN ? AND ?', [$per['a'], $per['b']], 3); };
$may = function (string $route, array $q = []): bool { return access_ok(access_needs($route, $q)); };
$count = function (int $n, string $one): string { return $n . ' ' . $one . ($n === 1 ? '' : 's'); };
// One figure. It opens its full page for anyone who may see that page.
$fig = function (string $class, string $label, string $value, string $sub, string $route, array $q = []) use ($may): string {
    [$open, $shut] = $may($route) ? ['<a class="' . $class . '" href="' . h(url($route, $q)) . '">', '</a>'] : ['<div class="' . $class . '">', '</div>'];
    return $open . '<span>' . h($label) . '</span><b>' . h($value) . '</b><small>' . h($sub) . '</small>' . $shut;
};
$new = '';
foreach ([['invoice_edit', ['kind' => 'sale'], 'Sales invoice'], ['invoice_edit', ['kind' => 'purchase'], 'Purchase bill'], ['expense_edit', [], 'Expense'], ['voucher_edit', [], 'Event vouchers']] as [$r, $q, $l]) if ($may($r, $q)) $new .= '<a href="' . h(url($r, $q)) . '">' . $l . '</a>';

page_start('Dashboard', 'dashboard');
echo '<div class="head dh-head"><h1>Dashboard</h1><div class="actions">' . period_menu('dashboard', $per)
    . ($new !== '' ? '<details class="dh-menu" data-pop><summary class="btn pri">+ New</summary><div class="dh-pop">' . $new . '</div></details>' : '') . '</div></div>';
if ((setting('biz_gstin') === '' || setting('bank_account_no') === '') && !erp_user()) echo '<div class="flash warn">Add your GSTIN, address and bank details in <a href="' . h(url('settings')) . '">Settings</a> so they print on your invoices.</div>';
if (($bw = backup_warning()) !== '') echo '<div class="flash warn">' . h($bw) . ' <a href="' . h(url('backups')) . '">Open Backups</a></div>';

echo '<section class="dh-ban" aria-label="' . h('Totals for ' . $per['label']) . '">'
    . $fig('dh-main', 'Sales', money($t['sales']), $count($t['invoices'], 'invoice') . ($t['vouchers'] ? ' + ' . $count($t['vouchers'], 'voucher') : '') . ' · excl. GST', 'invoices', $per['q'])
    . '<div class="dh-three">' . $fig('dh-fig', 'Purchases', money($t['purchases']), $count($t['bills'], 'bill') . ' · excl. GST', 'bills', $per['q'])
    . $fig('dh-fig', 'Cash at bank', $bank ? money(array_sum(array_column($bank, 'balance'))) : '—', $bank ? 'As of ' . nice_date(max(array_column($bank, 'bdate'))) . ($toCheck ? ' · ' . $count($toCheck, 'line') . ' to check' : '') : 'Add a bank statement', 'bank')
    . $fig('dh-fig', 'Expenses', money($t['expenses']), $count($t['spent'], 'expense'), 'expenses', $per['q']) . '</div></section>';

$lists = '';
foreach ([['sale', 'invoices', 'Latest sales', 'No sales invoices in this period.'], ['purchase', 'bills', 'Latest purchases', 'No purchase bills in this period.']] as [$kind, $area, $title, $none]) {
    if (!can($area)) continue;
    $lists .= '<section class="card dh-list"><div class="dh-h"><h2>' . $title . '</h2><a href="' . h(url($area, $per['q'])) . '" aria-label="' . h('View all: ' . $title) . '">View all</a></div>';
    $rows = $latest($kind);
    if (!$rows) $lists .= '<p class="muted">' . $none . '</p>';
    foreach ($rows as $r) $lists .= '<a class="dh-row" href="' . h(url('invoice', ['id' => $r['id']])) . '"><span><b>' . h($r['party_name'] ?? '—') . '</b><small>' . h(invoice_label($r) . ' · ' . nice_date($r['inv_date'])) . '</small></span><span class="dh-r"><b>' . h(money((float)$r['total'])) . '</b>' . status_chip($r['shown_status']) . '</span></a>';
    $lists .= '</section>';
}
if ($lists !== '') echo '<div class="dh-two">' . $lists . '</div>';

// Everything unpaid as of today, whatever the period
echo '<section class="dh-due"><div><h2>Money to collect</h2><small>' . h($n ? $count($n, 'unpaid invoice') . ', all dates' . ($over > 0 ? ' · ' . money($over) . ' overdue' : '') : 'Nothing unpaid') . '</small>'
    . ($back > 0.005 && $may('invoices') ? '<small><a href="' . h(url('invoices', ['f' => 'refund'])) . '">' . h(money($back)) . ' to refund to clients</a></small>' : '') . '</div><b>' . h(money($due)) . '</b>'
    . ($n && can('reminders') ? btn(url('reminders'), 'Send reminders') : '') . '</section>';
echo $auto = can('outreach') ? pf_auto() : '';
page_end($auto !== '' ? ['profile.js'] : '');
