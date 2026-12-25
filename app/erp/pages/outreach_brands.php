<?php
// Brand & Category Manager: every brand, who we know there, and the categories. Owner only.
// Nothing about artists or outreach shows here: the two lists are independent.
$TABS = ['' => 'Brands', 'collabs' => 'Past collaborations', 'cats' => 'Categories', 'import' => 'Import from a file'];
$tab = isset($TABS[$_GET['t'] ?? '']) ? (string)($_GET['t'] ?? '') : '';
$s = clean_text($_GET['s'] ?? '', 80);
$cat = clean_text($_GET['c'] ?? '', 60);
$who = in_array($_GET['w'] ?? '', ['none', 'new', 'recent'], true) ? $_GET['w'] : '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    $clean = function (string $c): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', str_replace([',', '|'], ' ', $c))), 0, 60); };
    if ($act === 'cat_add') {
        $c = $clean(post('name', 60));
        $have = ''; foreach (or_all_cats() as $x) if (or_key($x) === or_key($c)) $have = $x;
        if ($c === '' || $c === '+') $err = 'Type the category’s name.';
        elseif ($have !== '') $err = $have . ' is already a category.';
        else { q('INSERT INTO outreach_cats (name) VALUES (?)', [$c]); or_log('Category added', null, $c); flash($c . ' is added.'); redirect('outreach_brands', ['t' => 'cats']); }
    } elseif ($act === 'cat_save' || $act === 'cat_del') {
        $old = post('old', 60); $c = $act === 'cat_del' ? '' : $clean(post('name', 60));
        if (!in_array($old, or_all_cats(), true)) { flash('That category isn’t here any more.', 'warn'); redirect('outreach_brands', ['t' => 'cats']); }
        foreach (or_all_cats() as $x) if ($c !== '' && $x !== $old && or_key($x) === or_key($c)) $c = $x; // joins the one that's there
        if ($act === 'cat_save' && $c === '') $err = 'Type the category’s name.';
        else {
            $n = $c === $old ? 0 : or_cat_change($old, $c);
            if ($act === 'cat_save') { $say = or_angles(); $say[$c] = post('angle', 300) ?: ($c === $old ? '' : ($say[$c] ?? '')); or_set('angles', json_encode(array_filter($say, 'strlen'), JSON_UNESCAPED_UNICODE)); }
            flash($act === 'cat_del' ? $old . ' is deleted. ' . $n . ($n === 1 ? ' brand was' : ' brands were') . ' under it and ' . ($n === 1 ? 'is' : 'are') . ' still in your list.' : $c . ' is saved.' . ($c !== $old ? ' ' . $n . ($n === 1 ? ' brand' : ' brands') . ' moved with it.' : ''));
            redirect('outreach_brands', ['t' => 'cats']);
        }
    }
    if ($act === 'sheet') {
        $n = or_brand_sheet(post('sheet', 2000000));
        if (!isset($n['error'])) {
            flash($n['added'] . ($n['added'] === 1 ? ' new brand' : ' new brands') . ' added.' . ($n['filled'] ? ' ' . $n['filled'] . ' you already had ' . ($n['filled'] === 1 ? 'is' : 'are') . ' now under more categories.' : '') . ($n['same'] ? ' ' . $n['same'] . ' already there.' : '')
                . ($n['people'] ? ' ' . $n['people'] . ($n['people'] === 1 ? ' contact' : ' contacts') . ' saved. Use Start Outreach to write to them.' : '') . ($n['known'] ? ' ' . $n['known'] . ($n['known'] === 1 ? ' contact' : ' contacts') . ' already saved.' : '')
                . ($n['collabs'] ? ' ' . $n['collabs'] . ' past ' . ($n['collabs'] === 1 ? 'collaboration' : 'collaborations') . ' added.' : '') . ($n['bad'] ? ' Not email addresses, so left out: ' . implode(', ', array_slice($n['bad'], 0, 10)) . (count($n['bad']) > 10 ? ' and ' . (count($n['bad']) - 10) . ' more' : '') . '.' : ''), $n['bad'] ? 'warn' : 'ok');
            redirect('outreach_brands', ['t' => 'import']);
        }
        else $err = $n['error'];
    }
    if ($err === '') redirect('outreach_brands');
}
$every = q('SELECT * FROM outreach_brands ORDER BY name')->fetchAll();
$saved = [];
foreach (q('SELECT * FROM outreach_people ORDER BY is_main DESC, id')->fetchAll() as $p) $saved[(int)$p['brand_id']][] = $p;
$cats = array_fill_keys(or_all_cats(), 0); // a brand counts in every category it's under
foreach ($every as $b) foreach (or_cats($b) as $c) $cats[$c]++;
$with = or_collabs($every);
page_start('Brand & Category Manager', 'outreach');
echo head_row('OUTREACH', 'Brand & Category Manager', btn(url('outreach'), 'Back to Outreach') . btn(url('outreach_brand', ['id' => 0]), '+ Add a brand', true));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<div class="filters or-tabs"><?php foreach ($TABS as $k => $l) echo '<a class="pill' . ($k === $tab ? ' on" aria-current="page' : '') . '" href="' . h(url('outreach_brands', array_filter(['t' => $k]))) . '">' . h($l . ($k === '' ? ' (' . count($every) . ')' : ($k === 'cats' ? ' (' . count($cats) . ')' : ($k === 'collabs' ? ' (' . array_sum(array_map('count', $with)) . ')' : '')))) . '</a>'; ?></div>
<?php if ($tab === 'cats'): $say = or_angles(); ?>
<section class="card"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="cat_add"><label class="inline">New category<input name="name" maxlength="60" required></label><button class="btn sm pri" type="submit">Add</button></form></section>
<section class="card flush"><div class="or-tools"><label class="inline"><span class="sr">Search categories</span><input type="search" data-rowfind="#orcats" placeholder="Search categories"></label></div><div class="tw"><table class="t" id="orcats"><thead><tr><th scope="col">Category</th><th scope="col">Brands</th><th scope="col">Suggested angle (only for you)</th><th scope="col"><span class="sr">Change</span></th></tr></thead><tbody>
<?php foreach ($cats as $c => $n): $c = (string)$c; ?><tr><th scope="row"><?= h($c) ?></th><td><a href="<?= h(url('outreach_brands', ['c' => $c])) ?>"><?= $n ?></a></td><td class="small"><?= h($say[$c] ?? '') ?: '—' ?></td><td><details class="or-edit-in"><summary class="btn sm">Edit</summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="cat_save"><input type="hidden" name="old" value="<?= h($c) ?>"><label>Name<input name="name" value="<?= h($c) ?>" maxlength="60" required></label><label>Suggested angle<textarea name="angle" rows="2" maxlength="300"><?= h($say[$c] ?? '') ?></textarea></label><p class="hint">Use the name of another category to join the two.</p><div class="or-row"><button class="btn sm pri" type="submit">Save</button><button class="btn sm danger" type="submit" name="act" value="cat_del" formnovalidate data-confirm="<?= h('Delete the category ' . $c . '? ' . ($n ? 'Its ' . $n . ($n === 1 ? ' brand stays' : ' brands stay') . ' in your list without it. ' : '') . 'This can’t be undone.') ?>">Delete</button></div></form></details></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php page_end(['outreach.js']); return; endif;
if ($tab === 'import'): ?>
<section class="card stack" data-orsheet><h2>Import brands and contacts</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="sheet">
<p class="hint">Excel or CSV works best. PDF, JPG and PNG also work. The list needs the headings Brand and Category. To add people too, include Contact person, Designation and Business email. To add artists who have worked with a brand, include Artist, Artist category, When, Platform, Campaign and Link. What you already have is kept.</p>
<label class="drop" data-drop><span class="btn pri">Choose the file</span><span>or drop it here</span>
<input type="file" class="sr" accept=".csv,.txt,.tsv,.xls,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-file></label>
<p class="hint" data-msg role="status"></p><div class="stack" data-preview hidden></div>
<details<?= $err !== '' && post('act') === 'sheet' ? ' open' : '' ?>><summary>Or paste it</summary><label>The whole tab, headings included<textarea name="sheet" rows="8"></textarea></label></details>
<div><button class="btn pri" type="submit">Add these</button></div></form></section>
<?php page_end(['import.js', 'orimport.js']); return; endif;
if ($tab === 'collabs'):
    $by = []; foreach ($every as $b) $by[(int)$b['id']] = $b;
    $kind = clean_text($_GET['k'] ?? '', 60); $all = []; $kinds = [];
    foreach ($with as $l) foreach ($l as $c) {
        $b = $by[(int)$c['brand_id']] ?? null;
        if (!$b || ($s !== '' && mb_stripos($b['name'] . ' ' . $c['artist'] . ' ' . $c['campaign'], $s) === false) || ($cat !== '' && !in_array($cat, or_cats($b), true))) continue;
        if ($c['artist_cat'] !== '') $kinds[$c['artist_cat']] = ($kinds[$c['artist_cat']] ?? 0) + 1;
        if ($kind === '' || $kind === $c['artist_cat']) $all[] = $c;
    }
    uksort($kinds, 'strcasecmp');
    if ($kind !== '') $kinds += [$kind => 0];
    $order = ['new' => 'Newest first', 'old' => 'Oldest first', 'brand' => 'Brand, A to Z', 'artist' => 'Artist, A to Z']; $by_ = isset($order[$_GET['o'] ?? '']) ? $_GET['o'] : 'new';
    usort($all, function ($a, $b) use ($by_, $by) {
        $n = strcasecmp($by[(int)$a['brand_id']]['name'], $by[(int)$b['brand_id']]['name']);
        if ($by_ === 'brand') return $n ?: strcmp($b['worked_on'], $a['worked_on']);
        if ($by_ === 'artist') return strcasecmp($a['artist'], $b['artist']) ?: strcmp($b['worked_on'], $a['worked_on']);
        return ($a['worked_on'] === '') <=> ($b['worked_on'] === '') ?: ($by_ === 'old' ? strcmp($a['worked_on'], $b['worked_on']) : strcmp($b['worked_on'], $a['worked_on'])) ?: $n; // no date goes last
    });
    $total = count($all); $some = $total > 200 && ($_GET['all'] ?? '') !== '1';
    $here = array_filter(['t' => 'collabs', 's' => $s, 'c' => $cat, 'k' => $kind, 'o' => $by_ === 'new' ? '' : $by_], 'strlen'); ?>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_brands"><input type="hidden" name="t" value="collabs">
