<?php
$FIELDS = [
    'Your business (printed at the top and under “From”)' => [
        'biz_name' => ['Business name', 'Circulr Entertainment'], 'biz_address' => ['Address (each line as it should print)', '', 'area'],
        'biz_phone' => ['Phone', ''], 'biz_email' => ['Email', ''], 'biz_social' => ['Instagram (e.g. @circulrentertainment)', ''],
        'biz_state' => ['State', '18', 'state'], 'biz_gstin' => ['GSTIN', ''], 'biz_pan' => ['PAN', ''],
    ],
    'Bank details (printed on every invoice)' => [
        'bank_account_name' => ['Account name', 'Circulr Entertainment'], 'bank_account_no' => ['Account number', ''],
        'bank_account_type' => ['Account type', 'Current Account'], 'bank_ifsc' => ['IFSC', ''],
        'bank_address' => ['Bank branch address', ''], 'bank_upi' => ['UPI ID (optional)', ''],
    ],
    'Invoices' => [
        'number_format' => ['Invoice number format ({FY} = 202627, {N} = 001)', 'CE/{FY}/TI/{N}'],
        'seq_start' => ['Next invoice number this financial year', '1', 'int'],
        'default_sac' => ['Default HSN/SAC code', '999629'],
        'invoice_footer' => ['Footer lines', "100% advance payment to be made before the show.\nThis is a computer generated invoice.", 'area'],
    ],
    'Event vouchers' => [
        'voucher_format' => ['Voucher number format ({FY} = 202627, {N} = 0001)', 'RV/{FY}/{N}'],
        'voucher_title' => ['Title printed on each voucher', 'Voucher receipt'],
        'voucher_sac' => ['Usual SAC code for tickets (optional)', ''],
        'voucher_footer' => ['Line printed at the bottom', 'This is a computer generated receipt.'],
    ],
];
$fy = fy_of(date('Y-m-d'));
$err = '';
$CERT_HOOK = ['biz_name' => 'trade', 'biz_address' => 'address', 'biz_state' => 'state', 'biz_gstin' => 'gstin', 'biz_pan' => 'pan'];
$ALLOWED = [];
foreach ($FIELDS as $group) foreach ($group as $k => $f) $ALLOWED[$k] = $f;

