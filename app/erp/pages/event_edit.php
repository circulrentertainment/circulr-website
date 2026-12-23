<?php
$id = get_int('id');
$ev = $id ? event_get($id) : null;
if ($id && !$ev) { flash('That event isn’t in the ERP.', 'warn'); redirect('events'); }
$n = $id ? (int)q('SELECT COUNT(*) FROM erp_vouchers WHERE event_id = ?', [$id])->fetchColumn() : 0;
$v = $ev ?: ['event_date' => date('Y-m-d'), 'state_code' => setting('biz_state', '18')] + EVENT_BLANK;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'delete' && $ev) {
        if ($n) { flash('This event has ' . $n . ' voucher' . ($n === 1 ? '' : 's') . '. Move those to the Bin first.', 'warn'); redirect('event_edit', ['id' => $id]); }
        $pdo = db();
        $pdo->beginTransaction();
        bin_put('event', $ev['name'], nice_date($ev['event_date']) . ($ev['venue'] !== '' ? ' · ' . $ev['venue'] : ''), ['event' => $ev]);
        q('DELETE FROM erp_events WHERE id = ?', [$id]);
        $pdo->commit();
        erp_log('event_deleted', $ev['name']);
        flash($ev['name'] . ' moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('events');
    }
    $new = event_from_post();
    $v = $new + $v;
    $err = event_error($new);
    if (!$err) {
        $pdo = db();
        $pdo->beginTransaction();
        $id = event_save($new, $id);
        $pdo->commit();
        erp_log('event_saved', $new['name']);
        flash($new['name'] . ' saved.');
        redirect('vouchers', ['event' => $id]);
    }
}
page_start($ev ? 'Edit event' : 'New event', 'vouchers');
echo head_row('TICKETED EVENT', $ev ? 'Edit event' : 'New event', btn($id ? url('vouchers', ['event' => $id]) : url('events'), 'Back'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<form method="post" class="card stack"><?= csrf_field() ?>
  <div class="fields">
    <label class="span2">Event name<input name="name" value="<?= h($v['name']) ?>" maxlength="160" placeholder="F1 Watch Party, Trivia Night…" required></label>
    <label>Date<input type="date" name="event_date" value="<?= h($v['event_date']) ?>" required></label>
    <label>Venue<input name="venue" value="<?= h($v['venue']) ?>" maxlength="160" placeholder="Knox, Guwahati"></label>
    <label>State<select name="state_code"><?= state_options($v['state_code']) ?></select></label>
    <label>Notes (optional)<input name="notes" value="<?= h($v['notes']) ?>" maxlength="500"></label>
  </div>
  <p class="hint">An event in your own state charges CGST + SGST. One in another state charges IGST.<?= $n ? ' Changing the state updates its vouchers.' : '' ?></p>
  <div class="actions"><button class="btn pri" type="submit">Save event</button></div>
</form>
<?php if ($ev): ?><form method="post" data-confirm="Move this event to the Bin?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete event</button></form><?php endif;
page_end();
