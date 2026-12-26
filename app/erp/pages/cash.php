<?php
// The cash book: opening cash, every cash movement, and the balance in hand.
$id = get_int('id');
$cur = $id ? (q('SELECT * FROM erp_cash WHERE id = ?', [$id])->fetch() ?: null) : null;
$err = '';
$typed = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'open') {
        $d = post('open_date', 10);
        $a = round(to_num(post('open_amount', 20)), 2);
        if (!real_date($d) || $d > date('Y-m-d')) $err = 'Choose the opening date: today or earlier.';
        elseif ($a < 0) $err = 'Opening cash can’t be less than zero.';
        else {
            set_setting('cash_open_date', $d);
            set_setting('cash_open_amount', number_format($a, 2, '.', ''));
            erp_log('cash_opening', $d . ' ' . $a);
            flash('Opening cash set to ' . money($a) . ' on ' . nice_date($d) . '.');
            redirect('cash');
        }
    } elseif ($act === 'delete' && $cur) {
        delete_cash($id);
        flash('Cash entry moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('cash');
    } elseif ($act === 'save') {
        $k = post('kind', 12);
        $a = round(to_num(post('amount', 20)), 2);
        $typed = ['kind' => $k, 'amount' => $a, 'cdate' => post('cdate', 10), 'note' => post('note', 255)];
        if (!isset(CASH_KINDS[$k])) $err = 'Choose what happened.';
        elseif (!real_date($typed['cdate'])) $err = 'Add the date.';
        elseif ($typed['cdate'] < cash_open()['date']) $err = 'That is before your opening cash date (' . nice_date(cash_open()['date']) . '), so it is already part of the opening amount.';
        elseif ($a <= 0) $err = 'Type the amount.';
        else {
            $vals = [$typed['cdate'], $k, CASH_KINDS[$k][1] * $a, $typed['note']];
            if ($cur) q('UPDATE erp_cash SET cdate = ?, kind = ?, amount = ?, note = ?, updated_at = NOW() WHERE id = ?', array_merge($vals, [$id]));
            else q('INSERT INTO erp_cash (cdate, kind, amount, note, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())', $vals);
            erp_log('cash_entry', $k . ' ' . $a);
            flash(CASH_KINDS[$k][0] . ': ' . money($a) . ' saved.');
            redirect('cash');
        }
    }
}
$open = cash_open();
$per = period_get('month');
$a = max($per['a'], $open['date']);
$rows = $per['b'] < $open['date'] ? [] : cash_moves($a, $per['b']);
$fwd = $a > $open['date'] ? cash_balance(date('Y-m-d', strtotime($a . ' -1 day'))) : $open['amount'];
$in = 0.0; $outSum = 0.0;
$bal = $fwd;
foreach ($rows as &$r) {
    if ($r['amount'] >= 0) $in += $r['amount']; else $outSum -= $r['amount'];
    $bal = round($bal + $r['amount'], 2);
    $r['bal'] = $bal;
}
unset($r);
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-cash-book-' . $per['file'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', ['Date', 'What', 'Details', 'Cash in', 'Cash out', 'Balance'])) . "\r\n");
    fwrite($out, implode(',', array_map('csv_cell', [$per['key'] === 'all' ? ($open['set'] ? $open['date'] : '') : $a, 'Opening balance', '', '', '', number_format($fwd, 2, '.', '')])) . "\r\n");
    $n2 = function (float $n): string { return number_format($n, 2, '.', ''); };
    foreach ($rows as $r) fwrite($out, implode(',', array_map('csv_cell', [$r['date'], $r['what'], $r['ref'], $r['amount'] >= 0 ? $n2($r['amount']) : '', $r['amount'] < 0 ? $n2(-$r['amount']) : '', $n2($r['bal'])])) . "\r\n");
    exit;
}
$unknown = cash_unknown();
$now = cash_balance(date('Y-m-d'));
$f = $typed ?: ($cur ? ['amount' => abs((float)$cur['amount'])] + $cur : ['kind' => '', 'amount' => 0, 'cdate' => date('Y-m-d'), 'note' => '']);
page_start('Cash book', 'cash');
echo head_row('CASH IN HAND TODAY', money($now), '<a class="btn" href="' . h(url('cash', ['csv' => 1] + $per['q'])) . '">Download cash book (CSV)</a>' . (can('cash', 'add') ? '<a class="btn pri" href="#entry">+ Cash entry</a>' : ''));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (!$open['set'] && can('cash', 'edit')) echo '<div class="flash warn">Set your opening cash below, so the balance matches the cash you really have.</div>';
if ($now < 0) echo '<div class="flash warn">The balance is below zero, so some cash received is missing here, or the opening cash is too low.</div>';
if ($unknown) echo '<div class="flash warn">' . $unknown . ' payment' . ($unknown === 1 ? ' or expense has' : 's and expenses have') . ' no payment mode. If any were cash, open them and choose Cash so they count here.</div>';
echo period_bar('cash', $per);
?>
<div class="kpis">
  <div class="kpi"><div class="lab">Opening balance</div><div class="val"><?= money($fwd) ?></div><div class="sub"><?= h($per['label']) ?></div></div>
  <div class="kpi"><div class="lab">Cash in</div><div class="val"><?= money($in) ?></div></div>
  <div class="kpi"><div class="lab">Cash out</div><div class="val"><?= money($outSum) ?></div></div>
  <div class="kpi dark"><div class="lab">Closing balance</div><div class="val"><?= money($bal) ?></div></div>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No cash movements in this period.</p><?php else: ?>
