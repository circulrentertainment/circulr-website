<?php
// One brand: its name, categories and note, and everyone saved there. Owner only.
$id = get_int('id');
$b = q('SELECT * FROM outreach_brands WHERE id = ?', [$id])->fetch();
if (!$b) { flash('That brand isn’t in the list.', 'warn'); redirect('outreach_brands'); }
$back = array_filter(['s' => clean_text($_GET['s'] ?? '', 80), 'c' => clean_text($_GET['c'] ?? '', 60), 'w' => clean_text($_GET['w'] ?? '', 10)], 'strlen'); // the list they came from
$have = [];
foreach (q('SELECT * FROM outreach_people WHERE brand_id = ? ORDER BY id', [$id])->fetchAll() as $p) $have[(int)$p['id']] = $p;
$all = or_all_cats($b['category']);
$f = ['name' => $b['name'], 'category' => $b['category'], 'category_new' => '', 'also' => or_brands($b['also']), 'also_new' => '', 'note' => $b['note'], 'people' => $have];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'person_off') {
        $p = $have[(int)post('id')] ?? null;
        if ($p) {
            q('DELETE FROM outreach_people WHERE id = ?', [$p['id']]);
            or_log('Contact removed', null, $b['name'] . ': ' . ($p['email'] ?: $p['name'] . ' ' . $p['phone']));
            flash(($p['email'] ?: ($p['name'] ?: $p['phone'])) . ' is removed. Emails already written to them are kept.');
        } else flash('That contact isn’t here any more.', 'warn');
        redirect('outreach_brand', ['id' => $id] + $back);
    }
    $f = ['name' => trim(preg_replace('/\s+/u', ' ', str_replace(',', ' ', post('brand_name', 120)))), 'category' => post('category', 60), 'category_new' => post('category_new', 60),
        'also' => array_map(function ($c) { return clean_text($c, 60); }, array_values(is_array($_POST['also'] ?? null) ? $_POST['also'] : [])), 'also_new' => post('also_new', 60), 'note' => post('note', 500), 'people' => []];
    foreach (array_slice(is_array($_POST['p'] ?? null) ? $_POST['p'] : [], 0, 100, true) as $k => $x) {
        if (!is_array($x)) continue;
        $x = ['name' => clean_text($x['name'] ?? '', 120), 'title' => clean_text($x['title'] ?? '', 120), 'email' => clean_text($x['email'] ?? '', 190), 'phone' => preg_replace('/\s+/u', ' ', clean_text($x['phone'] ?? '', 200))];
        if (isset($have[$k]) || implode('', $x) !== '') $f['people'][$k] = $x; // an empty new row is left out
    }
    $r = or_brand_save($b, $have, $f);
    if (isset($r['error'])) $err = $r['error'];
    else { flash($r['say'], $r['warn'] ? 'warn' : 'ok'); redirect('outreach_brands', $back); }
}
$mails = array_filter(q('SELECT * FROM outreach_contacts ORDER BY id')->fetchAll(), function ($c) use ($b) { return in_array(mb_strtolower($b['name']), array_map('mb_strtolower', or_brands($c['brands'])), true); });
$names = q('SELECT id, name FROM outreach_artists')->fetchAll(PDO::FETCH_KEY_PAIR);
$row = function (string $k, array $p) use ($b): string {
    $in = function (string $n, string $label, int $max, string $more = '') use ($k, $p): string {
        return '<label>' . $label . '<input name="p[' . h($k) . '][' . $n . ']" value="' . h((string)($p[$n] ?? '')) . '" maxlength="' . $max . '"' . $more . '></label>';
    };
    return '<fieldset class="or-person"><legend>' . h($k[0] === 'n' ? 'New contact' : (($p['name'] ?? '') ?: (($p['email'] ?? '') ?: 'Contact'))) . '</legend><div class="fields">' . $in('name', 'Contact person', 120) . $in('title', 'Job title', 120)
        . $in('email', 'Email', 190, ' type="email"') . $in('phone', 'Phone numbers (use a comma between two)', 200, ' inputmode="tel" placeholder="+91 98765 43210"') . '</div>'
        . ($k[0] === 'n' ? '' : '<div><button class="btn sm danger" type="submit" form="off' . h($k) . '" data-confirm="' . h('Remove ' . (($p['name'] ?? '') ?: (($p['email'] ?? '') ?: 'this contact')) . ' from ' . $b['name'] . '? Anything you’ve typed on this page and not saved is lost.') . '">Remove this contact</button></div>') . '</fieldset>';
};
page_start($b['name'], 'outreach');
echo head_row('OUTREACH · BRAND', $b['name'], btn(url('outreach_brands', $back), 'Back to brands'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="stack" id="orbrand" data-orpick><?= csrf_field() ?><input type="hidden" name="act" value="save">
<section class="card stack"><h2>Brand</h2><div class="fields">
<label class="span2">Brand name<input name="brand_name" value="<?= h($f['name']) ?>" maxlength="120" required></label>
<label>Main category<select name="category"><option value="">No category</option><option value="+"<?= $f['category'] === '+' ? ' selected' : '' ?>>+ New category</option><?php foreach ($all as $c) if ($c !== '') echo '<option value="' . h($c) . '"' . ($f['category'] === $c ? ' selected' : '') . '>' . h($c) . '</option>'; ?></select></label>
<label<?= $f['category'] === '+' ? '' : ' hidden' ?> data-new="category">New category’s name<input name="category_new" value="<?= h($f['category_new']) ?>" maxlength="60"></label></div>
<div><b id="alsoh">Other categories</b><p class="hint">Tick any others this brand belongs in, up to 7.</p></div>
<div class="or-chips" role="group" aria-labelledby="alsoh"><?php foreach (array_merge(array_values(array_intersect($all, $f['also'])), array_diff($all, $f['also'])) as $c) if ($c !== '') echo '<label class="or-chip"><input type="checkbox" name="also[]" value="' . h($c) . '"' . (in_array($c, $f['also'], true) ? ' checked' : '') . '><span>' . h($c) . '</span></label>'; ?></div>
<div class="fields"><label>Another one that isn’t above<input name="also_new" value="<?= h($f['also_new']) ?>" maxlength="60"></label>
<label class="span2">Your note<textarea name="note" rows="3" maxlength="500"><?= h($f['note']) ?></textarea></label></div></section>
<section class="card stack" data-orpeople><h2>Contacts</h2><p class="hint">Each contact needs an email or a phone number. Nothing is written or sent when you save.</p>
<?php foreach ($f['people'] ?: ['n0' => []] as $k => $p) echo $row((string)$k, $p); ?>
<template><?= $row('nX', []) ?></template><div><button class="btn sm" type="button" data-more hidden>+ Add another contact</button></div>
<noscript><?= $f['people'] ? $row('n1', []) : '' ?></noscript></section>
<div class="row-actions"><button class="btn pri" type="submit">Save changes</button><?= btn(url('outreach_brands', $back), 'Cancel') ?></div></form>
<?php foreach ($have as $k => $p) echo '<form method="post" id="off' . $k . '">' . csrf_field() . '<input type="hidden" name="act" value="person_off"><input type="hidden" name="id" value="' . $k . '"></form>'; ?>
<?php if ($mails): ?><section class="card stack"><h2>Emails written for this brand</h2><p class="hint">If you change a detail above, emails that haven’t been sent are updated to match and need your approval again. Open one to change its wording.</p><?php foreach ($mails as $c) echo '<div class="row-actions"><a href="' . h(url('outreach_contact', ['id' => $c['id']])) . '">' . h($c['email']) . '</a><span class="small">for ' . h($names[$c['artist_id']] ?? '') . '</span>' . or_chip($c) . '</div>'; ?></section><?php endif; ?>
<?php
page_end(['brandlist.js']);
