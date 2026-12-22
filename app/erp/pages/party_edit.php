<?php
$id = get_int('id');
$r = $id ? party($id) : null;
$v = $r ?: ['kind' => in_array($_GET['kind'] ?? '', ['client', 'vendor'], true) ? $_GET['kind'] : 'client', 'name' => '', 'gstin' => '', 'pan' => '', 'address' => '', 'city' => '', 'state_code' => '', 'email' => '', 'phone' => ''];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['kind' => in_array($_POST['kind'] ?? '', ['client', 'vendor', 'both'], true) ? $_POST['kind'] : 'client',
          'name' => post('name', 200), 'gstin' => strtoupper(str_replace(' ', '', post('gstin', 20))), 'pan' => strtoupper(str_replace(' ', '', post('pan', 12))),
          'address' => post('address', 1000), 'city' => post('city', 80), 'state_code' => post('state_code', 2), 'email' => post('email', 190), 'phone' => post('phone', 40)];
    if ($v['gstin'] !== '' && gstin_valid($v['gstin'])) {
        if ($v['state_code'] === '') $v['state_code'] = substr($v['gstin'], 0, 2);
        if ($v['pan'] === '') $v['pan'] = substr($v['gstin'], 2, 10);
    }
    if ($v['name'] === '') $err = 'Add the name.';
    elseif ($v['gstin'] !== '' && !gstin_valid($v['gstin'])) $err = 'That GSTIN doesn’t look right: it should be 15 characters, like 27AAAAA0000A1Z5.';
    elseif ($v['gstin'] !== '' && substr($v['gstin'], 0, 2) !== $v['state_code']) $err = 'The GSTIN starts with ' . substr($v['gstin'], 0, 2) . ' (' . state_name(substr($v['gstin'], 0, 2)) . ') but the state chosen is different.';
    elseif ($v['pan'] !== '' && !pan_valid($v['pan'])) $err = 'That PAN doesn’t look right: it should be like AAAAA0000A.';
    elseif (!isset(GST_STATES[$v['state_code']])) $err = 'Choose the state.';
    elseif ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err = 'That email doesn’t look right.';
    else {
        $args = [$v['kind'], $v['name'], $v['gstin'], $v['pan'], $v['address'], $v['city'], $v['state_code'], $v['email'], $v['phone']];
        if ($r) q('UPDATE erp_parties SET kind = ?, name = ?, gstin = ?, pan = ?, address = ?, city = ?, state_code = ?, email = ?, phone = ? WHERE id = ?', array_merge($args, [$id]));
        else q('INSERT INTO erp_parties (kind, name, gstin, pan, address, city, state_code, email, phone, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())', $args);
        flash('Saved ' . $v['name'] . '.');
        redirect('parties');
    }
}
page_start($r ? 'Edit' : 'New', 'parties');
echo head_row('CLIENTS & VENDORS', $r ? $r['name'] : ($v['kind'] === 'vendor' ? 'New vendor' : 'New client'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="card fields narrow-form">
  <?= csrf_field() ?>
  <label>Type<select name="kind"><?php foreach (['client' => 'Client (you invoice them)', 'vendor' => 'Vendor (you pay them)', 'both' => 'Both'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $v['kind'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
  <label>Name (as printed on the invoice)<input name="name" value="<?= h($v['name']) ?>" required maxlength="200"></label>
  <label>GSTIN<input name="gstin" value="<?= h($v['gstin']) ?>" maxlength="15" class="mono up" placeholder="Leave empty if not registered" data-gstin></label>
  <label>PAN<input name="pan" value="<?= h($v['pan']) ?>" maxlength="10" class="mono up" placeholder="Filled from the GSTIN if empty"></label>
  <label class="span2">Address (each line as it should print)<textarea name="address" rows="3"><?= h($v['address']) ?></textarea></label>
  <label>City<input name="city" value="<?= h($v['city']) ?>" maxlength="80"></label>
  <label>State<select name="state_code" required data-state><option value="">Choose…</option><?= state_options((string)$v['state_code']) ?></select></label>
  <label>Email<input type="email" name="email" value="<?= h($v['email']) ?>" maxlength="190"></label>
  <label>Phone<input name="phone" value="<?= h($v['phone']) ?>" maxlength="40"></label>
  <div class="span2 actions"><button class="btn pri" type="submit">Save</button><a class="btn" href="<?= h(url('parties')) ?>">Cancel</a></div>
</form>
<?php
page_end();
