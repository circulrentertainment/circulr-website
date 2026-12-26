<?php
$id = get_int('id');
$r = $id ? party($id) : null;
$v = $r ?: array_merge(PARTY_BLANK, ['kind' => in_array($_GET['kind'] ?? '', ['client', 'vendor'], true) ? $_GET['kind'] : 'client']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $r && ($_POST['act'] ?? '') === 'delete') {
    delete_party($id);
    erp_log('party_deleted', $r['name'] . ($r['gstin'] ? ' ' . $r['gstin'] : ''));
    flash($r['name'] . ' moved to the Bin. You can restore them from there for ' . BIN_DAYS . ' days.' . (party_use_count($id) ? ' Their invoices and bills are kept as they are.' : ''));
    redirect('parties');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = party_from_post('', 'client');
    $err = party_error($v, $id) ?: party_cert_error('gst_cert');
    if (!$err) {
        $pid = party_save($v, $r ? $id : 0);
        party_cert_store($pid, 'gst_cert');
        flash('Saved ' . $v['name'] . '.');
        redirect($r ? 'party' : 'parties', $r ? ['id' => $id] : []);
    }
}
page_start($r ? 'Edit' : 'New', $v['kind'] === 'vendor' ? 'vendors' : 'clients');
echo head_row('CLIENTS & VENDORS', $r ? $r['name'] : ($v['kind'] === 'vendor' ? 'New vendor' : 'New client'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="card fields narrow-form" data-party-form>
  <?= csrf_field() ?>
  <?= cert_reader('gst_cert') ?>
  <?php if ($r && $r['cert_file']): ?><p class="hint span2">GST certificate on file: <a href="<?= h(url('gstcert', ['id' => $r['id']])) ?>" target="_blank" rel="noopener">open it</a>. Uploading a new one replaces it.</p><?php endif; ?>
  <label class="span2">Type<select name="kind"><?php foreach (['client' => 'Client (you invoice them)', 'vendor' => 'Vendor (you pay them)', 'both' => 'Both'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $v['kind'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
  <?= party_fields($v) ?>
  <div class="span2 actions"><button class="btn pri" type="submit">Save</button><a class="btn" href="<?= h(url('parties')) ?>">Cancel</a></div>
</form>
<?php if ($r): $uses = party_use_count($id); $who = $r['kind'] === 'vendor' ? 'vendor' : 'client'; ?>
<form method="post" class="narrow-form del-party" data-confirm="<?= h('Move ' . $r['name'] . ($r['cert_file'] ? ' and their GST certificate' : '') . ' to the Bin? You can restore them for ' . BIN_DAYS . ' days.' . ($uses ? ' Their ' . $uses . ' invoice' . ($uses > 1 ? 's and bills stay' : ' or bill stays') . ', keeping the name, address, GSTIN and PAN on ' . ($uses > 1 ? 'them' : 'it') . '.' : '')) ?>">
  <?= csrf_field() ?><input type="hidden" name="act" value="delete">
  <button class="linkbtn small del" type="submit">Delete this <?= $who ?></button>
  <span class="hint"><?= $uses ? 'Their ' . $uses . ' invoice' . ($uses > 1 ? 's and bills are' : ' or bill is') . ' kept as they are.' : 'They aren’t on any invoice or bill.' ?></span>
</form>
<?php endif; ?>
<?php
page_end();
