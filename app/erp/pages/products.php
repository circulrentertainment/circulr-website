<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['act'] ?? '') === 'import') {
        $n = import_roster();
        erp_log('roster_imported', (string)$n);
        flash($n ? "Added $n artist" . ($n === 1 ? '' : 's') . ' from the website roster.' : 'Everyone on the website roster is already here.');
    } elseif (($_POST['act'] ?? '') === 'toggle') {
        q('UPDATE erp_products SET active = 1 - active WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
    } elseif (($_POST['act'] ?? '') === 'fill_sac') {
        $sac = preg_replace('/\D/', '', post('sac', 10));
        if ($sac !== '') {
            $n = q("UPDATE erp_products SET sac = ? WHERE sac = ''", [$sac])->rowCount();
            flash("HSN/SAC $sac added to $n product" . ($n === 1 ? '' : 's') . '.');
        }
    }
    redirect('products', ['s' => $_GET['s'] ?? '', 'c' => $_GET['c'] ?? '']);
}
$s = clean_text($_GET['s'] ?? '', 80);
$c = clean_text($_GET['c'] ?? '', 80);
$where = []; $args = [];
if ($s !== '') { $where[] = 'name LIKE ?'; $args[] = '%' . $s . '%'; }
if ($c !== '') { $where[] = 'category = ?'; $args[] = $c; }
$rows = q('SELECT * FROM erp_products' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY active DESC, name', $args)->fetchAll();
$cats = q("SELECT category, COUNT(*) n FROM erp_products GROUP BY category ORDER BY n DESC")->fetchAll();
$noSac = (int)q("SELECT COUNT(*) FROM erp_products WHERE sac = ''")->fetchColumn();
$total = (int)q('SELECT COUNT(*) FROM erp_products')->fetchColumn();

$pf = can('outreach') ? q('SELECT name, id FROM outreach_artists')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
$pf = array_combine(array_map('name_key', array_keys($pf)), $pf);
page_start('Artists & services', 'products');
echo head_row('CATALOGUE · ' . $total . ' PRODUCTS', 'Artists & services',
    (can('outreach') ? btn(url('outreach_fees'), 'Fees from a quote sheet') . btn(url('outreach_sheets'), 'Quote Sheets') : '') . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="import"><button class="btn" type="submit">Import from website roster</button></form>'
    . btn(url('product_edit'), '+ Add artist or service', true));
?>
<p class="lead">Every artist and service (sponsorship, event planning, consulting, brand activations and more) can go on an invoice. Add usual fees with Edit and they fill in for you. You can always type a different fee. Check each service’s HSN/SAC code with your CA and change it here if needed.</p>
<?php if ($noSac && $total): ?>
<form method="post" class="flash warn inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="fill_sac">
  <span><?= $noSac ?> product<?= $noSac === 1 ? ' has' : 's have' ?> no HSN/SAC code.</span>
  <label class="inline">Give them<input name="sac" value="<?= h(setting('default_sac', '999629')) ?>" size="8" inputmode="numeric"></label>
  <button class="btn sm" type="submit">Apply</button></form>
<?php endif; ?>
<form class="filters" method="get"><input type="hidden" name="p" value="products">
  <label class="inline"><span class="sr">Search</span><input name="s" value="<?= h($s) ?>" placeholder="Search artists or services"></label>
  <a class="pill<?= $c === '' ? ' on' : '' ?>" href="<?= h(url('products', ['s' => $s])) ?>">All</a>
  <?php foreach ($cats as $k) echo '<a class="pill' . ($c === $k['category'] ? ' on' : '') . '" href="' . h(url('products', ['s' => $s, 'c' => $k['category']])) . '">' . h($k['category']) . ' (' . (int)$k['n'] . ')</a>'; ?>
  <button class="btn sm" type="submit">Search</button>
</form>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $total ? 'No matches.' : 'No products yet. Click “Import from website roster” to add all your artists at once.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Code</th><th scope="col">Name</th><th scope="col">Category</th><th scope="col">City</th><th scope="col">HSN/SAC</th><th scope="col">GST</th><th scope="col" class="r">Usual client fee</th><th scope="col" class="r">Usual artist fee</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr class="<?= $r['active'] ? '' : 'off' ?>"><td class="mono"><?= h($r['code']) ?></td><th scope="row"><a href="<?= h(url('artist', ['id' => $r['id']])) ?>"><?= h($r['name']) ?></a></th><td><?= h($r['category']) ?></td><td><?= h($r['city']) ?></td>
<td class="mono"><?= h($r['sac'] ?: '—') ?></td><td><?= h(rtrim(rtrim((string)$r['gst_rate'], '0'), '.')) ?>%</td><td class="r"><?= (float)$r['client_fee'] > 0 ? money((float)$r['client_fee']) : '—' ?></td><td class="r"><?= (float)$r['artist_fee'] > 0 ? money((float)$r['artist_fee']) : '—' ?></td>
<td class="nowrap"><a class="small" href="<?= h(url('product_edit', ['id' => $r['id']])) ?>">Edit</a> <?php if (isset($pf[name_key($r['name'])])): ?><a class="small" href="<?= h(url('outreach_profile', ['id' => $pf[name_key($r['name'])]])) ?>">Profile</a> <?php endif; ?><form method="post" class="inline-form ib"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="linkbtn small" type="submit"><?= $r['active'] ? 'Hide' : 'Show' ?></button></form></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
