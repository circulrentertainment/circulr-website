<?php
$id = get_int('id');
$e = $id ? expense($id) : null;
if ($id && !$e) { flash('That expense isn’t in the ERP.', 'err'); redirect('expenses'); }
$v = $e ?: ['exp_date' => date('Y-m-d')] + EXPENSE_BLANK;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['act'] ?? '') === 'delete' && $e) {
        delete_expense($id);
        erp_log('expense_deleted', expense_label($e));
        flash('Expense moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        redirect('expenses');
    }
    $v = expense_from_post() + $v;
    [$v['deal_id'], $v['event_id']] = job_from_post();
    $err = doc_upload_error('doc', false) ?: expense_error($v, $id);
    if (!$err) {
        $new = expense_save($v, $id);
        q('UPDATE erp_expenses SET deal_id = ?, event_id = ? WHERE id = ?', [$v['deal_id'], $v['event_id'], $new]);
        erp_log($id ? 'expense_edited' : 'expense_added', expense_label($v) . ' ' . $v['total']);
        flash('Expense saved: ' . money((float)$v['total']) . ' under ' . $v['category'] . '.');
        redirect(($_POST['act'] ?? '') === 'another' ? 'expense_edit' : 'expenses');
    }
}
$hasFile = $e && expense_file_path($e) !== '';
page_start($e ? 'Edit expense' : 'Add an expense', 'expenses');
echo head_row('BUSINESS EXPENSES', $e ? 'Edit expense' : 'Add an expense', ($hasFile ? '<a class="btn" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['k' => 'expense', 'id' => $id])) . '">Open the bill</a>' : '') . btn(url('expenses'), 'Back to expenses'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="card stack exp-form" data-expense data-home="<?= h(setting('biz_state', '18')) ?>" data-own-gstin="<?= h(strtoupper(setting('biz_gstin'))) ?>"
  data-own-pan="<?= h(strtoupper(setting('biz_pan'))) ?>" data-own-name="<?= h(setting('biz_name', 'Circulr Entertainment')) ?>" data-own-email="<?= h(setting('biz_email')) ?>" data-own-phone="<?= h(setting('biz_phone')) ?>">
  <?= csrf_field() ?>
  <div class="certbox"><label class="certpick"><span class="btn sm"><?= $hasFile ? 'Replace the bill' : 'Upload the bill or receipt' ?></span>
    <input type="file" name="doc" class="sr" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-one></label>
    <p class="hint" data-msg role="status"><?= $hasFile ? 'A bill is saved with this expense. A new file takes its place.' : 'Optional. PDF, JPG or PNG. It is read and the fields below are filled in for you to check.' ?></p></div>
  <div class="fields"><?= expense_fields($v) ?>
    <label class="span2">Was it for a show, campaign or event? (optional)<select name="job"><?= job_options((int)($v['deal_id'] ?? 0) ?: null, (int)($v['event_id'] ?? 0) ?: null) ?></select><span class="hint">It then counts as a cost of that show on the Profit page.</span></label></div>
  <p class="imp-total" data-total></p>
  <div class="actions"><button class="btn pri" type="submit" name="act" value="save">Save expense</button><?php if (!$e): ?><button class="btn" type="submit" name="act" value="another">Save and add another</button><?php endif; ?></div>
</form>
<?php if ($e): ?><form method="post" data-confirm="Move this expense<?= $hasFile ? ' and its bill' : '' ?> to the Bin? You can restore it for <?= BIN_DAYS ?> days."><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete expense</button></form><?php endif;
page_end('import.js');
