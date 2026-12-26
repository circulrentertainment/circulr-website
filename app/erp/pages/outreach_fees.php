<?php
// Usual fees from a quote sheet. Owner only, like the sheets. The prices stay in the database.
const FEE_TO = ['client_fee' => ['What clients pay you', 'Fills in on quotes, sales invoices and the client side of deals.'],
                'artist_fee' => ['What you pay the artist', 'Fills in on purchase bills and the artist side of deals.']];
$sheets = [];
foreach (sheet_rows_all() as $s) if (!$s['parent'] && $s['data']['rows'] && in_array('money', array_column($s['data']['cols'], 0), true)) $sheets[(int)$s['id']] = $s;
$in = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$pick = function (string $k) use ($in): string { return is_scalar($in[$k] ?? '') ? (string)($in[$k] ?? '') : ''; };
$sid = (int)$pick('sheet');
if (!isset($sheets[$sid])) { $sid = (int)key($sheets); foreach ($sheets as $i => $s) if (stripos($s['title'], 'corporate') !== false) { $sid = $i; break; } }
$to = isset(FEE_TO[$pick('to')]) ? $pick('to') : '';
$cols = $sid ? array_filter($sheets[$sid]['data']['cols'], function ($c) { return $c[0] === 'money'; }) : [];
$col = isset($cols[(int)$pick('col')]) && $pick('col') !== '' ? (int)$pick('col') : (int)key($cols);

$rows = []; $none = []; $odd = []; $same = 0;
if ($sid && $to !== '') {
    $d = $sheets[$sid]['data']; $nc = sheet_name_col($d); $price = [];
    foreach ($d['rows'] as $r) if (!isset($price[$k = name_key($r['c'][$nc])])) $price[$k] = $r['c'][$col];
    foreach (products() as $p) {
        if (stripos($p['category'], 'comedian') === false) continue;
        $k = name_key($p['name']);
        if (!isset($price[$k]) || $price[$k] === '') { $none[] = $p['name']; continue; }
        $fee = fee_num($price[$k]);
        if ($fee <= 0) { $odd[] = $p['name'] . ' (' . $price[$k] . ')'; continue; }
        if (abs((float)$p[$to] - $fee) < 0.005) { $same++; continue; }
        $rows[(int)$p['id']] = ['name' => $p['name'], 'now' => (float)$p[$to], 'new' => $fee];
    }
    uasort($rows, function ($a, $b) { return [$a['now'] > 0 ? 0 : 1, mb_strtolower($a['name'])] <=> [$b['now'] > 0 ? 0 : 1, mb_strtolower($b['name'])]; }); // the ones that replace a fee come first
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = 0;
    foreach (array_unique(array_map('intval', array_filter(is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [], 'is_scalar'))) as $id) {
        if (!isset($rows[$id])) continue;
        q("UPDATE erp_products SET $to = ? WHERE id = ?", [$rows[$id]['new'], $id]); // $to is one of the two names above
        $n++;
    }
    if ($n) erp_log('fees_imported', $n . ' ' . $to);
    flash($n ? 'Saved the usual fee for ' . $n . ' comedian' . ($n === 1 ? '' : 's') . '. It fills in from now on, and you can type over it anywhere.' : 'Nothing was ticked, so nothing changed.', $n ? 'ok' : 'warn');
    redirect($n ? 'products' : 'outreach_fees', $n ? [] : ['sheet' => $sid, 'col' => $col, 'to' => $to]);
}
$repl = count(array_filter($rows, function ($r) { return $r['now'] > 0; }));
page_start('Usual fees from a quote sheet', 'products');
echo head_row('ARTISTS & SERVICES', 'Usual fees from a quote sheet', btn(url('products'), 'Back'));
if (!$sheets): ?>
<section class="card"><p>There is no quote sheet with prices in the ERP yet. Upload your Corporate Show Quote Sheet first, then come back here.</p><p><?= btn(url('outreach_sheet', ['new' => 'file']), 'Upload a quote sheet', true) ?></p></section>
<?php page_end(); return; endif; ?>
<form method="get" class="card fields narrow-form"><input type="hidden" name="p" value="outreach_fees">
  <label>Quote sheet<select name="sheet"><?php foreach ($sheets as $i => $s) echo '<option value="' . $i . '"' . ($i === $sid ? ' selected' : '') . '>' . h($s['title']) . '</option>'; ?></select></label>
  <?php if (count($cols) > 1): ?><label>Price column<select name="col"><?php foreach ($cols as $i => $c) echo '<option value="' . $i . '"' . ($i === $col ? ' selected' : '') . '>' . h($c[1] !== '' ? $c[1] : 'Price') . '</option>'; ?></select></label><?php endif; ?>
  <fieldset class="span2 fee-to"><legend>The prices in this sheet are</legend>
  <?php foreach (FEE_TO as $k => [$name, $why]): ?><label class="check"><input type="radio" name="to" value="<?= $k ?>" required<?= $k === $to ? ' checked' : '' ?>> <span><b><?= h($name) ?></b><br><span class="small muted"><?= h($why) ?></span></span></label><?php endforeach; ?></fieldset>
  <div class="span2 actions"><button class="btn<?= $to === '' ? ' pri' : '' ?>" type="submit">Show the fees</button></div>
</form>
<?php if ($to !== ''): ?>
<?php if ($rows): ?>
<form method="post" class="card flush fees"><?= csrf_field() ?><input type="hidden" name="sheet" value="<?= $sid ?>"><input type="hidden" name="col" value="<?= $col ?>"><input type="hidden" name="to" value="<?= $to ?>">
  <div class="card-h"><h2><?= count($rows) ?> comedian<?= count($rows) === 1 ? '' : 's' ?></h2><span class="muted small"><?= h(FEE_TO[$to][0]) ?>, before GST</span></div>
  <?php if ($repl): ?><p class="flash warn fee-note"><?= $repl === 1 ? '1 comedian already has a different fee. It is at the top.' : $repl . ' comedians already have a different fee. They are at the top.' ?> Untick anyone whose fee should stay.</p><?php endif; ?>
  <div class="tw"><table class="t"><thead><tr><th scope="col"><input type="checkbox" data-checkall checked aria-label="Select all"></th><th scope="col">Comedian</th><th scope="col" class="r">Now</th><th scope="col" class="r">New usual fee</th></tr></thead><tbody>
  <?php foreach ($rows as $id => $r): ?><tr><td><input type="checkbox" name="ids[]" value="<?= $id ?>" checked aria-label="<?= h($r['name']) ?>"></td><th scope="row"><?= h($r['name']) ?></th><td class="r"><?= $r['now'] > 0 ? money($r['now']) : '—' ?></td><td class="r"><b><?= money($r['new']) ?></b></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="card-f"><button class="btn pri" type="submit">Save these usual fees</button></div>
</form>
<?php else: ?><section class="card"><p><?= $same ? 'All done. Every comedian with a price in this sheet already has that usual fee.' : 'No comedian in Artists &amp; services matches a priced name in this sheet.' ?></p></section><?php endif; ?>
<?php if ($none || $odd): ?><section class="card stack"><h2>Left as they are</h2>
<?php if ($none): ?><p><b>No price in this sheet (<?= count($none) ?>):</b> <?= h(implode(', ', $none)) ?></p><?php endif; ?>
<?php if ($odd): ?><p><b>Price isn’t a single number (<?= count($odd) ?>):</b> <?= h(implode(', ', $odd)) ?></p><?php endif; ?>
<p class="hint">You can add their usual fee with Edit in Artists &amp; services.</p></section><?php endif; ?>
<?php endif; ?>
<?php
page_end();
