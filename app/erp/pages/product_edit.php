<?php
$id = get_int('id');
$r = $id ? q('SELECT * FROM erp_products WHERE id = ?', [$id])->fetch() : null;
$v = $r ?: ['name' => '', 'category' => 'Stand-up comedian', 'city' => '', 'sac' => setting('default_sac', '999629'), 'gst_rate' => '18', 'client_fee' => null, 'artist_fee' => null];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['name' => post('name', 160), 'category' => post('category', 80), 'city' => post('city', 80),
          'sac' => preg_replace('/\D/', '', post('sac', 10)), 'gst_rate' => in_array($_POST['gst_rate'] ?? '', ['0', '5', '12', '18', '28'], true) ? $_POST['gst_rate'] : '18'];
    foreach (['client_fee', 'artist_fee'] as $k) $v[$k] = ($x = round(to_num($_POST[$k] ?? 0), 2)) > 0 ? $x : null;
    $dupe = q('SELECT id FROM erp_products WHERE name = ? AND id <> ?', [$v['name'], $id])->fetch();
    if ($v['name'] === '') $err = 'Add a name.';
    elseif ($dupe) $err = 'There is already a product with that name.';
    else {
        if ($r) q('UPDATE erp_products SET name = ?, category = ?, city = ?, sac = ?, gst_rate = ?, client_fee = ?, artist_fee = ? WHERE id = ?', [$v['name'], $v['category'], $v['city'], $v['sac'], $v['gst_rate'], $v['client_fee'], $v['artist_fee'], $id]);
        else q("INSERT INTO erp_products (code, name, category, city, sac, gst_rate, client_fee, artist_fee, active, source, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'manual', NOW())",
               [next_product_code(), $v['name'], $v['category'], $v['city'], $v['sac'], $v['gst_rate'], $v['client_fee'], $v['artist_fee']]);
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
  <label>Usual client fee, before GST (₹)<input name="client_fee" value="<?= (float)$v['client_fee'] > 0 ? h(plain_num($v['client_fee'])) : '' ?>" inputmode="decimal" placeholder="Leave empty if it varies"></label>
  <label>Usual artist fee, before GST (₹)<input name="artist_fee" value="<?= (float)$v['artist_fee'] > 0 ? h(plain_num($v['artist_fee'])) : '' ?>" inputmode="decimal" placeholder="Leave empty if it varies"></label>
  <p class="hint span2">Both are optional. They fill in on new deals, quotes, invoices and bills, and you can type a different fee on any of them.</p>
  <div class="span2 actions"><button class="btn pri" type="submit">Save</button><a class="btn" href="<?= h(url('products')) ?>">Cancel</a></div>
</form>
<?php
page_end();
