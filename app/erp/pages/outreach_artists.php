<?php
// Every artist used in outreach. Owner only. Separate from the brands: nothing here belongs to a brand.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'roster') {
    [$n, $m] = or_add_roster();
    if ($n) or_log($n . ' artists added from the website');
    flash($n || $m ? ($n ? 'Added ' . $n . ($n === 1 ? ' artist' : ' artists') . ' from the website. ' : '') . ($m ? 'Filled empty boxes for ' . $m . ' already here.' : '') : 'Everyone on the website is already here.');
    redirect('outreach_artists');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'genders') {
    // A file with an artist and a gender on each row. Only fills empty ones, so nothing already chosen changes.
    $f = $_FILES['file'] ?? null;
    $text = is_array($f) && is_string($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 200000 ? (string)file_get_contents($f['tmp_name']) : '';
    $want = []; $odd = [];
    $means = ['woman' => 'female', 'female' => 'female', 'man' => 'male', 'male' => 'male', 'group' => 'other', 'non-binary' => 'other'];
    foreach (mb_check_encoding($text, 'UTF-8') ? preg_split('/\R/u', preg_replace('/^\xEF\xBB\xBF/', '', $text)) : [] as $line) {
        if (trim($line) === '') continue;
        $x = array_map(function ($t) { return trim((string)$t); }, str_getcsv($line, ',', '"', '\\'));
        if (count($x) < 2 || $x[0] === '' || strcasecmp($x[1], 'gender') === 0) continue;
        if (isset($means[strtolower($x[1])])) $want[or_key($x[0])] = [$x[0], $means[strtolower($x[1])]]; else $odd[] = clean_text($x[0], 120);
    }
    if (!$want) { flash('No artists and genders were found in that file. Choose the .csv file with the columns Artist and Gender.', 'err'); redirect('outreach_artists'); }
    $n = 0; $had = 0;
    db()->beginTransaction();
    foreach (q('SELECT id, name, gender FROM outreach_artists')->fetchAll() as $a) {
        $k = or_key($a['name']);
        if (!isset($want[$k])) continue;
        $g = $want[$k][1]; unset($want[$k]);
        if ($a['gender'] !== '') { $had++; continue; }
        q('UPDATE outreach_artists SET gender = ?, she = ?, her = ? WHERE id = ?', [$g, OR_GENDERS[$g][1], OR_GENDERS[$g][2], $a['id']]);
        $n++;
    }
    if ($n) or_log('Genders filled in', null, $n . ' artists');
    db()->commit();
    $miss = array_merge(array_map(function ($w) { return clean_text($w[0], 120); }, array_values($want)), $odd);
    flash('Gender filled in for ' . $n . ($n === 1 ? ' artist.' : ' artists.') . ($had ? ' ' . $had . ' already had one, so nothing changed for them.' : '') . ($miss ? ' Not matched: ' . implode(', ', array_slice($miss, 0, 20)) . (count($miss) > 20 ? ' and ' . (count($miss) - 20) . ' more' : '') . '.' : ''), $miss ? 'warn' : 'ok');
    redirect('outreach_artists');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'words') {
    // A file with the three email sentences for each artist. Fills empty boxes, and replaces what's there only when asked to.
    $f = $_FILES['file'] ?? null;
    $text = is_array($f) && is_string($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 1000000 ? (string)file_get_contents($f['tmp_name']) : '';
    $want = []; $odd = []; $head = null;
    foreach (mb_check_encoding($text, 'UTF-8') ? preg_split('/\R/u', preg_replace('/^\xEF\xBB\xBF/', '', $text)) : [] as $line) {
        if (trim($line) === '') continue;
        $x = array_map(function ($t) { return trim(preg_replace('/\s+/u', ' ', (string)$t)); }, str_getcsv($line, ',', '"', '\\'));
        if ($head === null) { $head = array_map('strtolower', array_slice($x, 0, 4)) === ['artist', 'why', 'audience', 'past work']; if (!$head) break; continue; }
        if ($x[0] === '') continue;
        $x = array_pad($x, 4, '');
        $bad = count($x) > 4 || max(array_map('mb_strlen', array_slice($x, 1, 2))) > 500 || mb_strlen($x[3]) > 1000 || strpbrk(str_replace('{category}', '', $x[1]) . $x[2] . $x[3], '{}') !== false;
        if ($bad) $odd[] = clean_text($x[0], 120); else $want[or_key($x[0])] = $x;
    }
    if (!$want && !$odd) { flash('No artists were found in that file. Choose the .csv file with the columns Artist, Why, Audience and Past work.', 'err'); redirect('outreach_artists'); }
    $n = 0; $kept = 0; $over = post('over') === '1'; $new = []; $bare = [];
    db()->beginTransaction();
    foreach (q('SELECT id, name, fit, audience, past FROM outreach_artists')->fetchAll() as $a) {
        $k = or_key($a['name']);
        if (!isset($want[$k])) continue;
        $x = $want[$k]; unset($want[$k]);
        $o = [];
        foreach (['fit', 'audience', 'past'] as $i => $c) {
            if ($x[$i + 1] === '') continue;
            if ($c === 'past') $x[$i + 1] = or_past_text(or_past_list($x[$i + 1]));
            if ($a[$c] === $x[$i + 1]) continue;
            if (trim((string)$a[$c]) === '' || $over) $o[$c] = $x[$i + 1]; else $kept++;
        }
        if (!$o) continue;
        q('UPDATE outreach_artists SET ' . implode(', ', array_map(function ($c) { return "$c = ?"; }, array_keys($o))) . ' WHERE id = ?', array_merge(array_values($o), [$a['id']]));
        $n++;
        if (isset($o['past'])) { $y = or_past_check($o['past']); $new += $y[1]; $bare = array_merge($bare, $y[0]); }
    }
    if ($n) or_log('Email sentences filled in', null, $n . ' artists');
    db()->commit();
    $list = function (array $m): string { return implode(', ', array_slice($m, 0, 20)) . (count($m) > 20 ? ' and ' . (count($m) - 20) . ' more' : '') . '.'; };
    $miss = array_map(function ($w) { return clean_text($w[0], 120); }, array_values($want));
    flash('Email sentences filled in for ' . $n . ($n === 1 ? ' artist.' : ' artists.') . ($kept ? ' ' . $kept . ($kept === 1 ? ' box' : ' boxes') . ' already had different words, so those were left as they are.' : '')
        . ($miss ? ' Not matched: ' . $list($miss) : '') . ($odd ? ' Skipped because a sentence is too long or uses brackets other than {category}: ' . $list($odd) : '')
        . ($bare ? ' Past work with no category, so never mentioned: ' . $list($bare) : '') . ($new ? ' Not on your category list, so never matched: ' . $list(array_values($new)) : ''), $miss || $odd || $bare || $new ? 'warn' : 'ok');
    redirect('outreach_artists');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'cats') {
    // A file with the suitable brand categories for each artist. Fills artists with none, and replaces what's ticked only when asked to.
    $f = $_FILES['file'] ?? null;
    $text = is_array($f) && is_string($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 1000000 ? (string)file_get_contents($f['tmp_name']) : '';
    $here = []; $want = []; $odd = []; $head = null;
    foreach (or_all_cats() as $x) $here[or_key($x)] = $x;
    foreach (mb_check_encoding($text, 'UTF-8') ? preg_split('/\R/u', preg_replace('/^\xEF\xBB\xBF/', '', $text)) : [] as $line) {
        if (trim($line) === '') continue;
        $x = array_map(function ($t) { return trim((string)$t); }, str_getcsv($line, ',', '"', '\\'));
        if ($head === null) { $head = array_map('strtolower', array_slice($x, 0, 2)) === ['artist', 'suitable brand categories']; if (!$head) break; continue; }
        if ($x[0] === '' || ($x[1] ?? '') === '') continue;
        $o = [];
        foreach (or_brands($x[1]) as $t) if (isset($here[or_key($t)])) $o[] = $here[or_key($t)]; else $odd[or_key($t)] = clean_text($t, 60);
        if ($o) $want[or_key($x[0])] = [$x[0], $o];
    }
    if (!$want) { flash('No artists and categories were found in that file. Choose the .csv file with the columns Artist and Suitable brand categories.', 'err'); redirect('outreach_artists'); }
    $n = 0; $kept = 0; $over = post('over') === '1'; $order = array_flip(array_values($here));
    db()->beginTransaction();
    foreach (q('SELECT id, name, cats FROM outreach_artists')->fetchAll() as $a) {
        $k = or_key($a['name']);
        if (!isset($want[$k])) continue;
        $o = array_values(array_unique($want[$k][1])); unset($want[$k]);
        usort($o, function ($x, $y) use ($order) { return $order[$x] <=> $order[$y]; });
        $o = implode(', ', $o);
        if ($o === (string)$a['cats']) continue;
        if (trim((string)$a['cats']) !== '' && !$over) { $kept++; continue; }
        q('UPDATE outreach_artists SET cats = ? WHERE id = ?', [$o, $a['id']]);
        $n++;
    }
    if ($n) or_log('Suitable categories filled in', null, $n . ' artists');
    db()->commit();
    $miss = array_map(function ($w) { return clean_text($w[0], 120); }, array_values($want)); $odd = array_values($odd);
    $list = function (array $m): string { return implode(', ', array_slice($m, 0, 20)) . (count($m) > 20 ? ' and ' . (count($m) - 20) . ' more' : '') . '.'; };
    flash('Suitable categories filled in for ' . $n . ($n === 1 ? ' artist.' : ' artists.') . ($kept ? ' ' . $kept . ' already had different ones ticked, so those were left as they are.' : '')
        . ($miss ? ' Artists not matched: ' . $list($miss) : '') . ($odd ? ' Not on your category list, so left out: ' . $list($odd) : ''), $miss || $odd ? 'warn' : 'ok');
    redirect('outreach_artists');
}
$all = q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll();
$s = clean_text($_GET['s'] ?? '', 80); $c = clean_text($_GET['c'] ?? '', 60); $need = !empty($_GET['need']);
$cats = [];
foreach ($all as $a) foreach (or_brands((string)$a['cats']) as $x) $cats[$x] = $x;
natcasesort($cats);
$n = count(array_filter($all, 'or_missing'));
$st = [];
foreach ($all as $a) $st[(int)$a['id']] = pf_state($a);
$make = array_values(array_map(function ($a) { return ['id' => (int)$a['id'], 'name' => $a['name']]; }, array_filter($all, function ($a) use ($st) { return $st[(int)$a['id']] === 'make'; })));
$rows = array_filter($all, function ($a) use ($s, $c, $need) { return ($s === '' || mb_stripos($a['name'] . ' ' . $a['act'] . ' ' . $a['cats'] . ' ' . $a['note'], $s) !== false) && ($c === '' || in_array($c, or_brands((string)$a['cats']), true)) && (!$need || or_missing($a)); });
page_start('Manage Artists', 'outreach');
echo '<link rel="stylesheet" href="/erp/assets/profile.css?v=' . ERP_ASSET_VER . '">' . head_row('OUTREACH', 'Manage Artists', btn(url('outreach'), 'Back to Outreach') . btn(url('outreach_sheets'), 'Quote Sheets') . btn(url('outreach_counts'), 'Follower counts') . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="roster"><button class="btn" type="submit">Add website artists</button></form>' . btn(url('outreach_artist'), '+ Add an artist', true)) . pf_auto();
?>
<section class="card stack" data-pf-many><?= csrf_field() ?><h2>Profile PDFs</h2><p><?= h(count(array_keys($st, 'ready', true)) . ' ready, ' . count($make) . ' to make, ' . count(array_keys($st, 'none', true)) . ' waiting for a photo.') ?> Each artist’s PDF goes with their first email to a brand, not with follow-ups.</p>
<div class="row-actions"><button class="btn pri" type="button" data-pf-all="<?= h(json_encode($make, JSON_UNESCAPED_UNICODE)) ?>">Make all PDFs</button><label class="pf-file">Load a profiles file<input type="file" accept=".json,application/json" data-pf-pack></label></div>
<p class="hint">A profiles file from Claude brings photos, numbers and videos for many artists. It only fills what’s empty, so your own changes stay.</p><p role="status" data-pf-out></p></section>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_artists"><?php if ($need) echo '<input type="hidden" name="need" value="1">'; ?>
<a class="pill<?= $need ? '' : ' on' ?>" href="<?= h(url('outreach_artists')) ?>">All (<?= count($all) ?>)</a><a class="pill<?= $need ? ' on' : '' ?>" href="<?= h(url('outreach_artists', ['need' => 1])) ?>">Need details (<?= $n ?>)</a>
<?php if ($cats): ?><select name="c" aria-label="Brand category" data-autosubmit><option value="">All brand categories</option><?php foreach ($cats as $x) echo '<option' . ($x === $c ? ' selected' : '') . '>' . h($x) . '</option>'; ?></select><?php endif; ?>
<label class="inline"><span class="sr">Search</span><input name="s" type="search" value="<?= h($s) ?>" placeholder="Search artists"></label><button class="btn sm" type="submit">Search</button></form>
<section class="card flush"><?php if (!$rows): ?><p class="empty"><?= $all ? 'No matches.' : 'No artists yet.' ?></p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col">Gender</th><th scope="col">Followers</th><th scope="col">Suitable brand categories</th><th scope="col">Won’t do</th><th scope="col">Details</th></tr></thead><tbody>
<?php foreach ($rows as $a): $to = h(url('outreach_artist', ['id' => $a['id']])); $m = or_missing($a); $l = or_brands((string)$a['cats']); ?>
<tr><th scope="row"><a href="<?= $to ?>"><?= h($a['name']) ?></a><br><span class="small muted"><?= h($a['act']) ?></span></th><td><?= h(OR_GENDERS[$a['gender']][0] ?? '—') ?></td><td class="small"><?= h(implode(' · ', array_filter([$a['instagram'], $a['youtube']]))) ?: '—' ?></td><td><?= $l ? h(implode(', ', array_slice($l, 0, 4)) . (count($l) > 4 ? ' and ' . (count($l) - 4) . ' more' : '')) : '—' ?></td><td><?= h($a['wont_do']) ?: '—' ?></td>
<td><?= $a['is_exclusive'] ? '<span class="chip">Exclusive</span> ' : '' ?><?= $m ? '<span class="chip s-part">Needs ' . h(count($m) === 1 ? $m[0] : count($m) . ' details') . '</span>' : '<span class="chip s-paid">Ready</span>' ?> <?= ['ready' => '<span class="chip s-paid">PDF ready</span>', 'make' => '<span class="chip s-part">PDF to make</span>', 'none' => '<span class="chip s-part">Needs a photo</span>'][$st[(int)$a['id']]] ?><br><a class="btn sm or-edit" href="<?= $to ?>" aria-label="<?= h('Edit ' . $a['name']) ?>">Edit</a> <a class="btn sm or-edit" href="<?= h(url('outreach_profile', ['id' => $a['id']])) ?>" aria-label="<?= h('Profile of ' . $a['name']) ?>">Profile PDF</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="card"><details><summary>Fill in suitable categories from a file</summary><form method="post" enctype="multipart/form-data" class="inline-form or-pad"><?= csrf_field() ?><input type="hidden" name="act" value="cats"><label class="inline">File (.csv)<input type="file" name="file" accept=".csv,text/csv" required></label><label class="inline"><input type="checkbox" name="over" value="1"> Replace what’s already ticked</label><button class="btn sm" type="submit">Fill in</button></form><p class="hint">Two columns: Artist and Suitable brand categories (with commas between them). Only artists with nothing ticked are changed, unless you tick “Replace”.</p></details></section>
<section class="card"><details><summary>Fill in genders from a file</summary><form method="post" enctype="multipart/form-data" class="inline-form or-pad"><?= csrf_field() ?><input type="hidden" name="act" value="genders"><label class="inline">File (.csv)<input type="file" name="file" accept=".csv,text/csv" required></label><button class="btn sm" type="submit">Fill in</button></form><p class="hint">Two columns: Artist and Gender (Woman, Man or Group). Only artists with no gender set are changed.</p></details></section>
<section class="card"><details><summary>Fill in email sentences from a file</summary><form method="post" enctype="multipart/form-data" class="inline-form or-pad"><?= csrf_field() ?><input type="hidden" name="act" value="words"><label class="inline">File (.csv)<input type="file" name="file" accept=".csv,text/csv" required></label><label class="inline"><input type="checkbox" name="over" value="1"> Replace what’s already there</label><button class="btn sm" type="submit">Fill in</button></form><p class="hint">Four columns: Artist, Why, Audience and Past work. Only empty boxes are filled unless you tick “Replace”. An empty box in the file never clears anything.</p></details></section>
<?php
page_end(['profile.js']);
