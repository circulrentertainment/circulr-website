<?php
// One agreement: check the wording, print it, then keep the signed copy.
$id = get_int('id');
$c = $id ? contract($id) : null;
if ($id && !$c) { flash('That contract isn’t in the ERP.', 'warn'); redirect('deals'); }
if ($c) [$d, $inv] = contract_of($c);
else { $inv = get_int('invoice') ? invoice(get_int('invoice')) : null; $d = $inv ? null : deal(get_int('deal')); }
if ($inv && $inv['kind'] !== 'sale') $inv = null;
if (!$d && !$inv) { flash('Open the deal or the invoice first, then add its contract.', 'warn'); redirect('deals'); }
$back = $inv ? ['invoice', ['id' => $inv['id']]] : ['deal', ['id' => $d['id']]];
$maySign = !erp_user() || can('invoices', 'edit'); // the owner's signature
$art = null;
foreach ($d['artists'] ?? [] as $a) if ((int)$a['id'] === get_int('artist')) $art = $a;
$v = $c ?: ($inv ? invoice_contract_draft($inv) : contract_draft($d, $art) + ['my_sign' => 0]);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($c && $act === 'delete') {
        contract_bin($c);
        erp_log('contract_deleted', $c['title']);
        flash('Contract moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect($back[0], $back[1]);
    } elseif ($c && $act === 'sent') {
        q("UPDATE erp_contracts SET status = 'sent', updated_at = NOW() WHERE id = ?", [$id]);
        flash('Marked as sent.');
        redirect('contract', ['id' => $id]);
    } elseif ($c && $act === 'signed') {
        $on = post('signed_on', 10);
        if ($e = doc_upload_error('doc', contract_file($c) === '')) flash($e, 'err');
        elseif (!real_date($on)) flash('Add the date it was signed.', 'err');
        else {
            $n = doc_store('doc', 'contracts', 'contract-' . $id);
            q("UPDATE erp_contracts SET status = 'signed', signed_on = ?, updated_at = NOW()" . ($n !== '' ? ', file = ' . db()->quote($n) : '') . ' WHERE id = ?', [$on, $id]);
            erp_log('contract_signed', $c['title'] . ', ' . $c['who']);
            flash('Signed copy saved.');
        }
        redirect('contract', ['id' => $id]);
    }
    $was = $v['body'];
    if ($maySign) $v['my_sign'] = isset($_POST['my_sign']) ? 1 : 0;
    $v = ['who' => post('who', 200), 'title' => post('title', 200), 'contract_date' => post('contract_date', 10), 'body' => str_replace("\r\n", "\n", post('body', 30000))] + $v;
    if ($c && $c['status'] === 'signed') $err = 'This one is signed, so its wording can’t change. Make a new one instead.';
    elseif ($v['who'] === '' || $v['title'] === '' || $v['body'] === '') $err = 'The name, title and wording can’t be empty.';
    elseif (!real_date($v['contract_date'])) $err = 'Add the date.';
    if (!$err) {
        if ($c) q('UPDATE erp_contracts SET who = ?, title = ?, contract_date = ?, body = ?, my_sign = ?, auto = ?, updated_at = NOW() WHERE id = ?', [$v['who'], $v['title'], $v['contract_date'], $v['body'], (int)$v['my_sign'], $c['auto'] && $v['body'] === $was && $v['title'] === $c['title'] && $v['who'] === $c['who'] ? 1 : 0, $id]);
        else $id = contract_insert(['deal_id' => $d['id'] ?? 0, 'invoice_id' => $inv['id'] ?? null, 'auto' => 0] + $v);
        erp_log('contract_saved', $v['title'] . ', ' . $v['who']);
        flash('Contract saved.');
        redirect('contract', ['id' => $id]);
    }
}
$gaps = contract_gaps($v['body']);
$signed = $c && $c['status'] === 'signed';
page_start($v['title'], $inv ? 'invoices' : 'deals');
echo head_row('CONTRACT · ' . ($inv ? invoice_label($inv) : deal_label($d)), $v['title'], btn(url($back[0], $back[1]), $inv ? 'Back to the invoice' : 'Back to the deal') . ($c ? btn(url('contract_print', ['id' => $id]), 'Print / save PDF', true) : ''));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (!$signed) echo '<div class="flash warn">This is standard wording, not legal advice. Have a lawyer check it once before you rely on it.</div>';
if ($c && $inv && contract_fee_off($c, $inv)) echo '<div class="flash warn">The invoice’s amount, ' . h(money((float)$inv['taxable'])) . ' before GST, isn’t in this wording. Check the fee.</div>';
if ($gaps && !$signed) echo '<div class="flash info">Still to fill in: ' . h(implode('  ', $gaps)) . '</div>'; ?>
<div class="grid-main"><form method="post" class="card stack"><?= csrf_field() ?><div class="fields"><label class="span2">Title<input name="title" value="<?= h($v['title']) ?>" maxlength="200" required<?= $signed ? ' readonly' : '' ?>></label><label>With<input name="who" value="<?= h($v['who']) ?>" maxlength="200" required<?= $signed ? ' readonly' : '' ?>></label><label>Date<input type="date" name="contract_date" value="<?= h($v['contract_date']) ?>" required<?= $signed ? ' readonly' : '' ?>></label>
<label class="span2">Wording<textarea name="body" rows="34" maxlength="30000" class="c-body"<?= $signed ? ' readonly' : '' ?>><?= h($v['body']) ?></textarea></label><?php if ($maySign && !$signed): ?><label class="span2 check"><input type="checkbox" name="my_sign" value="1"<?= $v['my_sign'] ? ' checked' : '' ?>> Put my signature on it</label><?php endif; ?></div><?php if (!$signed): ?><p class="hint">Names, addresses and the places to sign are added around this when it prints. Change anything in [square brackets]. A line like “1. Fee” prints as a heading.</p><div><button class="btn pri" type="submit">Save contract</button></div><?php endif; ?></form>
<aside class="card stack"><h2>Signed copy</h2><?php if (!$c): ?><p class="muted">Save the contract first. Then print it, get it signed, and keep the signed copy here.</p><?php else: ?>
<p><?= contract_chip($c) ?><?= $signed && $c['signed_on'] ? ' on ' . h(nice_date($c['signed_on'])) : '' ?></p><?php if (contract_file($c) !== ''): ?><a class="btn" target="_blank" rel="noopener" href="<?= h(url('docfile', ['k' => 'contract', 'id' => $id])) ?>">Open the signed copy</a><?php endif; ?>
<?php if ($c['status'] === 'draft'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="sent"><button class="btn" type="submit">I’ve sent it</button></form><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="signed"><label><?= contract_file($c) !== '' ? 'Replace the signed copy' : 'Upload the signed copy' ?> (PDF, JPG or PNG)<input type="file" name="doc" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png"<?= contract_file($c) === '' ? ' required' : '' ?>></label><label>Signed on<input type="date" name="signed_on" value="<?= h($c['signed_on'] ?: date('Y-m-d')) ?>" required></label><button class="btn<?= $signed ? '' : ' pri' ?>" type="submit">Save signed copy</button></form>
<form method="post" data-confirm="Move this contract<?= contract_file($c) !== '' ? ' and its signed copy' : '' ?> to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="linkbtn small del" type="submit">Delete this contract</button></form><?php endif; ?></aside></div>
<?php
page_end();
