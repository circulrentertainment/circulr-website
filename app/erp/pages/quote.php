<?php
$id = get_int('id');
$r = quote($id);
if (!$r) { flash('That quote isn’t in the ERP.', 'warn'); redirect('quotes'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'delete') {
        quote_bin($r);
        erp_log('quote_deleted', $r['number']);
        flash($r['number'] . ' moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('quotes');
    } elseif ($act === 'invoice') {
        [$iid, $why] = quote_to_invoice($r);
        if ($why) { flash($why, 'err'); redirect('quote', ['id' => $id]); }
        erp_log('quote_to_invoice', $r['number']);
        flash('Draft invoice made from ' . $r['number'] . '. Check it, then issue it.');
        redirect('invoice', ['id' => $iid]);
    } elseif (in_array($act, ['sent', 'accepted', 'declined', 'draft'], true)) {
        q('UPDATE erp_quotes SET status = ?, sent_at = IF(? = \'sent\', NOW(), sent_at), updated_at = NOW() WHERE id = ?', [$act, $act, $id]);
        if ($r['deal_id'] && $act === 'sent') deal_stage((int)$r['deal_id'], 'Quoted', true);
        $note = '';
        if ($r['deal_id'] && $act === 'accepted' && ($d = deal((int)$r['deal_id']))) {
            $c = deal_clashes(['stage' => 'Confirmed'] + $d, (int)$d['id']);
            if ($c) $note = ' The deal is not confirmed yet: ' . (can('deals') ? clash_line($c[0]) : 'the artist is busy that day') . '.';
            else { deal_stage((int)$r['deal_id'], 'Confirmed', true); $note = ' The deal is now Confirmed.'; }
        }
        flash('Marked as ' . strtolower(QUOTE_STATUSES[$act]) . '.' . $note, $note !== '' && strpos($note, 'not confirmed') ? 'warn' : 'ok');
    }
    redirect('quote', ['id' => $id]);
}
[$subject, $text] = quote_message($r);
$inv = $r['invoice_id'] && can('invoices') ? q('SELECT * FROM erp_invoices WHERE id = ?', [$r['invoice_id']])->fetch() : null;
$done = $r['invoice_id'] && ($inv || !can('invoices'));
page_start($r['number'], 'quotes');
echo head_row('QUOTE · ' . strtoupper(nice_date($r['quote_date'])), $r['number'], (!$done ? btn(url('quote_edit', ['id' => $id]), 'Edit') : '') . btn(url('quote_edit', ['copy' => $id]), 'Copy') . btn(url('quote_print', ['id' => $id]), 'Print / save PDF', true));
echo invoice_missing_note(); ?>
<div class="grid2 q-top">
<section class="card dark stack"><div class="row"><span>For</span><b><?= h($r['bill_name']) ?></b></div><div class="row"><span>Status</span><?= quote_chip($r['shown']) ?></div><?php if ($r['deal_id'] && can('deals') && ($d = deal((int)$r['deal_id']))): ?><div class="row"><span>Deal</span><a href="<?= h(url('deal', ['id' => $d['id']])) ?>"><?= h(deal_label($d)) ?></a></div><?php endif; ?>
<div class="row total"><span>Total</span><b><?= money((float)$r['total']) ?></b></div><p class="why"><?= h(amount_in_words((float)$r['total'])) ?></p>
<?php if ($inv): ?><a class="btn pri wide" href="<?= h(url('invoice', ['id' => $inv['id']])) ?>">Open <?= h(invoice_label($inv)) ?></a>
<?php elseif (!$done): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="invoice"><button class="btn pri wide" type="submit">Turn into an invoice</button></form><p class="hint">Makes a draft with the same client and lines.<?= $r['party_id'] ? '' : ' The client is saved too.' ?></p><?php endif; ?>
<div class="row-actions"><?php foreach (['sent' => 'Mark as sent', 'accepted' => 'Client said yes', 'declined' => 'Client said no'] as $k => $l) if ($r['status'] !== $k && !$done && !($k === 'sent' && $r['status'] === 'accepted')) echo '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="' . $k . '"><button class="btn sm" type="submit">' . $l . '</button></form>'; ?></div>
<form method="post" data-confirm="Move this quote to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="linkbtn small del" type="submit">Delete this quote</button></form></section>
<section class="card stack msgbox" data-msg-box><h2>Send it</h2><ol class="steps"><li>Click <b>Print / save PDF</b> and save the file.</li><li>Open the message below and attach the PDF.</li><li>Check it and send it, then mark the quote as sent.</li></ol><label>Message<textarea rows="9" data-text><?= h($text) ?></textarea></label><input type="hidden" data-subject value="<?= h($subject) ?>"><div class="row-actions"><?= send_links($r['phone'], $r['email'], $subject, $text) ?: '<span class="hint">Add the client’s phone or email with Edit.</span>' ?></div></section>
</div>
<div class="docwrap"><?= quote_doc($r) ?></div>
<?php
page_end('msg.js');
