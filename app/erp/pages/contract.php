<?php
// One agreement: check the wording, print it, then keep the signed copy.
$id = get_int('id');
$c = $id ? contract($id) : null;
if ($id && !$c) { flash('That contract isn’t in the ERP.', 'warn'); redirect('deals'); }
$d = deal($c ? (int)$c['deal_id'] : get_int('deal'));
if (!$d) { flash('Open the deal first, then add its contract.', 'warn'); redirect('deals'); }
$art = null;
foreach ($d['artists'] as $a) if ((int)$a['id'] === get_int('artist')) $art = $a;
$v = $c ?: contract_draft($d, $art);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($c && $act === 'delete') {
        contract_bin($c);
        erp_log('contract_deleted', $c['title']);
        flash('Contract moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('deal', ['id' => $d['id']]);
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
            flash('Signed copy saved with the deal.');
        }
        redirect('contract', ['id' => $id]);
    }
    $v = ['who' => post('who', 200), 'title' => post('title', 200), 'contract_date' => post('contract_date', 10), 'body' => str_replace("\r\n", "\n", post('body', 30000))] + $v;
    if ($c && $c['status'] === 'signed') $err = 'This one is signed, so its wording can’t change. Make a new one instead.';
    elseif ($v['who'] === '' || $v['title'] === '' || $v['body'] === '') $err = 'The name, title and wording can’t be empty.';
    elseif (!real_date($v['contract_date'])) $err = 'Add the date.';
    if (!$err) {
        if ($c) q('UPDATE erp_contracts SET who = ?, title = ?, contract_date = ?, body = ?, updated_at = NOW() WHERE id = ?', [$v['who'], $v['title'], $v['contract_date'], $v['body'], $id]);
        else {
            q('INSERT INTO erp_contracts (deal_id, side, who, title, contract_date, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())', [$d['id'], $v['side'], $v['who'], $v['title'], $v['contract_date'], $v['body']]);
            $id = (int)db()->lastInsertId();
        }
        erp_log('contract_saved', $v['title'] . ', ' . $v['who']);
        flash('Contract saved.');
        redirect('contract', ['id' => $id]);
    }
}
$gaps = contract_gaps($v['body']);
$signed = $c && $c['status'] === 'signed';
page_start($v['title'], 'deals');
echo head_row('CONTRACT · ' . deal_label($d), $v['title'], btn(url('deal', ['id' => $d['id']]), 'Back to the deal') . ($c ? btn(url('contract_print', ['id' => $id]), 'Print / save PDF', true) : ''));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (!$signed) echo '<div class="flash warn">This is standard wording, not legal advice. Have a lawyer check it once before you rely on it.</div>';
if ($gaps && !$signed) echo '<div class="flash info">Still to fill in: ' . h(implode('  ', $gaps)) . '</div>'; ?>
<div class="grid-main"><form method="post" class="card stack"><?= csrf_field() ?><div class="fields"><label class="span2">Title<input name="title" value="<?= h($v['title']) ?>" maxlength="200" required<?= $signed ? ' readonly' : '' ?>></label><label>With<input name="who" value="<?= h($v['who']) ?>" maxlength="200" required<?= $signed ? ' readonly' : '' ?>></label><label>Date<input type="date" name="contract_date" value="<?= h($v['contract_date']) ?>" required<?= $signed ? ' readonly' : '' ?>></label>
<label class="span2">Wording<textarea name="body" rows="34" maxlength="30000" class="c-body"<?= $signed ? ' readonly' : '' ?>><?= h($v['body']) ?></textarea></label></div><?php if (!$signed): ?><p class="hint">Names, addresses and the places to sign are added around this when it prints. Change anything in [square brackets]. A line like “1. Fee” prints as a heading.</p><div><button class="btn pri" type="submit">Save contract</button></div><?php endif; ?></form>
<aside class="card stack"><h2>Signed copy</h2><?php if (!$c): ?><p class="muted">Save the contract first. Then print it, get it signed, and keep the signed copy here.</p><?php else: ?>
<p><?= contract_chip($c) ?><?= $signed && $c['signed_on'] ? ' on ' . h(nice_date($c['signed_on'])) : '' ?></p><?php if (contract_file($c) !== ''): ?><a class="btn" target="_blank" rel="noopener" href="<?= h(url('docfile', ['k' => 'contract', 'id' => $id])) ?>">Open the signed copy</a><?php endif; ?>
<?php if ($c['status'] === 'draft'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="sent"><button class="btn" type="submit">I’ve sent it</button></form><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="signed"><label><?= contract_file($c) !== '' ? 'Replace the signed copy' : 'Upload the signed copy' ?> (PDF, JPG or PNG)<input type="file" name="doc" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png"<?= contract_file($c) === '' ? ' required' : '' ?>></label><label>Signed on<input type="date" name="signed_on" value="<?= h($c['signed_on'] ?: date('Y-m-d')) ?>" required></label><button class="btn<?= $signed ? '' : ' pri' ?>" type="submit">Save signed copy</button></form>
<form method="post" data-confirm="Move this contract<?= contract_file($c) !== '' ? ' and its signed copy' : '' ?> to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="linkbtn small del" type="submit">Delete this contract</button></form><?php endif; ?></aside></div>
<?php
page_end();
