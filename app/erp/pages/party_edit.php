<?php
$id = get_int('id');
$r = $id ? party($id) : null;
$v = $r ?: array_merge(PARTY_BLANK, ['kind' => in_array($_GET['kind'] ?? '', ['client', 'vendor'], true) ? $_GET['kind'] : 'client']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = party_from_post('', 'client');
    $err = party_error($v, $id) ?: party_cert_error('gst_cert');
    if (!$err) {
        $pid = party_save($v, $r ? $id : 0);
        party_cert_store($pid, 'gst_cert');
        flash('Saved ' . $v['name'] . '.');
        redirect('parties');
    }
}
page_start($r ? 'Edit' : 'New', 'parties');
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
<?php
page_end();
