<?php
// One brand: its name, categories and note, and everyone saved there. Owner only.
$id = get_int('id');
$b = $id ? q('SELECT * FROM outreach_brands WHERE id = ?', [$id])->fetch() : ['id' => 0, 'name' => '', 'category' => '', 'also' => '', 'note' => '']; // 0: a new brand
if (!$b) { flash('That brand isn’t in the list.', 'warn'); redirect('outreach_brands'); }
$back = array_filter(['s' => clean_text($_GET['s'] ?? '', 80), 'c' => clean_text($_GET['c'] ?? '', 60), 'w' => clean_text($_GET['w'] ?? '', 10)], 'strlen'); // the list they came from
$have = [];
foreach (q('SELECT * FROM outreach_people WHERE brand_id = ? ORDER BY is_main DESC, id', [$id])->fetchAll() as $p) $have[(int)$p['id']] = $p;
$all = or_all_cats();
$f = ['name' => $b['name'], 'category' => $b['category'], 'category_new' => '', 'also' => or_brands($b['also']), 'also_new' => '', 'note' => $b['note'], 'people' => $have, 'main' => (string)(array_key_first($have) ?? 'n0')];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'delete' && $id) {
        or_bin('or_brand', $b);
        flash($b['name'] . ' is in the Bin for 30 days, with its contacts.');
        redirect('outreach_brands', $back);
    }
    if (post('act') === 'person_off') {
        $p = $have[(int)post('id')] ?? null;
        if ($p) {
            q('DELETE FROM outreach_people WHERE id = ?', [$p['id']]);
            or_log('Contact removed', null, $b['name'] . ': ' . ($p['email'] ?: $p['name'] . ' ' . $p['phone']));
            flash(($p['email'] ?: ($p['name'] ?: $p['phone'])) . ' is removed.');
        } else flash('That contact isn’t here any more.', 'warn');
        redirect('outreach_brand', ['id' => $id] + $back);
    }
    if (post('act') === 'collab_add' && $id) {
        $x = []; foreach (['artist' => 120, 'artist_cat' => 60, 'worked_on' => 10, 'platform' => 40, 'campaign' => 200, 'link' => 500] as $k => $n) $x[$k] = post($k, $n);
        if ($x['artist'] === '') flash('Type the artist’s name.', 'warn');
        elseif ($x['link'] !== '' && !or_url($x['link'])) flash('The link needs to start with https://', 'warn');
        elseif (or_collab_add($id, $x)) { or_log('Collaboration added', null, $b['name'] . ': ' . $x['artist']); flash($x['artist'] . ' is added.'); }
        else flash($x['artist'] . ' is already there for that date.', 'warn');
        redirect('outreach_brand', ['id' => $id] + $back);
    }
    if (post('act') === 'collab_off' && $id) {
        $x = q('SELECT * FROM outreach_collabs WHERE id = ? AND brand_id = ?', [(int)post('id'), $id])->fetch();
        if ($x) { q('DELETE FROM outreach_collabs WHERE id = ?', [$x['id']]); or_log('Collaboration removed', null, $b['name'] . ': ' . $x['artist']); flash($x['artist'] . ' is removed from ' . $b['name'] . '.'); }
        else flash('That entry isn’t here any more.', 'warn');
        redirect('outreach_brand', ['id' => $id] + $back);
    }
    $f = ['name' => trim(preg_replace('/\s+/u', ' ', str_replace(',', ' ', post('brand_name', 120)))), 'category' => post('category', 60), 'category_new' => post('category_new', 60),
        'also' => array_map(function ($c) { return clean_text($c, 60); }, array_values(is_array($_POST['also'] ?? null) ? $_POST['also'] : [])), 'also_new' => post('also_new', 60), 'note' => post('note', 500), 'people' => [], 'main' => post('main', 20)];
    foreach (array_slice(is_array($_POST['p'] ?? null) ? $_POST['p'] : [], 0, 100, true) as $k => $x) {
        if (!is_array($x)) continue;
        $x = ['name' => clean_text($x['name'] ?? '', 120), 'title' => clean_text($x['title'] ?? '', 120), 'email' => clean_text($x['email'] ?? '', 190), 'phone' => preg_replace('/\s+/u', ' ', clean_text($x['phone'] ?? '', 200))];
        if (isset($have[$k]) || implode('', $x) !== '') $f['people'][$k] = $x; // an empty new row is left out
    }
    $r = or_brand_save($b, $have, $f);
    if (isset($r['error'])) $err = $r['error'];
    else { flash($r['say'], $r['warn'] ? 'warn' : 'ok'); redirect('outreach_brands', $back); }
}
$row = function (string $k, array $p) use ($b, $f): string {
    $in = function (string $n, string $label, int $max, string $more = '') use ($k, $p): string {
        return '<label>' . $label . '<input name="p[' . h($k) . '][' . $n . ']" value="' . h((string)($p[$n] ?? '')) . '" maxlength="' . $max . '"' . $more . '></label>';
    };
    return '<fieldset class="or-person"><legend>' . h($k[0] === 'n' ? 'New contact' : (($p['name'] ?? '') ?: (($p['email'] ?? '') ?: 'Contact'))) . '</legend><div class="fields">' . $in('name', 'Contact person', 120) . $in('title', 'Job title', 120)
        . $in('email', 'Email', 190, ' type="email"') . $in('phone', 'Phone numbers (use a comma between two)', 200, ' inputmode="tel" placeholder="+91 98765 43210"') . '</div><label class="inline or-main"><input type="radio" name="main" value="' . h($k) . '"' . ((string)$k === (string)$f['main'] ? ' checked' : '') . '> Main person: gets the email in To. Everyone else is in CC</label>'
        . ($k[0] === 'n' ? '' : '<div><button class="btn sm danger" type="submit" form="off' . h($k) . '" data-confirm="' . h('Remove ' . (($p['name'] ?? '') ?: (($p['email'] ?? '') ?: 'this contact')) . ' from ' . $b['name'] . '? This can’t be undone, and anything you’ve typed on this page and not saved is lost.') . '">Remove this contact</button></div>') . '</fieldset>';
};
page_start($id ? $b['name'] : 'Add a brand', 'outreach');
echo head_row('OUTREACH · BRAND', $id ? $b['name'] : 'Add a brand', btn(url('outreach_brands', $back), 'Back to brands'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="stack" id="orbrand" data-orpick data-chips><?= csrf_field() ?><input type="hidden" name="act" value="save">
<section class="card stack"><h2>Brand</h2><div class="fields">
<label class="span2">Brand name<input name="brand_name" value="<?= h($f['name']) ?>" maxlength="120" required></label>
<label>Main category<select name="category"><option value="">No category</option><option value="+"<?= $f['category'] === '+' ? ' selected' : '' ?>>+ New category</option><?php foreach ($all as $c) if ($c !== '') echo '<option value="' . h($c) . '"' . ($f['category'] === $c ? ' selected' : '') . '>' . h($c) . '</option>'; ?></select></label>
<label<?= $f['category'] === '+' ? '' : ' hidden' ?> data-new="category">New category’s name<input name="category_new" value="<?= h($f['category_new']) ?>" maxlength="60"></label></div>
<div><b id="alsoh">Other categories</b><p class="hint">Tick any others this brand belongs in, up to 7.</p></div>
<div class="or-row"><input type="search" data-chipfind placeholder="Search categories" aria-label="Search categories"><span class="hint" data-chipn></span></div>
<div class="or-chips" role="group" aria-labelledby="alsoh"><?php foreach (array_merge(array_values(array_intersect($all, $f['also'])), array_diff($all, $f['also'])) as $c) if ($c !== '') echo '<label class="or-chip"><input type="checkbox" name="also[]" value="' . h($c) . '"' . (in_array($c, $f['also'], true) ? ' checked' : '') . '><span>' . h($c) . '</span></label>'; ?></div>
<div class="fields"><label>Another one that isn’t above<input name="also_new" value="<?= h($f['also_new']) ?>" maxlength="60"></label>
<label class="span2">Your note<textarea name="note" rows="3" maxlength="500"><?= h($f['note']) ?></textarea></label></div></section>
<section class="card stack" id="contacts" data-orpeople><h2>Contacts</h2><p class="hint">Each contact needs an email or a phone number. Nothing is sent when you save.</p>
<?php foreach ($f['people'] ?: ['n0' => []] as $k => $p) echo $row((string)$k, $p); ?>
<template><?= $row('nX', []) ?></template><div><button class="btn sm" type="button" data-more hidden>+ Add another contact</button></div>
<noscript><?= $f['people'] ? $row('n1', []) : '' ?></noscript></section>
<div class="row-actions"><button class="btn pri" type="submit"><?= $id ? "Save changes" : "Add this brand" ?></button><?= btn(url('outreach_brands', $back), 'Cancel') ?></div></form>
<?php foreach ($have as $k => $p) echo '<form method="post" id="off' . $k . '">' . csrf_field() . '<input type="hidden" name="act" value="person_off"><input type="hidden" name="id" value="' . $k . '"></form>'; ?>
<?php if ($id): $past = or_collabs([$b])[$id] ?? []; ?>
<section class="card stack" id="worked"><h2>Artists who have worked with <?= h($b['name']) ?></h2><?php if (!$past): ?><p class="hint">Nobody recorded yet.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col">Category</th><th scope="col">When</th><th scope="col">Campaign</th><th scope="col"><span class="sr">Remove</span></th></tr></thead><tbody>
<?php foreach ($past as $c): ?><tr><th scope="row"><?= h($c['artist']) ?></th><td><?= h($c['artist_cat']) ?: '—' ?></td><td class="nowrap"><?= h(or_when_text($c['worked_on'])) ?></td><td class="small"><?= or_collab_what($c) ?></td><td><?php if ((int)$c['id']): ?><form method="post" data-confirm="<?= h('Remove ' . $c['artist'] . ' from ' . $b['name'] . '? This can’t be undone.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="collab_off"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn sm danger" type="submit" aria-label="<?= h('Remove ' . $c['artist']) ?>">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<details><summary>+ Add an artist</summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="collab_add"><div class="fields">
<label>Artist<input name="artist" maxlength="120" required></label><label>Category<input name="artist_cat" maxlength="60" list="orkinds" placeholder="Stand-up comedy"></label>
<label>When (month)<input name="worked_on" type="month" placeholder="2026-10" pattern="(19|20)[0-9]{2}(-[0-9]{2})?"></label><label>Platform<input name="platform" maxlength="40" placeholder="Instagram"></label>
<label>Campaign<input name="campaign" maxlength="200"></label><label>Link<input name="link" type="url" maxlength="500" placeholder="https://"></label></div>
<datalist id="orkinds"><?php foreach (q("SELECT DISTINCT artist_cat FROM outreach_collabs WHERE artist_cat <> '' ORDER BY artist_cat")->fetchAll(PDO::FETCH_COLUMN) as $k) echo '<option value="' . h($k) . '">'; ?></datalist>
<div><button class="btn sm pri" type="submit">Add</button></div></form></details></section>
<form method="post" data-confirm="<?= h('Move ' . $b['name'] . ' and its contacts to the Bin? You can restore them for 30 days.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn sm danger" type="submit">Delete this brand</button></form><?php endif; ?>
<?php
page_end(['brandlist.js', 'outreach.js']);
