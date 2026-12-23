<?php
// Every brand, who we know there, and a place to add more. Owner only.
$s = clean_text($_GET['s'] ?? '', 80);
$cat = clean_text($_GET['c'] ?? '', 60);
$who = in_array($_GET['w'] ?? '', ['none', 'new'], true) ? $_GET['w'] : '';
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
                . ($n['people'] ? ' ' . $n['people'] . ($n['people'] === 1 ? ' contact' : ' contacts') . ' saved. No emails are written yet: tick them in the list below and choose the artist.' : '') . ($n['known'] ? ' ' . $n['known'] . ($n['known'] === 1 ? ' contact' : ' contacts') . ' already saved.' : '')
                . ($n['bad'] ? ' Not email addresses, so left out: ' . implode(', ', array_slice($n['bad'], 0, 10)) . (count($n['bad']) > 10 ? ' and ' . (count($n['bad']) - 10) . ' more' : '') . '.' : ''), $n['bad'] ? 'warn' : 'ok');
            redirect('outreach_brands');
        }
        $err = $n['error'];
    }
    if ($act === 'person' || $act === 'person_off') {
        $p = q('SELECT * FROM outreach_people WHERE id = ?', [(int)post('id')])->fetch();
        if (!$p) { flash('That contact isn’t here any more.', 'warn'); redirect('outreach_brands'); }
        if ($act === 'person_off') {
            q('DELETE FROM outreach_people WHERE id = ?', [$p['id']]);
            or_log('Contact removed', null, $p['email']);
            flash($p['email'] . ' is removed. Emails already written to them are kept.');
            redirect('outreach_brands', ['s' => $s, 'c' => $cat, 'w' => $who]);
        }
        $v = [post('name', 120), post('title', 120), or_email(post('email', 190))];
        if ($v[2] === '') $err = 'That email address doesn’t look right.';
        elseif (q('SELECT COUNT(*) FROM outreach_people WHERE brand_id = ? AND email = ? AND id <> ?', [$p['brand_id'], $v[2], $p['id']])->fetchColumn()) $err = 'That email address is already saved for this brand.';
        else {
            q('UPDATE outreach_people SET name = ?, title = ?, email = ? WHERE id = ?', array_merge($v, [$p['id']]));
            flash('Contact saved.');
            redirect('outreach_brands', ['s' => $s, 'c' => $cat, 'w' => $who]);
        }
    }
    if ($act === 'write') {
        $a = or_artist((int)post('artist'));
        $ids = array_values(array_unique(array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [])));
        if (!$a) $err = 'Choose the artist.';
        elseif (!$ids) $err = 'Tick the people to write to.';
        elseif (count($ids) > 500) $err = 'Tick up to 500 people at a time.';
        elseif (or_get('intro') === '') $err = 'Write the first-email text in Settings first, or copy it from your sheet by connecting the outreach Gmail.';
        else {
            $use = post('pickcat', 60) ?: $cat; // the category they were ticked under
            db()->beginTransaction();
            $n = ['added' => 0, 'joined' => 0, 'joined_edited' => 0, 'known' => 0];
            foreach (q('SELECT p.name, p.email, b.name brand, b.category, b.also FROM outreach_people p JOIN outreach_brands b ON b.id = p.brand_id WHERE p.id IN (' . implode(',', $ids) . ') ORDER BY b.name, p.id')->fetchAll() as $p)
                $n[or_add($a, $p['brand'], $use !== '' && in_array($use, or_cats($p), true) ? $use : $p['category'], $p['name'], $p['email'])]++;
            db()->commit();
            $n['joined'] += $n['joined_edited'];
            flash($n['added'] . ($n['added'] === 1 ? ' email' : ' emails') . ' written for ' . $a['name'] . '.' . ($n['added'] ? ' Read and approve them on the Outreach page.' : '') . ($n['joined'] ? ' ' . $n['joined'] . ' added to someone you already had.' : '') . ($n['known'] ? ' ' . $n['known'] . ' already there.' : '')
                . ($n['joined_edited'] ? ' You had edited an email that now covers another brand: please check it.' : ''));
            redirect('outreach_brands', ['s' => $s, 'c' => $cat, 'w' => $who]);
        }
    }
    if (!in_array($act, ['one', 'many'], true)) { if ($err === '') redirect('outreach_brands'); } else {
    $a = or_artist((int)post('artist'));
    $category = post(post('category') === '+' ? 'category_new' : 'category', 60);
    if ($act === 'one') $lines = [[post(post('brand') === '+' ? 'brand_new' : 'brand', 120), post('person', 120), post('email', 500)]];
    else {
        $paste = post('rows', 60000);
        $lines = array_map(function ($l) { return array_map('trim', explode(strpos($l, "\t") !== false ? "\t" : ',', $l)); }, array_values(array_filter(preg_split('/\r?\n/', $paste), function ($l) { return trim($l) !== ''; })));
        if (count($lines) > 500) $err = 'Paste up to 500 rows at a time.';
        foreach ($lines as $i => $l) if ($i === 0 && preg_match('/^brand( name)?$/i', $l[0])) unset($lines[0]);
    }
    if ($err !== '') { /* said above */ }
    elseif (!$a) $err = 'Choose the artist.';
    elseif ($category === '') $err = 'Choose the category, or type the new one.';
    elseif (or_get('intro') === '') $err = 'Write the first-email text in Settings first, or copy it from your sheet by connecting the outreach Gmail.';
    elseif (!$lines || trim($lines[array_key_first($lines)][0] ?? '') === '') $err = 'Choose the brand, or type the new one.';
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
            [$brand, $category] = or_known($brand, $category);
            if (or_brand_add($brand, $category)) $n['brands']++;
            else or_brand_link($brand, $category);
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
}
$every = q('SELECT * FROM outreach_brands ORDER BY name')->fetchAll();
$find = function (string $n) use ($every): ?array { foreach ($every as $b) if ($n !== '' && $b['name'] === $n) return $b; return null; };
$only = $find(clean_text($_GET['n'] ?? '', 120)); // the brand chosen in the list's dropdown
if ($only && $cat !== '' && !in_array($cat, or_cats($only), true)) $only = null;
$b0 = $find(clean_text($_GET['b'] ?? '', 120)); // "+ Add a contact" beside a brand
$one = $err !== '' && post('act') === 'one';
$where = []; $args = [];
if ($only) { $where[] = 'id = ?'; $args[] = $only['id']; }
elseif ($s !== '') { $where[] = 'name LIKE ?'; $args[] = '%' . addcslashes($s, '%_\\') . '%'; }
$rows = q('SELECT * FROM outreach_brands' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY category, name', $args)->fetchAll();
if ($cat !== '') $rows = array_values(array_filter($rows, function ($r) use ($cat) { return in_array($cat, or_cats($r), true); }));
$cats = []; // a brand counts in every category it's under
$total = 0;
foreach (q('SELECT category, also FROM outreach_brands')->fetchAll() as $b) { $total++; foreach (or_cats($b) ?: [''] as $c) $cats[$c] = ($cats[$c] ?? 0) + 1; }
uksort($cats, 'strcasecmp');
$angle = or_angles()[$cat] ?? '';
$people = [];
foreach (q('SELECT id, brands, first_name, email, status, approved FROM outreach_contacts ORDER BY id')->fetchAll() as $c) foreach (or_brands($c['brands']) as $b) $people[mb_strtolower($b)][] = $c;
$saved = []; // people saved at a brand, whether or not an email has been written
foreach (q('SELECT * FROM outreach_people ORDER BY id')->fetchAll() as $p) $saved[(int)$p['brand_id']][] = $p;
$empty = function (array $b) use ($people, $saved): bool { return empty($people[mb_strtolower($b['name'])]) && empty($saved[(int)$b['id']]); };
$none = count(array_filter($every, $empty));
$edit = q('SELECT p.*, b.name brand FROM outreach_people p JOIN outreach_brands b ON b.id = p.brand_id WHERE p.id = ?', [get_int('who')])->fetch();
$fresh = function (array $b) use ($saved): bool { foreach ($saved[(int)$b['id']] ?? [] as $p) if (strtotime($p['created_at']) > time() - 7 * 86400) return true; return false; };
$new = count(array_filter($every, $fresh));
if ($who) $rows = array_values(array_filter($rows, $who === 'new' ? $fresh : $empty));
$tick = array_sum(array_map(function ($r) use ($saved) { return count($saved[(int)$r['id']] ?? []); }, $rows));
$link = function (array $o) use ($s, $cat, $who): string { return h(url('outreach_brands', array_filter($o + ['s' => $s, 'c' => $cat, 'w' => $who], 'strlen'))); };
$catPick = function (string $v, string $new) use ($cats): string {
    $o = '<label>Category<select name="category" required><option value="">Choose…</option><option value="+"' . ($v === '+' ? ' selected' : '') . '>+ New category</option>';
    foreach ($cats as $k => $x) if ((string)$k !== '') $o .= '<option value="' . h((string)$k) . '"' . ($v === (string)$k ? ' selected' : '') . '>' . h((string)$k) . '</option>';
    return $o . '</select></label><label' . ($v === '+' ? '' : ' hidden') . ' data-new="category">New category’s name<input name="category_new" value="' . h($new) . '" maxlength="60"></label>';
};
$pick = '<select name="artist" required>' . (count($artists) === 1 ? '' : '<option value="">Choose…</option>') . implode('', array_map(function ($a) { return '<option value="' . (int)$a['id'] . '"' . ((int)post('artist') === (int)$a['id'] ? ' selected' : '') . '>' . h($a['name']) . '</option>'; }, $artists)) . '</select>';
page_start('Outreach brands', 'outreach');
echo head_row('OUTREACH', 'Brands & contacts', btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (or_get('feed_last') !== '') echo '<div class="flash info"><span>Last automatic update, ' . h(date('j M, H:i', strtotime(or_get('feed_seen') ?: 'now'))) . ': ' . h(or_get('feed_last')) . '. <a href="' . h(url('outreach_brands', ['w' => 'new'])) . '">See what’s new</a></span></div>';
if (!$artists): ?><section class="card"><p class="empty">Add an artist first. <a href="<?= h(url('outreach_settings')) ?>">Open Outreach settings</a></p></section>
<?php else: ?>
<?php if ($edit): ?><section class="card stack"><h2><?= h($edit['brand']) ?></h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="person"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><div class="fields">
<label>Person’s name<input name="name" value="<?= h($edit['name']) ?>" maxlength="120"></label><label>Job title<input name="title" value="<?= h($edit['title']) ?>" maxlength="120"></label>
<label>Email<input name="email" type="email" value="<?= h($edit['email']) ?>" maxlength="190" required></label></div><p class="hint">This changes the saved contact only. Emails already written stay as they are.</p><div><button class="btn pri" type="submit">Save</button></div></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="person_off"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><button class="btn sm" type="submit" data-confirm="Remove <?= h($edit['email']) ?> from <?= h($edit['brand']) ?>?">Remove this contact</button></form></section><?php endif; ?>
<section class="card stack"><h2>Add a contact</h2><form method="post" class="stack" data-orpick><?= csrf_field() ?><input type="hidden" name="act" value="one"><div class="fields">
<label class="span2">Artist<?= $pick ?></label>
<?= $catPick($one ? post('category', 60) : ($b0 && ($cat === '' || !in_array($cat, or_cats($b0), true)) ? $b0['category'] : $cat), $one ? post('category_new', 60) : '') ?>
<label>Brand<select name="brand" required><option value="">Choose…</option><option value="+"<?= $one && post('brand') === '+' ? ' selected' : '' ?>>+ New brand</option><?php $sel = $one ? post('brand', 120) : ($b0['name'] ?? ''); foreach ($every as $b) echo '<option value="' . h($b['name']) . '" data-c="' . h(implode('|', or_cats($b))) . '"' . ($sel === $b['name'] ? ' selected' : '') . '>' . h($b['name']) . '</option>'; ?></select></label>
<label<?= $one && post('brand') === '+' ? '' : ' hidden' ?> data-new="brand">New brand’s name<input name="brand_new" value="<?= h($one ? post('brand_new', 120) : '') ?>" maxlength="120"></label>
<label>Person’s name (if you know it)<input name="person" value="<?= h($one ? post('person', 120) : '') ?>" maxlength="120"></label>
<label>Email<input name="email" type="email" value="<?= h($one ? post('email', 190) : '') ?>" maxlength="190" required></label></div>
<div><button class="btn pri" type="submit">Add and write the email</button></div></form>
<details<?= $paste !== '' ? ' open' : '' ?>><summary>Paste many from a sheet</summary><form method="post" class="stack" data-orpick><?= csrf_field() ?><input type="hidden" name="act" value="many"><div class="fields"><label class="span2">Artist<?= $pick ?></label><?= $catPick($paste !== '' ? post('category', 60) : '', $paste !== '' ? post('category_new', 60) : '') ?>
<label class="span2">Rows: brand, person, email<textarea name="rows" rows="8" required placeholder="Copy the three columns from your sheet and paste them here"><?= h($paste) ?></textarea></label></div><p class="hint">A brand with no email is kept as one to research.</p><div><button class="btn" type="submit">Add them all</button></div></form></details></section>
<?php endif; ?>
<section class="card stack" data-orsheet><h2>Import brands and contacts</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="sheet">
<p class="hint">Excel or CSV works best. PDF, JPG and PNG also work. The list needs the headings Brand and Category. To add people too, include Contact person, Designation and Business email. What you already have is kept, and no emails are written.</p>
<label class="drop" data-drop><span class="btn pri">Choose the file</span><span>or drop it here</span>
<input type="file" class="sr" accept=".csv,.txt,.tsv,.xls,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-file></label>
<p class="hint" data-msg role="status"></p><div class="stack" data-preview hidden></div>
<details<?= $err !== '' && post('act') === 'sheet' ? ' open' : '' ?>><summary>Or paste it</summary><label>The whole tab, headings included<textarea name="sheet" rows="8"></textarea></label></details>
<div><button class="btn pri" type="submit">Add these</button></div></form></section>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_brands"><input type="hidden" name="w" value="<?= h($who) ?>">
<a class="pill<?= $cat === '' && !$who && !$only && $s === '' ? ' on' : '' ?>" data-orreset href="<?= h(url('outreach_brands')) ?>">All (<?= $total ?>)</a><a class="pill<?= $who === 'none' ? ' on' : '' ?>" data-orreset href="<?= $link(['w' => $who === 'none' ? '' : 'none']) ?>">No contact yet (<?= $none ?>)</a><?php if ($new || $who === 'new'): ?><a class="pill<?= $who === 'new' ? ' on' : '' ?>" data-orreset href="<?= $link(['w' => $who === 'new' ? '' : 'new']) ?>">New this week (<?= $new ?>)</a><?php endif; ?>
<label class="inline">Category<select name="c" data-autosubmit><option value="">All categories</option><?php foreach ($cats as $k => $x) if ((string)$k !== '') echo '<option value="' . h((string)$k) . '"' . ($cat === (string)$k ? ' selected' : '') . '>' . h((string)$k) . ' (' . (int)$x . ')</option>'; ?></select></label>
<label class="inline">Brand<select name="n" data-autosubmit><option value="">All brands</option><?php foreach ($every as $b) if ($cat === '' || in_array($cat, or_cats($b), true)) echo '<option value="' . h($b['name']) . '"' . ($only && $only['id'] === $b['id'] ? ' selected' : '') . '>' . h($b['name']) . '</option>'; ?></select></label>
<label class="inline"><span class="sr">Search</span><input name="s" value="<?= h($only ? '' : $s) ?>" placeholder="Search brands"></label><button class="btn sm" type="submit">Search</button></form>
<?php if ($angle !== '') echo '<div class="flash info"><span>Suggested angle for ' . h($cat) . ': ' . h($angle) . '. Only for you: it’s never put in an email.</span></div>'; ?>
<?php if ($tick && $artists): ?><section class="card stack"><h2>Write to saved contacts</h2><form method="post" id="orwrite" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="write"><div class="fields"><label>Artist<?= $pick ?></label></div>
<input type="hidden" name="pickcat" value=""><div class="or-row"><label class="inline"><input type="checkbox" data-orall> Select all <?= $tick ?> in this list</label><label class="inline" data-orby hidden>or a category<select data-orcat><option value="">Choose a category</option></select></label></div>
<div class="or-brands" data-orbrands hidden></div><p data-orcount role="status"></p><p class="hint">Tick or untick anyone here or in the list below, then choose the artist. Emails are written for you to approve. Nothing is sent.</p><div><button class="btn pri" type="submit">Write the emails</button></div></form></section><?php endif; ?>
<section class="card flush"><?php if (!$rows): ?><p class="empty">No brands here.</p><?php else: ?><div class="tw"><table class="t" data-orlist><thead><tr><th scope="col">Brand</th><th scope="col">Category</th><th scope="col">Contacts</th><th scope="col">Your note</th></tr></thead><tbody>
<?php foreach ($rows as $r): $mine = $saved[(int)$r['id']] ?? []; ?><tr data-b="<?= h($r['name']) ?>" data-c="<?= h(implode('|', or_cats($r))) ?>" data-t="<?= $mine ? (int)(max(array_map('strtotime', array_column($mine, 'created_at'))) / 86400) : 0 ?>" data-w="<?= count($people[mb_strtolower($r['name'])] ?? []) ?>" data-n="<?= $r['note'] !== '' ? 1 : 0 ?>"><th scope="row"><?= h($r['name']) ?></th><td><?= h(implode(', ', or_cats($r))) ?></td><td><?php
$p = $people[mb_strtolower($r['name'])] ?? [];
foreach ($saved[(int)$r['id']] ?? [] as $x) echo '<div class="or-p or-w"><input type="checkbox" form="orwrite" name="ids[]" value="' . (int)$x['id'] . '" aria-label="' . h('Write to ' . $x['email'] . ' at ' . $r['name']) . '"><span><a href="' . $link(['who' => $x['id']]) . '">' . h($x['name'] !== '' ? $x['name'] : $x['email']) . '</a>' . ($x['title'] !== '' ? ', ' . h($x['title']) : '') . ($x['name'] !== '' ? '<br><span class="small">' . h($x['email']) . '</span>' : '') . '</span></div>';
foreach ($p as $c) echo '<div class="or-p"><a href="' . h(url('outreach_contact', ['id' => $c['id']])) . '">' . h($c['email']) . '</a> ' . or_chip($c) . '</div>';
if (!$p && empty($saved[(int)$r['id']])) echo '<a class="small" href="' . h(url('outreach_brands', ['b' => $r['name'], 'c' => $cat !== '' ? $cat : $r['category']])) . '">+ Add a contact</a>'; ?></td>
<td><details><summary class="small"><?= h($r['note'] !== '' ? mb_strimwidth($r['note'], 0, 60, '…') : 'Add a note') ?></summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="note"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><textarea name="note" rows="3" maxlength="500" aria-label="<?= h('Note about ' . $r['name']) ?>"><?= h($r['note']) ?></textarea><div><button class="btn sm" type="submit">Save</button></div></form></details></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end(['import.js', 'outreach.js', 'brandlist.js']);
