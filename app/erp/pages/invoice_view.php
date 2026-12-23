<?php
$id = get_int('id');
$inv = invoice($id);
if (!$inv) { flash('That invoice doesn’t exist.', 'warn'); redirect('dashboard'); }
$isSale = $inv['kind'] === 'sale';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'issue' && $isSale && $inv['status'] === 'draft') {
        $no = assign_number($id);
        erp_log('invoice_issued', $no);
        flash('Invoice ' . $no . ' issued.');
    } elseif ($act === 'cancel' && $inv['status'] !== 'cancelled' && $inv['status'] !== 'draft') {
        q("UPDATE erp_invoices SET status = 'cancelled', updated_at = NOW() WHERE id = ?", [$id]);
        erp_log('invoice_cancelled', invoice_label($inv));
        flash(($isSale ? 'Invoice ' : 'Bill ') . invoice_label($inv) . ' cancelled. Its number stays used, as GST rules expect.');
    } elseif ($act === 'delete') {
        delete_invoice($id);
        erp_log($isSale ? 'invoice_deleted' : 'bill_deleted', invoice_label($inv) . ' ' . $inv['total']);
        flash(($inv['number'] === '' ? '' : ($isSale ? 'Invoice ' : 'Bill ')) . invoice_label($inv) . ' moved to the Bin. You can restore it from there for ' . BIN_DAYS . ' days.');
        redirect($isSale ? 'invoices' : 'bills');
    } elseif ($act === 'renumber' && $isSale) {
        $n = post('number', 40);
        if ($inv['status'] === 'draft') {
            $e = $n === '' ? '' : number_error($n, $id);
            if ($e) flash($e, 'err');
            else { q('UPDATE erp_invoices SET want_number = ? WHERE id = ?', [$n, $id]); flash($n === '' ? 'This draft will get the next number in order.' : 'This draft will be issued as ' . $n . '.'); }
        } elseif ($n !== $inv['number']) {
            $e = number_error($n, $id);
            if ($e) flash($e, 'err');
            else {
                $fy = fy_of($inv['inv_date']);
                q('UPDATE erp_invoices SET number = ?, fy = ?, seq = ?, updated_at = NOW() WHERE id = ?', [$n, $fy, free_seq(seq_from_number($n, $fy), $fy, $id), $id]);
                erp_log('invoice_renumbered', $inv['number'] . ' -> ' . $n);
                flash('Invoice number changed from ' . $inv['number'] . ' to ' . $n . '.');
            }
        }
    } elseif ($act === 'pay' && in_array($inv['status'], ['issued', 'paid'], true)) {
        $amt = round(to_num($_POST['amount'] ?? 0), 2);
        $on = post('paid_on', 10);
        if ($amt <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $on)) {
            flash('Add the amount and date of the payment.', 'err');
        } else {
            q('INSERT INTO erp_payments (invoice_id, paid_on, amount, mode, reference, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
              [$id, $on, $amt, post('mode', 30), post('reference', 120)]);
            $fresh = invoice($id);
            q('UPDATE erp_invoices SET status = ?, updated_at = NOW() WHERE id = ?', [$fresh['balance'] <= 0.005 ? 'paid' : 'issued', $id]);
            erp_log('payment_added', invoice_label($inv) . ' ' . $amt);
            flash('Payment of ' . money($amt) . ' recorded.');
        }
    } elseif ($act === 'unpay') {
        delete_payment($id, (int)($_POST['payment_id'] ?? 0));
        erp_log('payment_removed', invoice_label($inv));
        flash('Payment moved to the Bin. You can restore it from there for ' . BIN_DAYS . ' days.');
    }
    redirect('invoice', ['id' => $id]);
}

$p = $isSale ? array_merge($inv['party'], bill_to($inv)) : $inv['party'];
$actions = '';
$editable = $inv['status'] === 'draft' || ($inv['uploaded'] && $inv['status'] !== 'cancelled'); // ones you uploaded stay editable
$hasFile = invoice_file_path($inv) !== '';
if ($hasFile) $actions .= '<a class="btn" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['id' => $id])) . '">Open uploaded file</a>';
if ($isSale && $editable) $actions .= btn(url('invoice_edit', ['id' => $id]), $inv['status'] === 'draft' ? 'Edit draft' : 'Edit invoice');
if (!$isSale && $inv['status'] !== 'cancelled') $actions .= btn(url('invoice_edit', ['id' => $id]), 'Edit bill');
if ($isSale) $actions .= btn(url('invoice_print', ['id' => $id]), $inv['status'] === 'draft' ? 'Preview' : 'Print / save PDF', $inv['status'] !== 'draft');

