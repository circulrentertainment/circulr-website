<?php
// Event vouchers: the register, what they add up to, and the entries for the accountant.
$eid = get_int('event');
$ev = $eid ? event_get($eid) : null;
if (!$ev) $eid = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ids = array_map('intval', array_filter((array)($_POST['ids'] ?? []), 'is_scalar'));
    $act = post('act');
    $n = 0;
    if ($act === 'delete') {
        $n = delete_vouchers($ids);
        if ($n) flash($n . ' voucher' . ($n === 1 ? '' : 's') . ' moved to the Bin. You can restore ' . ($n === 1 ? 'it' : 'them') . ' for ' . BIN_DAYS . ' days.');
    } elseif ($act === 'cancel' || $act === 'uncancel') {
        foreach (voucher_pick($ids) as $r) { q('UPDATE erp_vouchers SET cancelled = ?, updated_at = NOW() WHERE id = ?', [$act === 'cancel' ? 1 : 0, $r['id']]); $n++; }
        if ($n) flash($n . ' voucher' . ($n === 1 ? '' : 's') . ($act === 'cancel' ? ' cancelled. They stay on record and no longer count in sales, GST or cash.' : ' counted again.'));
    }
    if ($n) erp_log('vouchers_' . $act, (string)$n);
    else flash('Tick the vouchers first.', 'warn');
    redirect('vouchers', $eid ? ['event' => $eid] : []);
}
$per = period_get('all');
$find = clean_text($_GET['find'] ?? '', 80);
$mode = clean_text($_GET['m'] ?? '', 10);
$set = get_int('set');
$where = voucher_where($per['a'], $per['b'], $eid, $find, $mode);
if ($set) { $where[0] .= ' AND v.set_id = ?'; $where[1][] = $set; }
$keep = array_filter(['event' => $eid, 'find' => $find, 'm' => $mode, 'set' => $set]);
$csv = clean_text($_GET['csv'] ?? '', 10);
if ($csv === 'register' || $csv === 'daily') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-vouchers-' . ($csv === 'daily' ? 'summary-' : '') . $per['file'] . '.csv"');
    $out = fopen('php://output', 'w');
    $line = function (array $r) use ($out) { fwrite($out, implode(',', array_map('csv_cell', $r)) . "\r\n"); };
    fwrite($out, "\xEF\xBB\xBF");
    if ($csv === 'daily') {
        $line(['Date', 'Event', 'Venue', 'Place of supply', 'SAC', 'GST rate %', 'Vouchers', 'First no', 'Last no', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total', 'Cash', 'UPI', 'Bank']);
        foreach (voucher_groups($where) as $g) {
            $line([$g['vdate'], $g['name'], $g['venue'], $g['state_code'] . '-' . state_name($g['state_code']), $g['sac'], $g['gst_rate'], $g['n'],
                q('SELECT number FROM erp_vouchers WHERE id = ?', [$g['first_id']])->fetchColumn(), q('SELECT number FROM erp_vouchers WHERE id = ?', [$g['last_id']])->fetchColumn(),
                $g['taxable'], $g['cgst'], $g['sgst'], $g['igst'], $g['total'], $g['cash'], $g['upi'], $g['bank']]);
        }
        exit;
    }
    $line(['Voucher no', 'Date', 'Status', 'Issued to', 'Phone', 'Event', 'Event date', 'Venue', 'Place of supply', 'For', 'SAC', 'GST rate %', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total', 'Cash', 'UPI', 'Bank', 'Reference', 'Note']);
    $st = q("SELECT v.*, e.name event_name, e.event_date, e.venue, e.state_code FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id WHERE {$where[0]} ORDER BY v.vdate, v.id", $where[1]);
    while ($r = $st->fetch()) {
        $x = function (string $k) use ($r) { return $r['cancelled'] ? '0.00' : $r[$k]; }; // cancelled ones are listed at zero, so columns add up
        $line([$r['number'], $r['vdate'], $r['cancelled'] ? 'Cancelled' : 'Received', $r['issued_to'], $r['phone'], $r['event_name'], $r['event_date'], $r['venue'], $r['state_code'] . '-' . state_name($r['state_code']),
            $r['ticket'], $r['sac'], $r['gst_rate'], $x('taxable'), $x('cgst'), $x('sgst'), $x('igst'), $x('total'), $x('pay_cash'), $x('pay_upi'), $x('pay_bank'), $r['reference'], $r['notes']]);
    }
    exit;
}
$groups = voucher_groups($where, false);
$T = voucher_sum($groups);
$count = (int)q("SELECT COUNT(*) FROM erp_vouchers v WHERE {$where[0]}", $where[1])->fetchColumn();
$size = $set ? VOUCHER_MAX : 100; // a set just made shows whole, ready to print
$pages = max(1, (int)ceil($count / $size));
$pg = min($pages, max(1, get_int('pg')));
$rows = q("SELECT v.*, e.name event_name FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id WHERE {$where[0]} ORDER BY v.vdate DESC, v.set_id DESC, v.id LIMIT $size OFFSET " . ($pg - 1) * $size, $where[1])->fetchAll();
page_start('Event vouchers', 'vouchers');
echo head_row($ev ? 'EVENT · ' . strtoupper(nice_date($ev['event_date'])) . ($ev['venue'] !== '' ? ' · ' . mb_strtoupper($ev['venue']) : '') : 'TICKETS SOLD WITHOUT AN INVOICE', $ev ? $ev['name'] : 'Event vouchers',
    btn(url('events'), 'All events') . ($ev ? btn(url('event_edit', ['id' => $eid]), 'Edit event') : '') . btn(url('voucher_edit', $eid ? ['event' => $eid] : []), '+ New vouchers', true));
echo period_bar('vouchers', $per, $keep);
?>
<form class="filters" method="get"><input type="hidden" name="p" value="vouchers"><?php foreach ($per['q'] as $k => $x) echo '<input type="hidden" name="' . h($k) . '" value="' . h($x) . '">'; ?>
  <label class="inline">Event <select name="event" data-autosubmit><option value="">All</option><?php foreach (q('SELECT * FROM erp_events ORDER BY event_date DESC, id DESC')->fetchAll() as $e) echo '<option value="' . (int)$e['id'] . '"' . ((int)$e['id'] === $eid ? ' selected' : '') . '>' . h(event_label($e)) . '</option>'; ?></select></label>
  <label class="inline">Show <select name="m" data-autosubmit><?php foreach (['' => 'All', 'cash' => 'With cash', 'upi' => 'With UPI', 'bank' => 'With bank transfer', 'cancelled' => 'Cancelled'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $mode ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
  <label class="inline">Find <input name="find" value="<?= h($find) ?>" placeholder="Number, name, phone"></label>
  <button class="btn sm" type="submit">Find</button>
  <?php if ($set): ?><a class="btn sm" href="<?= h(url('vouchers', array_diff_key($keep, ['set' => 1]) + $per['q'])) ?>">Showing one set. Show all</a><?php endif; ?>
</form>
<div class="kpis">
  <div class="kpi dark"><div class="lab">Received</div><div class="val"><?= money($T['total']) ?></div><div class="sub"><?= $T['n'] ?> voucher<?= $T['n'] === 1 ? '' : 's' ?> · <?= h($per['label']) ?></div></div>
  <div class="kpi"><div class="lab">Income before GST</div><div class="val"><?= money($T['taxable']) ?></div><div class="sub">GST in it: <?= money($T['tax']) ?></div></div>
  <div class="kpi"><div class="lab">How it came in</div><div class="val sm3"><span>Cash <b><?= money($T['cash']) ?></b></span><span>UPI <b><?= money($T['upi']) ?></b></span><span>Bank <b><?= money($T['bank']) ?></b></span></div></div>
</div>
<?php if ($T['n']): ?>
<section class="card stack"><h2>For your accountant</h2>
  <p class="hint">The accounting entry for all the vouchers shown here (<?= h(strtolower($per['label']) === 'all dates' ? 'all dates' : $per['label']) ?>). Cancelled ones are left out.</p>
  <div class="tw"><table class="t"><thead><tr><th scope="col">Account</th><th scope="col" class="r">Debit</th><th scope="col" class="r">Credit</th></tr></thead><tbody>
  <?php foreach (['cash' => 'Cash in hand', 'upi' => 'Bank (UPI receipts)', 'bank' => 'Bank (transfers)'] as $k => $l) if ($T[$k] > 0) echo '<tr><td>' . $l . '</td><td class="r">' . money($T[$k]) . '</td><td></td></tr>';
  foreach ($groups as $g) echo '<tr><td>Event ticket income, GST ' . h(plain_num($g['gst_rate'])) . '%' . ($g['state_code'] !== setting('biz_state', '18') ? ', ' . h(state_name($g['state_code'])) : '') . ' <span class="muted small">(' . (int)$g['n'] . ')</span></td><td></td><td class="r">' . money((float)$g['taxable']) . '</td></tr>';
  foreach (['cgst' => 'Output CGST', 'sgst' => 'Output SGST', 'igst' => 'Output IGST'] as $k => $l) if ($T[$k] > 0) echo '<tr><td>' . $l . '</td><td></td><td class="r">' . money($T[$k]) . '</td></tr>'; ?>
  </tbody><tfoot><tr><th scope="row">Total</th><td class="r"><b><?= money($T['cash'] + $T['upi'] + $T['bank']) ?></b></td><td class="r"><b><?= money($T['taxable'] + $T['tax']) ?></b></td></tr></tfoot></table></div>
  <div class="row-actions"><a class="btn sm" href="<?= h(url('vouchers', $keep + $per['q'] + ['csv' => 'daily'])) ?>">Day by day summary (CSV)</a><a class="btn sm" href="<?= h(url('vouchers', $keep + $per['q'] + ['csv' => 'register'])) ?>">Every voucher (CSV)</a></div>
</section>
<?php endif; ?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $keep || $per['key'] !== 'all' ? 'No vouchers match.' : 'No vouchers yet.' ?> <a href="<?= h(url('voucher_edit', $eid ? ['event' => $eid] : [])) ?>">Make some</a>.</p><?php else: ?>
<form method="post" action="<?= h(url('vouchers', $eid ? ['event' => $eid] : [])) ?>"><?= csrf_field() ?>
<div class="bulk"><label class="check"><input type="checkbox" data-checkall> Select all on this page</label>
  <button class="btn sm" type="submit" formaction="<?= h(url('voucher_print')) ?>">Print / save PDF</button>
  <?php if ($mode === 'cancelled'): ?><button class="btn sm" type="submit" name="act" value="uncancel">Undo cancel</button><?php else: ?><button class="btn sm" type="submit" name="act" value="cancel" data-confirm="Cancel the ticked vouchers? They stay on record but no longer count in sales, GST or cash.">Cancel</button><?php endif; ?>
  <button class="btn sm danger" type="submit" name="act" value="delete" data-confirm="Move the ticked vouchers to the Bin? You can restore them for <?= BIN_DAYS ?> days.">Delete</button></div>
<div class="tw"><table class="t"><thead><tr><th scope="col"><span class="sr">Select</span></th><th scope="col">Voucher</th><th scope="col">Date</th><th scope="col">Issued to</th><th scope="col">For</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col">Paid by</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr<?= $r['cancelled'] ? ' class="offrow"' : '' ?>><td><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select <?= h($r['number']) ?>"></td>
<td><a class="mono" href="<?= h(url('voucher_edit', ['id' => $r['id']])) ?>"><?= h($r['number']) ?></a><?= $r['cancelled'] ? '<br>' . status_chip('cancelled') : '' ?></td><td class="nowrap"><?= h(nice_date($r['vdate'])) ?></td><td><?= h($r['issued_to']) ?></td>
<td><?= h($r['ticket']) ?><?= $eid ? '' : '<br><span class="muted small">' . h($r['event_name']) . '</span>' ?></td><td class="r"><?= money($r['cgst'] + $r['sgst'] + $r['igst']) ?><br><span class="muted small"><?= h(plain_num($r['gst_rate'])) ?>%</span></td><td class="r"><b><?= money((float)$r['total']) ?></b></td><td><?= h(voucher_paid($r)) ?></td>
<td class="nowrap"><a class="small" href="<?= h(url('voucher_edit', ['id' => $r['id']])) ?>">Edit</a> <a class="small" href="<?= h(url('voucher_edit', ['from' => $r['id']])) ?>">Duplicate</a></td></tr><?php endforeach; ?>
</tbody></table></div></form>
<?php if ($pages > 1): ?><div class="card-f"><?= $pg > 1 ? '<a href="' . h(url('vouchers', $keep + $per['q'] + ['pg' => $pg - 1])) . '">← Newer</a> ' : '' ?>Page <?= $pg ?> of <?= $pages ?> (<?= $count ?> vouchers)<?= $pg < $pages ? ' <a href="' . h(url('vouchers', $keep + $per['q'] + ['pg' => $pg + 1])) . '">Older →</a>' : '' ?></div><?php endif; ?>
<?php endif; ?>
</section>
<?php
page_end();