<div class="tw"><table class="t neat"><thead><tr><th scope="col">Date</th><th scope="col">What</th><th scope="col">Details</th><th scope="col" class="r">In</th><th scope="col" class="r">Out</th><th scope="col" class="r">Balance</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="nowrap"><?= h(nice_date($r['date'])) ?></td><td><a href="<?= h($r['href']) ?>"><?= h($r['what']) ?></a></td><td><?= h($r['ref']) ?></td><td class="r"><?= $r['amount'] >= 0 ? money($r['amount']) : '' ?></td><td class="r"><?= $r['amount'] < 0 ? money(-$r['amount']) : '' ?></td><td class="r"><b><?= money($r['bal']) ?></b></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<form method="post" class="card stack" id="entry"><?= csrf_field() ?><input type="hidden" name="act" value="save">
  <h2><?= $cur ? 'Edit cash entry' : 'Add a cash entry' ?></h2>
  <p class="hint">Vouchers, invoice and bill payments, and expenses marked Cash are already in the cash book. Use this only for other cash, such as a deposit in the bank.</p>
  <div class="fields">
    <label>What happened?<select name="kind" required><option value="">Choose…</option><?php foreach (CASH_KINDS as $k => $x) echo '<option value="' . $k . '"' . ($k === $f['kind'] ? ' selected' : '') . '>' . h($x[0]) . ($x[1] > 0 ? ' (+)' : ' (−)') . '</option>'; ?></select></label>
    <label>Amount (₹)<input name="amount" value="<?= (float)$f['amount'] > 0 ? h(plain_num($f['amount'])) : '' ?>" inputmode="decimal" required></label>
    <label>Date<input type="date" name="cdate" value="<?= h($f['cdate']) ?>" required></label>
    <label>Note (optional)<input name="note" value="<?= h($f['note']) ?>" maxlength="255"></label>
  </div>
  <div class="actions"><button class="btn pri" type="submit">Save entry</button><?= $cur ? btn(url('cash'), 'Stop editing') : '' ?></div>
</form>
<?php if ($cur): ?><form method="post" data-confirm="Move this cash entry to the Bin?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete this entry</button></form><?php endif; ?>
<form method="post" class="card stack"><?= csrf_field() ?><input type="hidden" name="act" value="open">
  <h2>Opening cash</h2>
  <p class="hint">The cash you had at the start of this day, before anything was received or paid. The cash book counts from this day on.</p>
  <div class="fields">
    <label>Date<input type="date" name="open_date" value="<?= h($open['set'] ? $open['date'] : fy_range(fy_start_year())[1]) ?>" max="<?= date('Y-m-d') ?>" required></label>
    <label>Cash in hand that morning (₹)<input name="open_amount" value="<?= $open['set'] ? h(plain_num($open['amount'])) : '' ?>" inputmode="decimal" required></label>
  </div>
  <div class="actions"><button class="btn" type="submit">Save opening cash</button></div>
</form>
<?php
page_end();
