<?php
// Add or change a credit or debit note.
$id = get_int('id');
$n = $id ? note($id) : null;
if ($id && !$n) { flash('That note isn’t in the ERP.', 'warn'); redirect('dashboard'); }
$invId = $n ? (int)$n['invoice_id'] : get_int('invoice');
$inv = $invId ? invoice($invId) : null;

if (!$inv) {
    // Opened from the notes page: first choose what it is against.
    $kind = ($_GET['kind'] ?? '') === 'purchase' ? 'purchase' : 'sale';
    $rows = invoice_rows($kind, "i.status IN ('issued','paid')", [], 5000);
    page_start('New credit or debit note', $kind === 'sale' ? 'invoices' : 'bills');
    echo head_row($kind === 'sale' ? 'SALES' : 'PURCHASES', 'New credit or debit note', btn(url('notes', ['kind' => $kind]), 'Back to notes')); ?>
    <form class="card stack" method="get"><input type="hidden" name="p" value="note_edit">
      <label>Which <?= $kind === 'sale' ? 'invoice' : 'bill' ?> is it against?<select name="invoice" data-autosubmit><option value="">Choose…</option>
      <?php foreach ($rows as $r) echo '<option value="' . (int)$r['id'] . '">' . h(invoice_label($r) . ' · ' . $r['party_name'] . ' · ' . nice_date($r['inv_date']) . ' · ' . money((float)$r['total'])) . '</option>'; ?></select></label>
      <?php if (!$rows): ?><p class="hint">There are no <?= $kind === 'sale' ? 'issued invoices' : 'bills' ?> yet.</p><?php endif; ?>
      <noscript><button class="btn pri" type="submit">Continue</button></noscript>
    </form>
    <?php page_end();
    return;
}
$isSale = $inv['kind'] === 'sale';
if (!in_array($inv['status'], ['issued', 'paid'], true)) {
    flash($inv['status'] === 'draft' ? 'Issue this invoice first. A draft can simply be edited.' : 'This one is cancelled, so notes can’t be added or changed.', 'warn');
    redirect('invoice', ['id' => $inv['id']]);
}
$rates = array_values(array_unique(array_map(function ($l) { return (string)(float)$l['gst_rate']; }, $inv['lines'])));
$v = $n ?: ['type' => '', 'issued_by' => '', 'number' => '', 'note_date' => date('Y-m-d'), 'reason' => '', 'amount' => 0, 'gst_rate' => $rates[0] ?? 0, 'source_file' => ''];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['act'] ?? '') === 'delete' && $n) {
        delete_note($id);
        erp_log('note_deleted', note_label($n));
        flash(note_label($n) . ' moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('invoice', ['id' => $inv['id']]);
    }
    $new = note_from_post($inv);
    if ($new['number'] === '' && $new['issued_by'] === 'us' && $new['note_date'] !== '') $new['number'] = note_next_number($new['type'], $new['note_date']);
    $err = doc_upload_error('doc', false) ?: note_error($new, $inv, $id);
    $v = $new + $v;
    if (!$err) {
        $id = note_save($new, $id);
        erp_log($n ? 'note_edited' : 'note_added', note_label($new + ['id' => $id]) . ' ' . $new['total']);
        $bal = invoice((int)$inv['id'])['balance'];
        flash(note_label($new + ['id' => $id]) . ' saved for ' . money((float)$new['total']) . '. ' . invoice_label($inv) . ($bal > 0.005 ? ' now has ' . money($bal) . ' due.' : ($bal < -0.005 ? ' is overpaid by ' . money(-$bal) . '. Record the refund below when it is made.' : ' has nothing due.')));
        redirect('invoice', ['id' => $inv['id']]);
    }
}
$cur = $v['type'] !== '' ? $v['type'] . '_' . $v['issued_by'] : '';
$hasFile = $n && note_file_path($n) !== '';
$value = (float)$inv['total'];
foreach ($inv['notes'] as $x) if ((int)$x['id'] !== $id) $value += (float)$x['adj'];
page_start($n ? 'Edit note' : 'Add a note', $isSale ? 'invoices' : 'bills');
echo head_row('AGAINST ' . invoice_label($inv), $n ? 'Edit ' . $n['type'] . ' note' : 'Credit or debit note',
    ($hasFile ? '<a class="btn" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['k' => 'note', 'id' => $id])) . '">Open the file</a>' : '')
    . ($n && $n['issued_by'] === 'us' ? btn(url('note_print', ['id' => $id]), 'Print / save PDF') : '') . btn(url('invoice', ['id' => $inv['id']]), 'Back'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="card stack" data-note data-intra="<?= $inv['intra'] ? 1 : 0 ?>" data-value="<?= h(number_format($value, 2, '.', '')) ?>"
  data-own-gstin="<?= h(strtoupper(setting('biz_gstin'))) ?>" data-own-pan="<?= h(strtoupper(setting('biz_pan'))) ?>" data-own-name="<?= h(setting('biz_name', 'Circulr Entertainment')) ?>">
  <?= csrf_field() ?>
  <p><?= h($inv['party']['name']) ?> · <?= h(nice_date($inv['inv_date'])) ?> · total <b><?= money((float)$inv['total']) ?></b><?= abs($value - (float)$inv['total']) > 0.005 ? ' · <b>' . money($value) . '</b> after other notes' : '' ?></p>
  <div class="certbox"><label class="certpick"><span class="btn sm"><?= $hasFile ? 'Replace the file' : 'Upload the note' ?></span>
    <input type="file" name="doc" class="sr" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-one></label>
    <p class="hint" data-msg role="status"><?= $hasFile ? 'A file is saved with this note. A new one takes its place.' : 'Optional. PDF, JPG or PNG. It is read and the fields below are filled in for you to check.' ?></p></div>
  <div class="fields">
    <label class="span2">What kind of note?<select name="nkind" required><option value="">Choose…</option>
      <?php foreach (NOTE_KINDS[$inv['kind']] as $k => $x) echo '<option value="' . $k . '" data-sign="' . $x[2] . '" data-next="' . ($x[1] === 'us' ? h($n && $cur === $k ? $n['number'] : note_next_number($x[0], date('Y-m-d'))) : '') . '"' . ($k === $cur ? ' selected' : '') . '>' . h($x[3] . ': ' . $x[4]) . '</option>'; ?></select></label>
    <label>Note number<input name="number" value="<?= h($v['number']) ?>" maxlength="40" class="mono"></label>
    <label>Date<input type="date" name="note_date" value="<?= h($v['note_date']) ?>" required></label>
    <label class="span2">What it is for<input name="reason" value="<?= h($v['reason']) ?>" maxlength="255" placeholder="e.g. Discount agreed after the show, extra set, cancelled date" required></label>
    <label>Amount before GST (₹)<input name="amount" value="<?= (float)$v['amount'] > 0 ? h(number_format((float)$v['amount'], 2, '.', '')) : '' ?>" inputmode="decimal" required></label>
    <label>GST<select name="gst_rate"><?php foreach (IMPORT_GST_RATES as $g) echo '<option value="' . $g . '"' . ((float)$g === (float)$v['gst_rate'] ? ' selected' : '') . '>' . $g . '%</option>'; ?></select></label>
  </div>
  <?php if (count($rates) > 1): ?><p class="hint">This one has lines at different GST rates. Add a separate note for each rate.</p><?php endif; ?>
  <p class="hint">The GST here changes your GST reports. If one side sends a debit note and the other answers it with a credit note for the same thing, record only one of them. For GST, the seller’s note is the one that counts: check with your CA.</p>
  <p class="imp-total" data-total></p>
  <div class="actions"><button class="btn pri" type="submit" name="act" value="save">Save note</button></div>
</form>
<?php if ($n): ?><form method="post" data-confirm="Move this note<?= $hasFile ? ' and its file' : '' ?> to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete note</button></form><?php endif;
page_end('import.js');
