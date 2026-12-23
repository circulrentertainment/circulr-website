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
        if ($e = payment_error($amt, $on, $inv['balance'])) {
            flash($e, 'err');
        } else {
            q('INSERT INTO erp_payments (invoice_id, paid_on, amount, mode, reference, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
              [$id, $on, $inv['balance'] < 0 ? -$amt : $amt, post('mode', 30), post('reference', 120)]);
            $fresh = invoice($id);
            q('UPDATE erp_invoices SET status = ?, updated_at = NOW() WHERE id = ?', [$fresh['balance'] <= 0.005 ? 'paid' : 'issued', $id]);
            erp_log($inv['balance'] < 0 ? 'refund_added' : 'payment_added', invoice_label($inv) . ' ' . $amt);
            if ($inv['balance'] < 0) flash('Refund of ' . money($amt) . ' recorded. ' . ($fresh['balance'] < -0.005 ? money(-$fresh['balance']) . ' still to refund.' : 'Nothing left to refund.'));
            else flash(money($amt) . ($isSale ? ' received' : ' paid') . '. ' . ($fresh['balance'] <= 0.005 ? invoice_label($inv) . ' is now paid in full.' : money($fresh['balance']) . ' still due.'));
        }
    } elseif ($act === 'commission' && !$isSale && in_array($inv['status'], ['issued', 'paid'], true)) {
        $c = commission_from_post((float)$inv['taxable']);
        if ($e = commission_error($c, (float)$inv['taxable'], round($inv['payable'] + commission_held($inv), 2))) flash($e, 'err');
        else {
            commission_store($id, $c);
            payment_status_refresh($id);
            erp_log('commission_set', invoice_label($inv) . ' ' . $c[1]);
            $fresh = invoice($id);
            flash($c[1] > 0 ? 'Commission of ' . money($c[1]) . ' recorded as income.' . ($c[2] === 'deduct' ? ($fresh['balance'] < -0.005 ? ' You have paid ' . money(-$fresh['balance']) . ' more than is now due.' : ' You now pay ' . money($fresh['payable']) . ' on this bill.') : '') : 'No commission on this bill.');
        }
    } elseif ($act === 'tds' && $isSale && in_array($inv['status'], ['issued', 'paid'], true)) {
        $rate = post('rate', 6);
        $amt = $rate === 'other' ? round(to_num($_POST['tds_amount'] ?? 0), 2) : (float)round((float)$inv['taxable'] * (float)$rate / 100);
        if ($e = tds_client_set($inv, $rate === 'other' ? 0 : (float)$rate, $amt, post('tds_on', 10))) flash($e, 'err');
        else {
            erp_log('client_tds', invoice_label($inv) . ' ' . $amt);
            $fresh = invoice($id);
            flash($amt > 0 ? 'TDS of ' . money($amt) . ' recorded. ' . ($fresh['balance'] > 0.005 ? money($fresh['balance']) . ' still due.' : 'Nothing more is due on this invoice.') : 'TDS taken off this invoice.');
        }
    } elseif ($act === 'paymode') {
        $m = post('mode', 30);
        if (in_array($m, ['Bank transfer', 'UPI', 'Cheque', 'Cash', 'Card'], true)) {
            q('UPDATE erp_payments SET mode = ? WHERE id = ? AND invoice_id = ?', [$m, (int)post('pay_id', 10), $id]);
            flash('Payment marked as ' . $m . '.');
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
$mayEdit = can($isSale ? 'invoices' : 'bills', 'edit');
$editable = $mayEdit && ($inv['status'] === 'draft' || ($inv['uploaded'] && $inv['status'] !== 'cancelled')); // ones you uploaded stay editable
$hasFile = invoice_file_path($inv) !== '';
if ($hasFile) $actions .= '<a class="btn" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['id' => $id])) . '">Open uploaded file</a>';
if ($isSale && $editable) $actions .= btn(url('invoice_edit', ['id' => $id]), $inv['status'] === 'draft' ? 'Edit draft' : 'Edit invoice');
if (!$isSale && $inv['status'] !== 'cancelled') $actions .= btn(url('invoice_edit', ['id' => $id]), 'Edit bill');
if ($isSale) $actions .= btn(url('invoice_print', ['id' => $id]), $inv['status'] === 'draft' ? 'Preview' : 'Print / save PDF', $inv['status'] !== 'draft');

$live = in_array($inv['status'], ['issued', 'paid'], true);
$canPay = $live && $mayEdit && $inv['balance'] > 0.005;
$canRefund = $live && $mayEdit && $inv['balance'] < -0.005;
if ($live) $actions .= btn(url('note_edit', ['invoice' => $id]), 'Credit / debit note') . ($isSale || !$mayEdit ? '' : '<a class="btn" href="#commission">Commission</a>');
if ($canPay && $isSale) $actions .= btn(url('reminder', ['id' => $id]), 'Remind the client');
if ($canPay) $actions .= '<a class="btn" href="#pay">' . ($isSale ? 'Record money received' : 'Record a payment') . '</a>';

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
        <?php if (!$isSale && $inv['linked_id']) { $li = invoice((int)$inv['linked_id']); if ($li) echo '<br>For <a href="' . h(url('invoice', ['id' => $li['id']])) . '">' . h(invoice_label($li)) . '</a>'; } ?>
        <?php if ($inv['deal_id'] && can('deals') && ($dl = deal((int)$inv['deal_id']))) echo '<br>Deal: <a href="' . h(url('deal', ['id' => $dl['id']])) . '">' . h(deal_label($dl)) . '</a>';
        if ($inv['event_id'] && ($ev = q('SELECT * FROM erp_events WHERE id = ?', [$inv['event_id']])->fetch())) echo '<br>Event: ' . h(event_label($ev)); ?></div>
    </div>
  </section>
  <section class="card flush">
    <div class="tw"><table class="t"><thead><tr><th scope="col">Description</th><th scope="col">HSN/SAC</th><th scope="col" class="r">Qty</th><th scope="col" class="r">Rate</th><th scope="col" class="r">GST</th><th scope="col" class="r">Amount</th></tr></thead><tbody>
    <?php foreach ($inv['lines'] as $l): ?>
      <tr><td><b><?= h($l['description']) ?></b></td><td class="mono"><?= h($l['sac']) ?></td><td class="r"><?= h(rtrim(rtrim((string)$l['qty'], '0'), '.')) ?></td><td class="r"><?= money((float)$l['rate']) ?></td><td class="r"><?= h(rtrim(rtrim((string)$l['gst_rate'], '0'), '.')) ?>%</td><td class="r"><?= money((float)$l['amount']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php if ($isSale): $agrs = invoice_contracts($id); ?>
  <section class="card flush" id="agreement"><div class="card-h"><h2>Agreement</h2><?php if ($mayEdit && !$agrs && $inv['status'] !== 'cancelled'): ?><a href="<?= h(url('contract', ['invoice' => $id])) ?>">+ Add an agreement</a><?php endif; ?></div>
  <?php if (!$agrs): ?><p class="empty">None. It’s optional.</p><?php else: ?><div class="tw"><table class="t"><tbody><?php foreach ($agrs as $c): ?><tr><td><b><?= h($c['title']) ?></b><br><span class="muted small"><?= $c['my_sign'] ? 'With your signature' : 'Without your signature' ?><?= $c['status'] !== 'signed' && ($g = contract_gaps($c['body'])) ? ' · ' . count($g) . ' to fill in' : '' ?></span><?= contract_fee_off($c, $inv) ? '<br><span class="small del">Check the fee: the invoice’s amount isn’t in the wording.</span>' : '' ?></td><td><?= contract_chip($c) ?></td><td class="nowrap"><?php if ($mayEdit): ?><a href="<?= h(url('contract', ['id' => $c['id']])) ?>">Edit or add the signed copy</a> · <?php endif; ?><a href="<?= h(url('contract_print', ['id' => $c['id']])) ?>">Print / save PDF</a><?= contract_file($c) !== '' ? ' · <a target="_blank" rel="noopener" href="' . h(url('docfile', ['k' => 'contract', 'id' => $c['id']])) . '">Signed copy</a>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <?php endif; ?>
  <?php if (in_array($inv['status'], ['issued', 'paid'], true) || $inv['payments']): ?>
  <section class="card stack" id="pay">
    <h2><?= $isSale ? 'Payments received' : 'Payments made' ?></h2>
    <?php if ($inv['status'] !== 'cancelled'): ?><p class="paybar"><b><?= money($inv['paid']) ?></b> <?= $isSale ? 'received' : 'paid' ?> of <?= money($inv['payable']) ?><?php $after = array_filter([(float)$inv['tds'] > 0 ? 'TDS' : '', $inv['notes'] ? 'notes' : '', commission_held($inv) > 0 ? 'commission' : '']); echo $after ? ' (after ' . implode(', ', $after) . ')' : ''; ?> · <?= $inv['balance'] > 0.005 ? '<b>' . money($inv['balance']) . '</b> still due' : ($inv['balance'] < -0.005 ? '<b>' . money(-$inv['balance']) . '</b> ' . ($isSale ? 'to refund to the client' : 'due back from the vendor') : 'nothing due') ?></p>
    <progress class="payprog" max="100" value="<?= $inv['payable'] > 0 ? min(100, round($inv['paid'] / $inv['payable'] * 100, 1)) : 0 ?>" aria-label="Share paid"></progress><?php endif; ?>
    <?php if ($inv['payments']): ?>
      <div class="tw"><table class="t"><thead><tr><th scope="col">Date</th><th scope="col">Mode</th><th scope="col">Reference</th><th scope="col" class="r">Amount</th><th scope="col"><span class="sr">Remove</span></th></tr></thead><tbody>
      <?php foreach ($inv['payments'] as $pay): ?>
        <tr><td><?= h(nice_date($pay['paid_on'])) ?></td><td><?= (float)$pay['amount'] < 0 ? '<b>Refund</b> ' : '' ?><?php if ($pay['mode'] !== '') echo h($pay['mode']); else { ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="paymode"><input type="hidden" name="pay_id" value="<?= (int)$pay['id'] ?>"><select name="mode" data-autosubmit aria-label="Payment mode"><option value="">Set mode…</option><option>Bank transfer</option><option>UPI</option><option>Cheque</option><option>Cash</option><option>Card</option></select></form><?php } ?></td><td><?= h($pay['reference']) ?></td><td class="r"><?= money((float)$pay['amount']) ?></td>
        <td><form method="post" data-confirm="Move this payment to the Bin? You can restore it for 30 days."><?= csrf_field() ?><input type="hidden" name="act" value="unpay"><input type="hidden" name="payment_id" value="<?= (int)$pay['id'] ?>"><button class="linkbtn small" type="submit">Remove</button></form></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><p class="muted">None yet.</p><?php endif; ?>
    <?php if ($canPay || $canRefund): $due = abs($inv['balance']); ?>
    <h3><?= $canRefund ? ($isSale ? 'Record a refund to the client' : 'Record a refund from the vendor') : ($isSale ? 'Record money received' : 'Record a payment you made') ?></h3>
    <p class="hint">Full or part: type any amount from <?= money(min(1, $due)) ?> to <?= money($due) ?>. Add as many part <?= $canRefund ? 'refunds' : 'payments' ?> as you need.</p>
    <form method="post" class="fields four" data-pay data-balance="<?= h(number_format($due, 2, '.', '')) ?>">
      <?= csrf_field() ?><input type="hidden" name="act" value="pay">
      <label>Amount (₹)<input name="amount" inputmode="decimal" value="<?= h(number_format($due, 2, '.', '')) ?>" required></label>
      <label>Date<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" required></label>
      <label>Mode<select name="mode"><option>Bank transfer</option><option>UPI</option><option>Cheque</option><option>Cash</option><option>Card</option></select></label>
      <label>Reference<input name="reference" maxlength="120" placeholder="UTR / cheque no."></label>
      <div class="span2 pay-row"><button type="button" class="pill" data-share="25">25%</button><button type="button" class="pill" data-share="50">Half</button><button type="button" class="pill" data-share="100">Full balance</button><span class="hint" data-left role="status"></span></div>
      <button class="btn pri" type="submit"><?= $canRefund ? 'Record refund' : 'Record payment' ?></button>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  <?php if ($isSale && $live && $mayEdit): $rt = (float)$inv['tds'] > 0 ? ((float)$inv['tds_rate'] > 0 ? plain_num($inv['tds_rate']) : 'other') : '0'; ?>
  <section class="card stack" id="tds">
    <h2>TDS the client deducted</h2>
    <p class="hint">Clients often keep back 1%, 2% or 10% of the amount before GST and pay it to the government for you. Record it here so the invoice isn’t left showing a small amount due.</p>
    <form method="post" class="fields four" data-tds data-base="<?= h((string)(float)$inv['taxable']) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="tds">
      <label>How much<select name="rate"><?php foreach (array_unique(['0', '1', '2', '10', $rt === 'other' ? '0' : $rt]) as $x) echo '<option value="' . h($x) . '"' . ($x === $rt ? ' selected' : '') . '>' . ($x === '0' ? 'None' : h($x) . '% · ' . money(round((float)$inv['taxable'] * (float)$x / 100))) . '</option>'; ?><option value="other"<?= $rt === 'other' ? ' selected' : '' ?>>Another amount</option></select></label>
      <label data-tds-amt>Amount (₹)<input name="tds_amount" inputmode="decimal" value="<?= $rt === 'other' ? h(plain_num($inv['tds'])) : '' ?>"></label>
      <label>Deducted on<input type="date" name="tds_on" value="<?= h($inv['tds_on'] ?: date('Y-m-d')) ?>"></label>
      <button class="btn" type="submit">Save TDS</button></form>
    <?php if ((float)$inv['tds'] > 0): ?><a class="small" href="<?= h(url('tds')) ?>">Track the certificate on the TDS page →</a><?php endif; ?>
  </section>
  <?php endif; ?>
  <?php if (!$isSale && $live && $mayEdit): ?>
  <section class="card stack" id="commission">
    <h2>Commission you earn</h2>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="commission">
      <?= commission_fields($inv, (float)$inv['taxable']) ?>
      <div><button class="btn sm" type="submit">Save commission</button></div>
    </form>
  </section>
  <?php endif; ?>
  <?php if ($live || $inv['notes']): ?>
  <section class="card stack" id="notes">
    <h2>Credit &amp; debit notes</h2>
    <?php if ($inv['notes']): ?>
    <div class="tw"><table class="t"><thead><tr><th scope="col">Note</th><th scope="col">Date</th><th scope="col">For</th><th scope="col" class="r">Total</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
    <?php foreach ($inv['notes'] as $nt): $nk = note_kind($inv['kind'], $nt); ?>
      <tr><td><span class="mono"><?= h(note_label($nt)) ?></span><br><span class="muted small"><?= h($nk[3]) ?></span></td><td><?= h(nice_date($nt['note_date'])) ?></td><td><?= h($nt['reason']) ?></td><td class="r"><b><?= money((float)$nt['adj']) ?></b></td>
      <td class="nowrap"><?php if ($live): ?><a class="small" href="<?= h(url('note_edit', ['id' => $nt['id']])) ?>">Edit</a><?php endif; ?><?= $nt['issued_by'] === 'us' ? ' <a class="small" href="' . h(url('note_print', ['id' => $nt['id']])) . '">Print</a>' : '' ?><?= note_file_path($nt) !== '' ? ' <a class="small" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['k' => 'note', 'id' => $nt['id']])) . '">File</a>' : '' ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php else: ?><p class="muted">None. Use a note when the amount changes after the <?= $isSale ? 'invoice was sent' : 'bill was made' ?>: a discount, a cancellation or an extra charge.</p><?php endif; ?>
    <?php if ($live): ?><div><a class="btn sm" href="<?= h(url('note_edit', ['invoice' => $id])) ?>">+ Add credit or debit note</a></div><?php endif; ?>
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
  <?php foreach (['credit' => 'Credit notes', 'debit' => 'Debit notes'] as $t => $l) { $x = array_sum(array_map(function ($n) use ($t) { return $n['type'] === $t ? (float)$n['adj'] : 0.0; }, $inv['notes'])); if (abs($x) > 0.005) echo '<div class="row"><span>' . $l . '</span><b>' . ($x > 0 ? '+' : '') . money($x) . '</b></div>'; } ?>
  <?php if ((float)$inv['commission'] > 0): ?><div class="row"><span>Your commission<?= commission_held($inv) > 0 ? '' : ' (paid separately)' ?></span><b><?= commission_held($inv) > 0 ? '−' : '' ?><?= money((float)$inv['commission']) ?></b></div><?php endif; ?>
  <?php if ($inv['notes'] || commission_held($inv) > 0): ?><div class="row"><span>Now payable</span><b><?= money($inv['payable']) ?></b></div><?php endif; ?>
  <?php if (!in_array($inv['status'], ['draft', 'cancelled'], true)): ?>
    <div class="row"><span><?= $isSale ? 'Received' : 'Paid' ?></span><b><?= money($inv['paid']) ?></b></div>
    <div class="row"><span><?= $inv['balance'] < -0.005 ? 'To refund' : 'Balance' ?></span><b><?= money(abs($inv['balance'])) ?></b></div>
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
      : 'Move ' . invoice_label($inv) . ' to the Bin, with its lines, payments and notes? You can restore it for ' . BIN_DAYS . ' days. If it was already sent to the client, cancelling is usually better for GST records.') ?>">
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