page_start(invoice_label($inv), $isSale ? 'invoices' : 'bills');
echo head_row(($isSale ? 'SALES INVOICE' : 'PURCHASE BILL') . ' · ' . strtoupper(nice_date($inv['inv_date'])), invoice_label($inv), $actions);
?>
<div class="grid-main">
<div class="stack">
  <section class="card">
    <div class="meta">
      <div><div class="eyebrow"><?= $isSale ? 'BILL TO' : 'FROM' ?></div><b><?= h($p['name']) ?></b><br><span class="pre"><?= h($p['address']) ?></span>
        <?= $p['gstin'] ? '<br>GSTIN ' . h($p['gstin']) : '' ?><br><?= h(state_name($inv['pos'])) ?> (<?= h($inv['pos']) ?>)</div>
      <div><div class="eyebrow">STATUS</div><?= status_chip($inv['shown_status']) ?><?= $inv['uploaded'] ? ' <span class="chip">Uploaded</span>' : '' ?>
        <?= $inv['due_date'] ? '<br>Due ' . h(nice_date($inv['due_date'])) : '' ?>
        <?= $inv['event_ref'] ? '<br><span class="muted">' . h($inv['event_ref']) . '</span>' : '' ?>
        <?php if (!$isSale && $inv['linked_id']) { $li = invoice((int)$inv['linked_id']); if ($li) echo '<br>For <a href="' . h(url('invoice', ['id' => $li['id']])) . '">' . h(invoice_label($li)) . '</a>'; } ?></div>
    </div>
  </section>
  <section class="card flush">
    <div class="tw"><table class="t"><thead><tr><th scope="col">Description</th><th scope="col">HSN/SAC</th><th scope="col" class="r">Qty</th><th scope="col" class="r">Rate</th><th scope="col" class="r">GST</th><th scope="col" class="r">Amount</th></tr></thead><tbody>
    <?php foreach ($inv['lines'] as $l): ?>
      <tr><td><b><?= h($l['description']) ?></b></td><td class="mono"><?= h($l['sac']) ?></td><td class="r"><?= h(rtrim(rtrim((string)$l['qty'], '0'), '.')) ?></td><td class="r"><?= money((float)$l['rate']) ?></td><td class="r"><?= h(rtrim(rtrim((string)$l['gst_rate'], '0'), '.')) ?>%</td><td class="r"><?= money((float)$l['amount']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php if (in_array($inv['status'], ['issued', 'paid'], true) || $inv['payments']): ?>
  <section class="card stack">
    <h2><?= $isSale ? 'Payments received' : 'Payments made' ?></h2>
    <?php if ($inv['payments']): ?>
      <div class="tw"><table class="t"><thead><tr><th scope="col">Date</th><th scope="col">Mode</th><th scope="col">Reference</th><th scope="col" class="r">Amount</th><th scope="col"><span class="sr">Remove</span></th></tr></thead><tbody>
      <?php foreach ($inv['payments'] as $pay): ?>
        <tr><td><?= h(nice_date($pay['paid_on'])) ?></td><td><?= h($pay['mode']) ?></td><td><?= h($pay['reference']) ?></td><td class="r"><?= money((float)$pay['amount']) ?></td>
        <td><form method="post" data-confirm="Move this payment to the Bin? You can restore it for 30 days."><?= csrf_field() ?><input type="hidden" name="act" value="unpay"><input type="hidden" name="payment_id" value="<?= (int)$pay['id'] ?>"><button class="linkbtn small" type="submit">Remove</button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><p class="muted">None yet.</p><?php endif; ?>
    <?php if ($inv['status'] !== 'cancelled' && $inv['balance'] > 0.005): ?>
    <form method="post" class="fields four">
      <?= csrf_field() ?><input type="hidden" name="act" value="pay">
      <label>Amount<input name="amount" inputmode="decimal" value="<?= h(number_format($inv['balance'], 2, '.', '')) ?>" required></label>
      <label>Date<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" required></label>
      <label>Mode<select name="mode"><option>Bank transfer</option><option>UPI</option><option>Cheque</option><option>Cash</option></select></label>
      <label>Reference<input name="reference" maxlength="120" placeholder="UTR / cheque no."></label>
      <button class="btn pri" type="submit">Record payment</button>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<aside class="card dark stack">
  <div class="row"><span>Taxable value</span><b><?= money((float)$inv['taxable']) ?></b></div>
  <?php if ($inv['intra']): ?>
    <div class="row"><span>CGST</span><b><?= money((float)$inv['cgst']) ?></b></div>
    <div class="row"><span>SGST</span><b><?= money((float)$inv['sgst']) ?></b></div>
  <?php else: ?>
    <div class="row"><span>IGST</span><b><?= money((float)$inv['igst']) ?></b></div>
  <?php endif; ?>
  <?php if ((float)$inv['round_off'] != 0): ?><div class="row"><span>Round off</span><b><?= money((float)$inv['round_off']) ?></b></div><?php endif; ?>
  <hr>
  <div class="row total"><span>Total</span><b><?= money((float)$inv['total']) ?></b></div>
  <?php if ((float)$inv['tds'] > 0): ?><div class="row"><span>TDS deducted</span><b>−<?= money((float)$inv['tds']) ?></b></div><?php endif; ?>
  <?php if (!in_array($inv['status'], ['draft', 'cancelled'], true)): ?>
    <div class="row"><span>Paid</span><b><?= money($inv['paid']) ?></b></div>
    <div class="row"><span>Balance</span><b><?= money(max(0, $inv['balance'])) ?></b></div>
  <?php endif; ?>
  <p class="why"><?= h(amount_in_words((float)$inv['total'])) ?></p>
  <?php if ($isSale && $inv['status'] === 'draft'): ?>
    <form method="post" data-confirm="Issue this invoice? It gets the next invoice number and can’t be edited afterwards."><?= csrf_field() ?><input type="hidden" name="act" value="issue"><button class="btn pri wide" type="submit">Issue invoice</button></form>
  <?php elseif ($inv['status'] !== 'cancelled' && $inv['status'] !== 'draft'): ?>
    <form method="post" data-confirm="Cancel <?= h(invoice_label($inv)) ?>? It stays on record as cancelled."><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><button class="linkbtn small" type="submit">Cancel this <?= $isSale ? 'invoice' : 'bill' ?> (keeps it on record)</button></form>
  <?php endif; ?>
  <?php if ($isSale): ?>
  <form method="post" class="stack renum">
    <?= csrf_field() ?><input type="hidden" name="act" value="renumber">
    <label><?= $inv['status'] === 'draft' ? 'Invoice number when issued' : 'Invoice number' ?>
      <input name="number" value="<?= h($inv['status'] === 'draft' ? (string)$inv['want_number'] : $inv['number']) ?>" maxlength="40" class="mono"<?= $inv['status'] === 'draft' ? ' placeholder="Automatic: ' . h(next_invoice_number_preview()) . '"' : ' required' ?>></label>
    <button class="btn sm" type="submit">Save number</button>
  </form>
  <?php endif; ?>
  <form method="post" data-confirm="<?= h($inv['status'] === 'draft'
      ? 'Move this draft to the Bin? You can restore it for ' . BIN_DAYS . ' days.'
      : 'Move ' . invoice_label($inv) . ' to the Bin, with its lines and payments? You can restore it for ' . BIN_DAYS . ' days. If it was already sent to the client, cancelling is usually better for GST records.') ?>">
    <?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="linkbtn small del" type="submit">Delete this <?= $inv['status'] === 'draft' ? 'draft' : ($isSale ? 'invoice' : 'bill') ?></button></form>
</aside>
</div>
<?php if ($isSale): ?>
<section class="stack" aria-label="Invoice as your client will see it">
  <div class="card-h" style="padding:0"><h2>As your client will see it</h2><div class="actions"><?= $editable ? btn(url('invoice_edit', ['id' => $id]), 'Edit everything', true) : '' ?><?= btn(url('invoice_print', ['id' => $id]), 'Print / save PDF') ?></div></div>
  <?php if ($editable): ?><p class="hint">Click any orange “Edit” label on the invoice to change that part.</p><?php endif; ?>
  <?= invoice_missing_note() ?>
  <div class="docwrap<?= $editable ? ' editing' : '' ?>"><?= invoice_doc($inv, $editable) ?></div>
</section>
<?php endif;
page_end();
