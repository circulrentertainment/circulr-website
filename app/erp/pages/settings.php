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
];
$fy = fy_of(date('Y-m-d'));
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
?>
<form method="post" enctype="multipart/form-data" class="stack">
<?= csrf_field() ?>
<?php foreach ($FIELDS as $title => $group): ?>
<section class="card fields">
  <h2 class="span2"><?= h($title) ?></h2>
  <?php foreach ($group as $k => $f):
    $type = $f[2] ?? '';
    $val = $k === 'seq_start' ? setting('seq_start_' . $fy, '1') : setting($k, $f[1]); ?>
    <label class="<?= $type === 'area' ? 'span2' : '' ?>"><?= h($f[0]) ?>
    <?php if ($type === 'area'): ?><textarea name="<?= h($k) ?>" rows="3"><?= h($val) ?></textarea>
    <?php elseif ($type === 'state'): ?><select name="<?= h($k) ?>"><?= state_options($val) ?></select>
    <?php else: ?><input name="<?= h($k) ?>" value="<?= h($val) ?>"<?= $type === 'int' ? ' inputmode="numeric"' : '' ?>><?php endif; ?>
    </label>
  <?php endforeach; ?>
  <?php if ($title === 'Invoices'): ?>
    <p class="hint span2">Your next invoice will be <b class="mono"><?= h(next_invoice_number_preview()) ?></b>. If your last invoice this year was CE/<?= h('20' . substr($fy, 0, 2) . substr($fy, 3, 2)) ?>/TI/004, set the next number to 5.</p>
    <label class="span2">Signature (PNG or JPG, ideally on a white or clear background)
      <input type="file" name="signature" accept="image/png,image/jpeg">
      <?php if (is_file(CIRCULR_PRIVATE . '/signature.img')): ?><img class="sig-prev" src="<?= h(url('signature')) ?>" alt="Current signature"><?php endif; ?>
    </label>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<div><button class="btn pri" type="submit">Save settings</button></div>
</form>
<?php
page_end();