<select name="k" aria-label="Artist category" data-autosubmit><option value="">All artist categories</option><?php foreach ($kinds as $k => $n) echo '<option value="' . h((string)$k) . '"' . ($kind === (string)$k ? ' selected' : '') . '>' . h($k . ' (' . $n . ')') . '</option>'; ?></select>
<select name="c" aria-label="Brand category" data-autosubmit><option value="">All brand categories</option><?php foreach ($cats as $k => $n) echo '<option value="' . h((string)$k) . '"' . ($cat === (string)$k ? ' selected' : '') . '>' . h((string)$k) . '</option>'; ?></select>
<select name="o" aria-label="Sort" data-autosubmit><?php foreach ($order as $k => $l) echo '<option value="' . $k . '"' . ($by_ === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select>
<label class="inline"><span class="sr">Search</span><input name="s" type="search" value="<?= h($s) ?>" placeholder="Brand, artist or campaign"></label><button class="btn sm" type="submit">Search</button><?php if (count($here) > 1) echo '<a class="small" href="' . h(url('outreach_brands', ['t' => 'collabs'])) . '">Clear</a>'; ?></form>
<section class="card flush"><?php if (!$all): ?><p class="empty">No past collaborations here.</p><?php else: ?><div class="card-h"><h2>Past collaborations</h2><span class="small muted"><?= ($some ? '200 of ' . $total : $total) . ($total === 1 ? ' entry' : ' entries') ?></span></div>
<div class="tw"><table class="t"><thead><tr><th scope="col">Brand</th><th scope="col">Artist</th><th scope="col">Artist category</th><th scope="col">When</th><th scope="col">Campaign</th></tr></thead><tbody>
<?php foreach ($some ? array_slice($all, 0, 200) : $all as $c): ?><tr><th scope="row"><a href="<?= h(url('outreach_brand', ['id' => (int)$c['brand_id']])) ?>"><?= h($by[(int)$c['brand_id']]['name']) ?></a></th><td><?= h($c['artist']) ?></td><td><?= h($c['artist_cat']) ?: '—' ?></td><td class="nowrap"><?= h(or_when_text($c['worked_on'])) ?></td><td class="small"><?= or_collab_what($c) ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($some) echo '<p class="card-f"><a class="btn sm" href="' . h(url('outreach_brands', $here + ['all' => 1])) . '">Show all ' . $total . '</a></p>'; endif; ?></section>
<p class="hint">When is the date the campaign came out or was reported.</p>
<?php page_end(); return; endif;
$fresh = function (array $b) use ($saved): bool { foreach ($saved[(int)$b['id']] ?? [] as $p) if (strtotime($p['created_at']) > time() - 7 * 86400) return true; return false; };
$empty = function (array $b) use ($saved): bool { return empty($saved[(int)$b['id']]); };
$rows = array_values(array_filter($every, function ($b) use ($s, $cat, $who, $fresh, $empty, $saved, $with) {
    $in = $b['name']; foreach ($saved[(int)$b['id']] ?? [] as $p) $in .= ' ' . $p['name'] . ' ' . $p['email'] . ' ' . $p['phone'];
    foreach ($with[(int)$b['id']] ?? [] as $c) $in .= ' ' . $c['artist'];
    return ($s === '' || mb_stripos($in, $s) !== false) && ($cat === '' || in_array($cat, or_cats($b), true)) && ($who === '' || ($who === 'new' ? $fresh($b) : $empty($b)));
}));
$q = array_filter(['s' => $s, 'c' => $cat, 'w' => $who], 'strlen');
$open = function (int $id) use ($q): string { return h(url('outreach_brand', ['id' => $id] + $q)); };
$pill = function (string $w, string $l, ?int $n = null) use ($who, $q): string { return '<a class="pill' . ($who === $w ? ' on' : '') . '" data-orreset href="' . h(url('outreach_brands', array_filter(['w' => $w] + $q, 'strlen'))) . '">' . $l . ($n === null ? '' : ' (' . $n . ')') . '</a>'; };
if (or_get('feed_last') !== '') echo '<p class="hint">Last automatic update, ' . h(date('j M, H:i', strtotime(or_get('feed_seen') ?: 'now'))) . ': ' . h(or_get('feed_last')) . '.</p>'; ?>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_brands"><input type="hidden" name="w" value="<?= h($who) ?>">
<?= $pill('', 'All', count($every)) . $pill('none', 'No contact yet', count(array_filter($every, $empty))) . $pill('new', 'New this week', count(array_filter($every, $fresh))) . $pill('recent', 'Recent additions') ?>
<select name="c" aria-label="Category" data-autosubmit><option value="">All categories</option><?php foreach ($cats as $k => $n) echo '<option value="' . h((string)$k) . '"' . ($cat === (string)$k ? ' selected' : '') . '>' . h($k . ' (' . $n . ')') . '</option>'; ?></select>
<label class="inline"><span class="sr">Search</span><input name="s" type="search" value="<?= h($s) ?>" placeholder="Brand, person, artist or phone"></label><button class="btn sm" type="submit">Search</button><?php if ($q) echo '<a class="small" data-orreset href="' . h(url('outreach_brands')) . '">Clear</a>'; ?></form>
<?php if ($who === 'recent'): // every contact as it came in, newest first
    $by = []; foreach ($every as $b) $by[(int)$b['id']] = $b;
    $adds = array_values(array_filter(q('SELECT * FROM outreach_people ORDER BY created_at DESC, id DESC')->fetchAll(), function ($p) use ($by, $s, $cat) {
        $b = $by[(int)$p['brand_id']] ?? null;
        return $b && ($s === '' || mb_stripos($b['name'] . ' ' . $p['name'] . ' ' . $p['email'] . ' ' . $p['phone'], $s) !== false) && ($cat === '' || in_array($cat, or_cats($b), true));
    }));
    $total = count($adds); $some = $total > 100 && ($_GET['all'] ?? '') !== '1';
    if ($some) $adds = array_slice($adds, 0, 100); ?>
<section class="card flush"><?php if (!$adds): ?><p class="empty">No contacts here.</p><?php else: ?><div class="card-h"><h2>Recent additions</h2><span class="small muted"><?= ($some ? 'Newest 100 of ' . $total : $total) . ($total === 1 ? ' contact' : ' contacts') ?></span></div>
<div class="tw"><table class="t"><thead><tr><th scope="col">Added on</th><th scope="col">Brand</th><th scope="col">Category</th><th scope="col">Contact</th><th scope="col">Added by</th></tr></thead><tbody>
<?php foreach ($adds as $p): $b = $by[(int)$p['brand_id']]; $at = strtotime($p['created_at']); ?><tr><td class="nowrap"><?= h(date('j M Y', $at)) ?><br><span class="small muted"><?= h(date('H:i', $at)) ?></span></td><th scope="row"><a href="<?= $open((int)$b['id']) ?>"><?= h($b['name']) ?></a></th><td><?= h(implode(', ', or_cats($b))) ?: '—' ?></td><td><?= h(implode(', ', array_filter([$p['name'], $p['title']], 'strlen'))) ?><?= $p['name'] . $p['title'] !== '' ? '<br>' : '' ?><span class="small"><?= h($p['email'] ?? $p['phone']) ?></span></td><td class="nowrap"><?= $p['source'] !== '' ? h($p['source']) : '<span class="muted">Not recorded</span>' ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($some) echo '<p class="card-f"><a class="btn sm" href="' . h(url('outreach_brands', $q + ['all' => 1])) . '">Show all ' . $total . '</a></p>'; endif; ?></section>
<?php page_end(['brandlist.js']); return; endif; ?>
<section class="card flush"><?php if (!$rows): ?><p class="empty">No brands here.</p><?php else: ?><div class="tw"><table class="t" data-orlist><thead><tr><th scope="col">Brand</th><th scope="col">Worked with</th><th scope="col">Category</th><th scope="col">Contacts</th><th scope="col">Your note</th></tr></thead><tbody>
<?php foreach ($rows as $r): $mine = $saved[(int)$r['id']] ?? []; $past = $with[(int)$r['id']] ?? []; ?><tr data-b="<?= h($r['name']) ?>" data-c="<?= h(implode('|', or_cats($r))) ?>" data-t="<?= $mine ? (int)(max(array_map('strtotime', array_column($mine, 'created_at'))) / 86400) : 0 ?>" data-m="<?= count(array_filter(array_column($mine, 'email'))) ?>" data-n="<?= $r['note'] !== '' ? 1 : 0 ?>" data-p="<?= count($mine) ?>" data-w="<?= count($past) ?>"><th scope="row"><a href="<?= $open((int)$r['id']) ?>"><?= h($r['name']) ?></a><br><a class="btn sm or-edit" href="<?= $open((int)$r['id']) ?>" aria-label="<?= h('Edit ' . $r['name']) ?>">Edit</a></th><td><?php
$one = function (array $c): string { return '<div class="or-p">' . h($c['artist']) . '<br><span class="small muted">' . h(implode(' · ', array_filter([$c['artist_cat'], or_when_text($c['worked_on'])], 'strlen'))) . '</span></div>'; };
echo implode('', array_map($one, array_slice($past, 0, 3)));
if (count($past) > 3) echo '<details class="or-more"><summary class="small">+ ' . (count($past) - 3) . ' more</summary>' . implode('', array_map($one, array_slice($past, 3))) . '</details>';
if (!$past) echo '—'; ?></td><td><?= h(implode(', ', or_cats($r))) ?: '—' ?></td><td><?php
foreach ($mine as $x) {
    $call = implode(', ', array_map(function ($t) { return '<a href="tel:' . h(preg_replace('/[^+\d]/', '', preg_replace('/(ext|x).*$/i', '', $t))) . '">' . h($t) . '</a>'; }, or_brands($x['phone'])));
    echo '<div class="or-p">' . implode('<br>', array_filter([$x['name'] !== '' || $x['title'] !== '' ? h(implode(', ', array_filter([$x['name'], $x['title']], 'strlen'))) : '', $x['email'] !== null ? '<span class="small">' . h($x['email']) . '</span>' : '', $call !== '' ? '<span class="small">' . $call . '</span>' : ''], 'strlen')) . '</div>';
}
if (!$mine) echo '<a class="small" href="' . $open((int)$r['id']) . '#contacts">+ Add a contact</a>'; ?></td><td class="small"><?= h(mb_strimwidth($r['note'], 0, 140, '…')) ?: '—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end(['brandlist.js']);
