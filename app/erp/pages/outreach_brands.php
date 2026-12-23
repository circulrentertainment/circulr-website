<?php
// Every brand, who we know there, and a place to add more. Owner only.
$s = clean_text($_GET['s'] ?? '', 80);
$cat = clean_text($_GET['c'] ?? '', 60);
$who = ($_GET['w'] ?? '') === 'none' ? 'none' : '';
$artists = q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll();
$err = ''; $paste = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'note') {
        q('UPDATE outreach_brands SET note = ? WHERE id = ?', [post('note', 500), (int)post('id')]);
        flash('Note saved.');
        redirect('outreach_brands', ['s' => $s, 'c' => $cat, 'w' => $who]);
    }
    if ($act === 'sheet') {
        $n = or_brand_sheet(post('sheet', 2000000));
        if (!isset($n['error'])) {
            flash($n['added'] . ($n['added'] === 1 ? ' new brand' : ' new brands') . ' added.' . ($n['filled'] ? ' ' . $n['filled'] . ' you already had ' . ($n['filled'] === 1 ? 'is' : 'are') . ' now under more categories.' : '') . ($n['same'] ? ' ' . $n['same'] . ' already there.' : '')
                . ($n['emails'] ? ' ' . $n['emails'] . ' rows also have an email address. Those need an artist, so add them with “Paste many from a sheet”.' : ''));
            redirect('outreach_brands');
        }
        $err = $n['error'];
    }
    $a = or_artist((int)post('artist'));
    $category = post('category', 60);
    if ($act === 'one') $lines = [[post('brand', 120), post('person', 120), post('email', 500)]];
    else {
        $paste = post('rows', 60000);
        $lines = array_map(function ($l) { return array_map('trim', explode(strpos($l, "\t") !== false ? "\t" : ',', $l)); }, array_values(array_filter(preg_split('/\r?\n/', $paste), function ($l) { return trim($l) !== ''; })));
        if (count($lines) > 500) $err = 'Paste up to 500 rows at a time.';
        foreach ($lines as $i => $l) if ($i === 0 && preg_match('/^brand( name)?$/i', $l[0])) unset($lines[0]);
    }
    if ($err !== '') { /* said above */ }
    elseif (!$a) $err = 'Choose the artist.';
    elseif ($category === '') $err = 'Type the category, for example Skincare.';
    elseif (or_get('intro') === '') $err = 'Write the first-email text in Settings first, or copy it from your sheet by connecting the outreach Gmail.';
    elseif (!$lines || trim($lines[array_key_first($lines)][0] ?? '') === '') $err = 'Type the brand.';
    if (!$err) {
        // Check every row before adding any
        $todo = [];
        foreach ($lines as $l) {
            $brand = trim($l[0] ?? ''); $person = trim($l[1] ?? ''); $raw = trim($l[2] ?? '');
            if ($raw === '' && strpos($person, '@') !== false) { $raw = $person; $person = ''; }
            $mails = array_values(array_filter(preg_split('/[\s;,]+/', $raw), function ($m) { return $m !== '' && !preg_match('#^(na|n/a|-|none)$#i', $m); }));
            if ($brand === '') { $err = 'A row has no brand name.'; break; }
            foreach ($mails as $m) if (or_email($m) === '') { $err = $brand . ': “' . $m . '” isn’t an email address.'; break 2; }
            $todo[] = [$brand, $person, array_map('or_email', $mails)];
        }
    }
    if (!$err) {
        db()->beginTransaction();
        $n = ['added' => 0, 'joined' => 0, 'joined_edited' => 0, 'known' => 0, 'brands' => 0];
        foreach ($todo as [$brand, $person, $mails]) {
            if (or_brand_add($brand, $category)) $n['brands']++;
            foreach ($mails as $i => $m) $n[or_add($a, $brand, $category, $i === 0 ? $person : '', $m)]++;
        }
        db()->commit();
        $say = [$n['added'] . ($n['added'] === 1 ? ' contact' : ' contacts') . ' added'];
        if ($n['brands']) $say[] = $n['brands'] . ($n['brands'] === 1 ? ' new brand' : ' new brands');
        if ($n['joined'] + $n['joined_edited']) $say[] = ($n['joined'] + $n['joined_edited']) . ' added to someone you already had';
        if ($n['known']) $say[] = $n['known'] . ' already there';
        flash(implode(', ', $say) . '.' . ($n['added'] ? ' Their emails are written and wait for your approval.' : '') . ($n['joined_edited'] ? ' You had edited an email that now covers another brand: please check it.' : ''));
        redirect('outreach_brands');
    }
}
$where = []; $args = [];
if ($s !== '') { $where[] = 'name LIKE ?'; $args[] = '%' . addcslashes($s, '%_\\') . '%'; }
$rows = q('SELECT * FROM outreach_brands' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY category, name', $args)->fetchAll();
if ($cat !== '') $rows = array_values(array_filter($rows, function ($r) use ($cat) { return in_array($cat, or_cats($r), true); }));
$cats = []; // a brand counts in every category it's under
$total = 0;
foreach (q('SELECT category, also FROM outreach_brands')->fetchAll() as $b) { $total++; foreach (or_cats($b) ?: [''] as $c) $cats[$c] = ($cats[$c] ?? 0) + 1; }
uksort($cats, 'strcasecmp');
$angle = or_angles()[$cat] ?? '';
$people = [];
foreach (q('SELECT id, brands, first_name, email, status, approved FROM outreach_contacts ORDER BY id')->fetchAll() as $c) foreach (or_brands($c['brands']) as $b) $people[mb_strtolower($b)][] = $c;
$none = count(array_filter(q('SELECT name FROM outreach_brands')->fetchAll(PDO::FETCH_COLUMN), function ($b) use ($people) { return empty($people[mb_strtolower($b)]); }));
if ($who) $rows = array_values(array_filter($rows, function ($r) use ($people) { return empty($people[mb_strtolower($r['name'])]); }));
$link = function (array $o) use ($s, $cat, $who): string { return h(url('outreach_brands', array_filter($o + ['s' => $s, 'c' => $cat, 'w' => $who], 'strlen'))); };
$pick = '<select name="artist" required>' . (count($artists) === 1 ? '' : '<option value="">Choose…</option>') . implode('', array_map(function ($a) { return '<option value="' . (int)$a['id'] . '"' . ((int)post('artist') === (int)$a['id'] ? ' selected' : '') . '>' . h($a['name']) . '</option>'; }, $artists)) . '</select>';
page_start('Outreach brands', 'outreach');
echo head_row('OUTREACH', 'Brands & contacts', btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (!$artists): ?><section class="card"><p class="empty">Add an artist first. <a href="<?= h(url('outreach_settings')) ?>">Open Outreach settings</a></p></section>
<?php else: ?>
<section class="card stack"><h2>Add a contact</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="one"><div class="fields">
<label>Artist<?= $pick ?></label><label>Category<input name="category" list="cats" value="<?= h(post('category') ?: $cat) ?>" maxlength="60" required></label>
<label>Brand<input name="brand" list="brands" value="<?= h($paste === '' ? (post('brand') ?: clean_text($_GET['b'] ?? '', 120)) : '') ?>" maxlength="120" required></label><label>Person’s name (if you know it)<input name="person" value="<?= h(post('person')) ?>" maxlength="120"></label>
<label class="span2">Email<input name="email" type="email" value="<?= h($paste === '' ? post('email') : '') ?>" maxlength="190" required></label></div>
<div><button class="btn pri" type="submit">Add and write the email</button></div></form>
<details<?= $paste !== '' ? ' open' : '' ?>><summary>Paste many from a sheet</summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="many"><div class="fields"><label>Artist<?= $pick ?></label><label>Category<input name="category" list="cats" value="<?= h(post('category')) ?>" maxlength="60" required></label>
<label class="span2">Rows: brand, person, email<textarea name="rows" rows="8" required placeholder="Copy the three columns from your sheet and paste them here"><?= h($paste) ?></textarea></label></div><p class="hint">A brand with no email is kept as one to research.</p><div><button class="btn" type="submit">Add them all</button></div></form></details>
<datalist id="cats"><?php foreach ($cats as $k => $x) echo '<option value="' . h($k) . '">'; ?></datalist><datalist id="brands"><?php foreach (q('SELECT name FROM outreach_brands ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) as $b) echo '<option value="' . h($b) . '">'; ?></datalist></section>
<?php endif; ?>
<section class="card stack"><details<?= $err !== '' && post('act') === 'sheet' ? ' open' : '' ?>><summary>Add a list of brands from a sheet (no emails needed)</summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="sheet">
<p class="hint">Open the tab in Google Sheets, press Cmd + A twice, then Cmd + C, and paste below. It uses the Brand, Category, Other listed categories and Suggested campaign angle columns. Brands you already have keep their details, and no emails are written.</p>
<label>The whole tab, headings included<textarea name="sheet" rows="8" required></textarea></label><div><button class="btn pri" type="submit">Add these brands</button></div></form></details></section>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_brands"><input type="hidden" name="c" value="<?= h($cat) ?>"><input type="hidden" name="w" value="<?= h($who) ?>">
<a class="pill<?= $cat === '' && !$who ? ' on' : '' ?>" href="<?= $link(['c' => '', 'w' => '']) ?>">All (<?= $total ?>)</a><a class="pill<?= $who ? ' on' : '' ?>" href="<?= $link(['w' => $who ? '' : 'none']) ?>">No contact yet (<?= $none ?>)</a>
<?php foreach ($cats as $k => $x) echo '<a class="pill' . ($cat === (string)$k ? ' on' : '') . '" href="' . $link(['c' => (string)$k]) . '">' . h($k ?: 'No category') . ' (' . (int)$x . ')</a>'; ?>
<label class="inline"><span class="sr">Search</span><input name="s" value="<?= h($s) ?>" placeholder="Search brands"></label><button class="btn sm" type="submit">Search</button></form>
<?php if ($angle !== '') echo '<div class="flash info"><span>Suggested angle for ' . h($cat) . ': ' . h($angle) . '. Only for you: it’s never put in an email.</span></div>'; ?>
<section class="card flush"><?php if (!$rows): ?><p class="empty">No brands here.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Brand</th><th scope="col">Category</th><th scope="col">Contacts</th><th scope="col">Your note</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><th scope="row"><?= h($r['name']) ?></th><td><?= h(implode(', ', or_cats($r))) ?></td><td><?php
$p = $people[mb_strtolower($r['name'])] ?? [];
foreach ($p as $c) echo '<div class="or-p"><a href="' . h(url('outreach_contact', ['id' => $c['id']])) . '">' . h($c['email']) . '</a> ' . or_chip($c) . '</div>';
if (!$p) echo '<a class="small" href="' . h(url('outreach_brands', ['b' => $r['name'], 'c' => $cat !== '' ? $cat : $r['category']])) . '">+ Add a contact</a>'; ?></td>
<td><details><summary class="small"><?= h($r['note'] !== '' ? mb_strimwidth($r['note'], 0, 60, '…') : 'Add a note') ?></summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="note"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><textarea name="note" rows="3" maxlength="500" aria-label="<?= h('Note about ' . $r['name']) ?>"><?= h($r['note']) ?></textarea><div><button class="btn sm" type="submit">Save</button></div></form></details></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end();