// A details file (made for you once) fills every field and the signature in one go.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'import') {
    $f = $_FILES['details'] ?? null;
    $data = ($f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && $f['size'] < 2097152)
        ? json_decode((string)file_get_contents($f['tmp_name']), true) : null;
    if (!is_array($data) || ($data['type'] ?? '') !== 'circulr-erp-settings' || !is_array($data['settings'] ?? null)) {
        $err = 'That isn’t a Circulr ERP details file.';
    } else {
        $n = 0;
        foreach ($data['settings'] as $k => $val) {
            if (!isset($ALLOWED[$k]) || !is_scalar($val)) continue;
            $val = clean_text((string)$val, ($ALLOWED[$k][2] ?? '') === 'area' ? 1000 : 200);
            if ($k === 'seq_start') { set_setting('seq_start_' . $fy, (string)max(1, (int)$val)); $n++; continue; }
            if ($k === 'biz_gstin' && $val !== '' && !gstin_valid($val)) continue;
            if ($k === 'biz_pan' && $val !== '' && !pan_valid($val)) continue;
            if ($k === 'biz_state' && !isset(GST_STATES[$val])) continue;
            set_setting($k, $val);
            $n++;
        }
        $sig = isset($data['signature_png']) ? base64_decode((string)$data['signature_png'], true) : false;
        if ($sig !== false && strlen($sig) < 1048576) {
            $info = @getimagesizefromstring($sig);
            if ($info && in_array($info['mime'], ['image/png', 'image/jpeg'], true)) {
                file_put_contents(CIRCULR_PRIVATE . '/signature.img', $sig);
                @chmod(CIRCULR_PRIVATE . '/signature.img', 0600);
                $n++;
            }
        }
        erp_log('settings_imported', (string)$n);
        flash('Loaded ' . $n . ' details from the file. Check them below.');
        redirect('settings');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') !== 'import') {
    foreach ($FIELDS as $group) foreach ($group as $k => $f) {
        $type = $f[2] ?? '';
        $val = clean_text($_POST[$k] ?? '', $type === 'area' ? 1000 : 200);
        if (in_array($k, ['biz_gstin', 'biz_pan', 'bank_ifsc'], true)) $val = strtoupper(str_replace(' ', '', $val));
        if ($k === 'biz_gstin' && $val !== '' && !gstin_valid($val)) { $err = 'Your GSTIN doesn’t look right.'; continue; }
        if ($k === 'biz_pan' && $val !== '' && !pan_valid($val)) { $err = 'Your PAN doesn’t look right.'; continue; }
        if ($k === 'biz_state' && !isset(GST_STATES[$val])) continue;
        if ($k === 'seq_start') { set_setting('seq_start_' . $fy, (string)max(1, (int)$val)); continue; }
        set_setting($k, $val);
    }
    if (!empty($_FILES['signature']['tmp_name']) && is_uploaded_file($_FILES['signature']['tmp_name'])) {
        $info = @getimagesize($_FILES['signature']['tmp_name']);
        if ($_FILES['signature']['size'] > 1048576 || !$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true)) {
            $err = 'The signature must be a PNG or JPG under 1 MB.';
        } else {
            move_uploaded_file($_FILES['signature']['tmp_name'], CIRCULR_PRIVATE . '/signature.img');
            @chmod(CIRCULR_PRIVATE . '/signature.img', 0600);
        }
    }
    erp_log('settings_saved');
    if (!$err) { flash('Settings saved.'); redirect('settings'); }
}
page_start('Settings', 'settings');
echo head_row('PRINTED ON YOUR INVOICES', 'Settings', btn(url('security'), 'Password & sign-in'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
$hasSig = is_file(CIRCULR_PRIVATE . '/signature.img');
?>
<form method="post" enctype="multipart/form-data" class="card fields">
  <?= csrf_field() ?><input type="hidden" name="act" value="import">
  <h2 class="span2">Fill everything from a details file</h2>
  <p class="hint span2">If you were given a <b>circulr-erp-details.json</b> file, choose it here. It fills your business details, bank details, invoice numbering and signature in one go. Nothing in it is put on the website.</p>
  <label>Details file<input type="file" name="details" accept=".json,application/json" required></label>
  <div><button class="btn pri" type="submit">Load details</button></div>
</form>
<form method="post" enctype="multipart/form-data" class="stack">
<?= csrf_field() ?>
<?php foreach ($FIELDS as $title => $group): ?>
<section class="card fields"<?= $title === array_keys($FIELDS)[0] ? ' data-party-form' : '' ?>>
  <h2 class="span2"><?= h($title) ?></h2>
  <?php if ($title === array_keys($FIELDS)[0]) echo cert_reader('own_cert'); ?>
  <?php foreach ($group as $k => $f):
    $type = $f[2] ?? '';
    $val = $k === 'seq_start' ? setting('seq_start_' . $fy, '1') : setting($k, $f[1]); ?>
    <label class="<?= $type === 'area' ? 'span2' : '' ?>"><?= h($f[0]) ?>
    <?php if ($type === 'area'): ?><textarea name="<?= h($k) ?>" rows="3"<?= isset($CERT_HOOK[$k]) ? ' data-f="' . $CERT_HOOK[$k] . '"' : '' ?>><?= h($val) ?></textarea>
    <?php elseif ($type === 'state'): ?><select name="<?= h($k) ?>" data-f="state"><?= state_options($val) ?></select>
    <?php else: ?><input name="<?= h($k) ?>" value="<?= h($val) ?>"<?= $type === 'int' ? ' inputmode="numeric"' : '' ?><?= isset($CERT_HOOK[$k]) ? ' data-f="' . $CERT_HOOK[$k] . '"' : '' ?>><?php endif; ?>
    </label>
  <?php endforeach; ?>
  <?php if ($title === 'Invoices'): ?>
    <p class="hint span2">Your next invoice will be <b class="mono"><?= h(next_invoice_number_preview()) ?></b>. If your last invoice this year was CE/<?= h('20' . substr($fy, 0, 2) . substr($fy, 3, 2)) ?>/TI/004, set the next number to 5.</p>
    <label class="span2">Signature (PDF, JPG or PNG, ideally on a white or clear background)
      <input type="file" name="signature" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png">
      <?php if ($hasSig): ?><span class="hint">Saved signature:</span><img class="sig-prev" src="<?= h(url('signature', ['v' => (string)filemtime(CIRCULR_PRIVATE . '/signature.img')])) ?>" alt="Current signature"><?php else: ?><span class="hint"><b>No signature yet.</b> Until you add one, invoices have an empty space above “Authorized Signatory”.</span><?php endif; ?>
    </label>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<div><button class="btn pri" type="submit">Save settings</button></div>
</form>
<?php
page_end();
