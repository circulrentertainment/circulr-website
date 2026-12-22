<?php
$id = get_int('id');
$r = $id ? q('SELECT * FROM erp_products WHERE id = ?', [$id])->fetch() : null;
$v = $r ?: ['name' => '', 'category' => 'Stand-up comedian', 'city' => '', 'sac' => setting('default_sac', '999629'), 'gst_rate' => '18'];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['name' => post('name', 160), 'category' => post('category', 80), 'city' => post('city', 80),
          'sac' => preg_replace('/\D/', '', post('sac', 10)), 'gst_rate' => in_array($_POST['gst_rate'] ?? '', ['0', '5', '12', '18', '28'], true) ? $_POST['gst_rate'] : '18'];
    $dupe = q('SELECT id FROM erp_products WHERE name = ? AND id <> ?', [$v['name'], $id])->fetch();
    if ($v['name'] === '') $err = 'Add a name.';
    elseif ($dupe) $err = 'There is already a product with that name.';
    else {
        if ($r) q('UPDATE erp_products SET name = ?, category = ?, city = ?, sac = ?, gst_rate = ? WHERE id = ?', [$v['name'], $v['category'], $v['city'], $v['sac'], $v['gst_rate'], $id]);
        else q("INSERT INTO erp_products (code, name, category, city, sac, gst_rate, active, source, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, 'manual', NOW())",
               [next_product_code(), $v['name'], $v['category'], $v['city'], $v['sac'], $v['gst_rate']]);
        flash('Saved ' . $v['name'] . '.');
        redirect('products');
    }
}
page_start($r ? 'Edit product' : 'New product', 'products');
echo head_row('CATALOGUE', $r ? 'Edit ' . $r['name'] : 'New product');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="card fields narrow-form">
  <?= csrf_field() ?>
  <label class="span2">Name<input name="name" value="<?= h($v['name']) ?>" required maxlength="160"></label>
  <label>Category<input name="category" value="<?= h($v['category']) ?>" list="cats" maxlength="80"></label>
  <datalist id="cats"><option>Stand-up comedian</option><option>Singer</option><option>Musician</option><option>Content creator</option><option>Act</option><option>Service</option></datalist>
  <label>City<input name="city" value="<?= h($v['city']) ?>" maxlength="80"></label>
  <label>HSN/SAC code<input name="sac" value="<?= h($v['sac']) ?>" inputmode="numeric" maxlength="10"></label>
  <label>GST rate<select name="gst_rate"><?php foreach (['0', '5', '12', '18', '28'] as $g) echo '<option value="' . $g . '"' . ((float)$g === (float)$v['gst_rate'] ? ' selected' : '') . '>' . $g . '%</option>'; ?></select></label>
  <p class="hint span2">No price here: you type the fee on each invoice or bill.</p>
  <div class="span2 actions"><button class="btn pri" type="submit">Save</button><a class="btn" href="<?= h(url('products')) ?>">Cancel</a></div>
</form>
<?php
page_end();
