<?php
// Make one voucher or many, change one, or copy one.
$id = get_int('id');
$old = $id ? voucher($id) : null;
$copy = !$id && get_int('from') ? voucher(get_int('from')) : null;
if (($id && !$old) || (get_int('from') && !$id && !$copy)) { flash('That voucher isn’t in the ERP.', 'warn'); redirect('vouchers'); }
$home = setting('biz_state', '18');
$v = $old ?: ($copy ? ['number' => ''] + $copy : ['vdate' => date('Y-m-d'), 'event_id' => get_int('event'), 'sac' => setting('voucher_sac')] + VOUCHER_BLANK);
$ne = ['event_date' => date('Y-m-d'), 'state_code' => $home] + EVENT_BLANK;
$qty = 1;
$auto = voucher_next($v['vdate']);
if (!$old) $v['number'] = $auto;
$inSet = $old ? (int)q('SELECT COUNT(*) FROM erp_vouchers WHERE set_id = ? AND id <> ? AND cancelled = 0', [$old['set_id'], $id])->fetchColumn() : 0;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($old && $act === 'delete') {
        delete_vouchers([$id]);
        erp_log('voucher_deleted', $old['number']);
        flash($old['number'] . ' moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('vouchers', ['event' => $old['event_id']]);
    }
    if ($old && ($act === 'cancel' || $act === 'uncancel')) {
        q('UPDATE erp_vouchers SET cancelled = ?, updated_at = NOW() WHERE id = ?', [$act === 'cancel' ? 1 : 0, $id]);
        erp_log('voucher_' . $act, $old['number']);
        flash($act === 'cancel' ? $old['number'] . ' is cancelled. It stays on record and no longer counts in sales, GST or cash.' : $old['number'] . ' counts again.');
        redirect('voucher_edit', ['id' => $id]);
    }
    $new = voucher_from_post();
    $isNewEvent = post('event_id', 10) === 'new';
    $qty = $old ? 1 : max(1, min(VOUCHER_MAX, (int)post('qty', 6)));
    $number = preg_replace('/\s+/', ' ', post('number', 60));
    // An untouched number follows the date's financial year.
    if (!$old && real_date($new['vdate']) && ($number === '' || $number === post('auto_number', 60))) $number = voucher_next($new['vdate']);
    if ($isNewEvent) { $ne = event_from_post('ev_') + $ne; $err = event_error($ne); }
    elseif (!event_get($new['event_id'])) $err = 'Choose the event.';
    $numbers = voucher_series($number, $qty);
    if (!$err && !$old && (int)post('qty', 6) > VOUCHER_MAX) $err = 'Make up to ' . VOUCHER_MAX . ' at a time.';
    $pdo = db();
    if (!$err) {
        $pdo->beginTransaction();
        if ($isNewEvent) $new['event_id'] = event_save(event_from_post('ev_'), 0);
        $calc = voucher_calc($new);
        $err = voucher_error($calc) ?: voucher_number_error($numbers, $id);
        if ($err) { $pdo->rollBack(); if ($isNewEvent) $new['event_id'] = 0; }
        elseif ($old) {
            voucher_update($id, $calc, $number);
            $others = empty($_POST['whole_set']) ? 0 : voucher_apply_to_set($old, $calc);
            $pdo->commit();
            erp_log('voucher_edited', $number . ($others ? ' +' . $others : ''));
            flash($number . ' saved.' . ($others ? ' The same changes were made to ' . $others . ' other voucher' . ($others === 1 ? '' : 's') . '.' : ''));
            redirect('voucher_edit', ['id' => $id]);
        } else {
            $set = voucher_create($calc, $numbers);
            $pdo->commit();
            erp_log('vouchers_made', $numbers[0] . ' x' . $qty . ' ' . $calc['total']);
            flash($qty === 1 ? $numbers[0] . ' saved for ' . money($calc['total']) . '.' : $qty . ' vouchers made: ' . $numbers[0] . ' to ' . $numbers[$qty - 1] . ', ' . money($calc['total']) . ' each, ' . money($calc['total'] * $qty) . ' in all.');
            redirect('vouchers', ['event' => $calc['event_id'], 'set' => $set]);
        }
    }
    $v = ['number' => $number] + $new + $v;
    if ($isNewEvent) $v['event_id'] = -1;
}
$rate = plain_num($v['gst_rate']);
$rateListed = in_array($rate, VOUCHER_GST_RATES, true);
$names = array_values(array_unique(array_merge(VOUCHER_TO, q("SELECT DISTINCT issued_to FROM (SELECT issued_to FROM erp_vouchers ORDER BY id DESC LIMIT 300) x")->fetchAll(PDO::FETCH_COLUMN))));
$tickets = array_values(array_unique(array_merge(['Entry ticket', 'Early bird ticket', 'Couple ticket', 'Group ticket', 'Team entry'], q("SELECT DISTINCT ticket FROM (SELECT ticket FROM erp_vouchers WHERE ticket <> '' ORDER BY id DESC LIMIT 300) x")->fetchAll(PDO::FETCH_COLUMN))));
$list = function (string $lid, array $xs): string { $o = '<datalist id="' . $lid . '">'; foreach ($xs as $x) $o .= '<option value="' . h($x) . '"></option>'; return $o . '</datalist>'; };
page_start($old ? $old['number'] : 'New vouchers', 'vouchers');
echo head_row($old ? 'EVENT VOUCHER' . ($old['cancelled'] ? ' · CANCELLED' : '') : 'EVENT VOUCHERS', $old ? $old['number'] : ($copy ? 'Copy of ' . $copy['number'] : 'New vouchers'),
    ($old ? btn(url('voucher_print', ['id' => $id]), 'Print / save PDF') . btn(url('voucher_edit', ['from' => $id]), 'Duplicate') : '') . btn(url('vouchers', $v['event_id'] > 0 ? ['event' => $v['event_id']] : []), 'Back'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<form method="post" class="stack" data-voucher<?= $old ? '' : ' data-new' ?>><?= csrf_field() ?><input type="hidden" name="auto_number" value="<?= h($auto) ?>">
  <section class="card stack"><h2>Event</h2>
    <div class="fields">
      <label class="span2">Which event?<select name="event_id" required><?= event_options((int)$v['event_id']) ?></select></label>
      <div class="fields span2 billbox" data-newevent hidden>
        <label class="span2">Event name<input name="ev_name" value="<?= h($ne['name']) ?>" maxlength="160" placeholder="F1 Watch Party, Trivia Night…"></label>
        <label>Event date<input type="date" name="ev_event_date" value="<?= h($ne['event_date']) ?>"></label>
        <label>Venue<input name="ev_venue" value="<?= h($ne['venue']) ?>" maxlength="160" placeholder="Knox, Guwahati"></label>
        <label>State<select name="ev_state_code"><?= state_options($ne['state_code']) ?></select></label>
      </div>
    </div>
  </section>
  <section class="card stack"><h2>Voucher</h2>
    <div class="fields">
      <label>Issued to<input name="issued_to" value="<?= h($v['issued_to']) ?>" maxlength="160" list="v-to" required></label>
      <label>Phone (optional)<input name="phone" value="<?= h($v['phone']) ?>" maxlength="30" inputmode="tel"></label>
      <label>What it is for<input name="ticket" value="<?= h($v['ticket']) ?>" maxlength="160" list="v-ticket"></label>
      <label>Voucher date<input type="date" name="vdate" value="<?= h($v['vdate']) ?>" required></label>
      <label>Price of one voucher (₹)<input name="price" value="<?= (float)$v['price'] > 0 ? h(plain_num($v['price'])) : '' ?>" inputmode="decimal" required></label>
      <label>GST on this price<select name="gst_kind"><option value="incl">Already included in the price</option><option value="excl"<?= $v['gst_incl'] ? '' : ' selected' ?>>Added on top of the price</option></select></label>
      <label>GST rate<select name="gst_rate"><?php foreach (VOUCHER_GST_RATES as $g) echo '<option value="' . $g . '"' . ($g === $rate ? ' selected' : '') . '>' . ($g === '0' ? 'No GST (0%)' : $g . '%') . '</option>'; ?><option value="other"<?= $rateListed ? '' : ' selected' ?>>Another %</option></select></label>
      <label data-other hidden>GST %<input name="gst_other" value="<?= $rateListed ? '' : h($rate) ?>" inputmode="decimal"></label>
      <label>SAC code (optional)<input name="sac" value="<?= h($v['sac']) ?>" maxlength="8" inputmode="numeric" class="mono"></label>
    </div>
  </section>
  <section class="card stack"><h2>Payment</h2>
    <div class="fields">
      <label>Received by<select name="pay_mode"><?php foreach (VOUCHER_MODES as $k => $l) echo '<option value="' . $k . '"' . ($k === $v['pay_mode'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
      <label data-split hidden>Cash part of each voucher (₹)<input name="cash_part" value="<?= (float)$v['cash_part'] > 0 ? h(plain_num($v['cash_part'])) : '' ?>" inputmode="decimal"></label>
      <label>Reference (optional)<input name="reference" value="<?= h($v['reference']) ?>" maxlength="120" placeholder="UPI ref, booking ID…"></label>
      <label>Note (optional, printed)<input name="notes" value="<?= h($v['notes']) ?>" maxlength="255"></label>
    </div>
  </section>
  <section class="card stack"><h2><?= $old ? 'Number' : 'How many' ?></h2>
    <div class="fields">
      <?php if (!$old): ?><label>Quantity<input type="number" name="qty" value="<?= $qty ?>" min="1" max="<?= VOUCHER_MAX ?>" required></label><?php endif; ?>
      <label><?= $old ? 'Voucher number' : 'First voucher number' ?><input name="number" value="<?= h($v['number']) ?>" maxlength="40" class="mono" required></label>
    </div>
    <?php if ($inSet): ?><label class="check"><input type="checkbox" name="whole_set" value="1"> Make the same changes to the other <?= $inSet ?> voucher<?= $inSet === 1 ? '' : 's' ?> made with this one <span class="hint">Only what you change here is copied. Each keeps its own number.</span></label><?php endif; ?>
    <p class="hint" data-series></p>
    <p class="imp-total" data-sum role="status"></p>
    <div class="actions"><button class="btn pri" type="submit" name="act" value="save"><?= $old ? 'Save voucher' : 'Make vouchers' ?></button></div>
  </section>
  <?= $list('v-to', $names) . $list('v-ticket', $tickets) ?>
</form>
<?php if ($old): ?><div class="row-actions">
<form method="post"<?= $old['cancelled'] ? '' : ' data-confirm="Cancel this voucher? It stays on record but no longer counts in sales, GST or cash. Use this when the money was returned."' ?>><?= csrf_field() ?><input type="hidden" name="act" value="<?= $old['cancelled'] ? 'uncancel' : 'cancel' ?>"><button class="btn" type="submit"><?= $old['cancelled'] ? 'Undo cancel' : 'Cancel voucher' ?></button></form>
<form method="post" data-confirm="Move this voucher to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete voucher</button></form>
</div><?php endif;
page_end();
