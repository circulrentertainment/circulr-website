<?php
// One quote sheet: see it, change it, share it, or make a new one from an uploaded file. Owner only.
$id = get_int('id');
$s = $id ? sheet($id) : null;
if ($id && !$s) { flash('That quote sheet isn’t in the ERP.', 'warn'); redirect('outreach_sheets'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'save') {
        $raw = json_decode((string)($_POST['data'] ?? ''), true);
        if (!is_array($raw)) { flash('The sheet didn’t arrive in full, so nothing was changed. Try again.', 'err'); redirect($id ? 'outreach_sheet' : 'outreach_sheets', $id ? ['id' => $id] : []); }
        $into = $id ? 0 : (int)post('into'); $was = isset(sheet_empties()[$into]) ? sheet($into) : null; // a file for a sheet that was waiting for one
        [$to, $n] = $was ? sheet_save($into, $was['title'], post('sub', 250) ?: $was['sub'], sheet_clean($raw), -1) : sheet_save($id, post('title', 150), post('sub', 250), sheet_clean($raw), (int)post('rev'));
        erp_log($id ? 'sheet_edited' : 'sheet_added', post('title', 150));
        flash('Saved.' . ($n ? ' ' . $n . ($n === 1 ? ' follower count was' : ' follower counts were') . ' updated from the last check.' : ''));
        redirect('outreach_sheet', ['id' => $to]);
    }
    if ($act === 'pack') { // the Circulr file with ready quote sheets
        $in = json_decode((string)($_POST['data'] ?? ''), true); $n = 0; $skip = [];
        $wait = array_flip(array_map('mb_strtolower', sheet_empties()));
        $have = array_map(function ($x) { return mb_strtolower($x['title']); }, sheet_rows_all());
        db()->beginTransaction();
        foreach (array_slice(is_array($in) && ($in['type'] ?? '') === 'circulr-quote-sheets' && is_array($in['sheets'] ?? null) ? $in['sheets'] : [], 0, 20) as $x) {
            $t = is_array($x) ? clean_text($x['title'] ?? '', 150) : '';
            if ($t === '') continue;
            if (isset($wait[mb_strtolower($t)])) { sheet_save($wait[mb_strtolower($t)], $t, clean_text($x['sub'] ?? '', 250), sheet_clean($x), -1); $n++; continue; }
            if (in_array(mb_strtolower($t), $have, true)) { $skip[] = $t; continue; }
            sheet_save(0, $t, clean_text($x['sub'] ?? '', 250), sheet_clean($x)); $n++;
        }
        db()->commit();
        flash($n || $skip ? ($n ? 'Added ' . $n . ($n === 1 ? ' quote sheet.' : ' quote sheets.') : '') . ($skip ? ' Already here, so left as they are: ' . implode(', ', $skip) . '.' : '') : 'No quote sheets were found in that file.', $n ? 'ok' : 'warn');
        redirect('outreach_sheets');
    }
    if ($s && $act === 'pick') { // only the artists ticked for one client
        $rows = json_decode((string)($_POST['rows'] ?? ''), true);
        if ((int)post('rev') !== (int)$s['rev']) { flash('This sheet was changed after you opened it. Please choose the artists again.', 'warn'); redirect('outreach_sheet', ['id' => $id]); }
        db()->beginTransaction();
        $to = sheet_pick($s, is_array($rows) ? $rows : [], post('title', 150));
        db()->commit();
        if (!$to) { flash('Choose at least one artist first.', 'warn'); redirect('outreach_sheet', ['id' => $id]); }
        erp_log('sheet_picked', post('title', 150));
        flash('The client’s sheet is saved and its link is ready to send. “' . $s['title'] . '” hasn’t changed.');
        redirect('outreach_sheet', ['id' => $to]);
    }
    if ($s && $act === 'copy') {
        [$to] = sheet_save(0, mb_substr($s['title'], 0, 140) . ' (copy)', $s['sub'], $s['data']);
        q('UPDATE outreach_sheets SET parent = ? WHERE id = ?', [$s['parent'], $to]);
        flash('This is the copy. The original hasn’t changed.');
        redirect('outreach_sheet', ['id' => $to, 'edit' => 1]);
    }
    if ($s && $act === 'share') {
        q('UPDATE outreach_sheets SET token = ? WHERE id = ?', [$s['token'] === '' ? bin2hex(random_bytes(16)) : '', $id]);
        flash($s['token'] === '' ? 'The share link is on. Anyone you send it to can see this sheet, with its prices, but can’t change it.' : 'The share link is off. The old link no longer opens.');
    }
    if ($s && $act === 'delete') {
        unset($s['data']); $raw = q('SELECT * FROM outreach_sheets WHERE id = ?', [$id])->fetch();
        db()->beginTransaction();
        bin_put('or_sheet', $raw['title'], $raw['sub'], ['sheet' => ['token' => ''] + $raw]);
        q('DELETE FROM outreach_sheets WHERE id = ?', [$id]);
        db()->commit();
        flash('Moved to the Bin. You can restore it ' . (erp_app() ? 'in the ERP ' : '') . 'for ' . BIN_DAYS . ' days.');
        redirect('outreach_sheets');
    }
    redirect('outreach_sheet', $id ? ['id' => $id] : ['new' => 1]);
}
$css = '<link rel="stylesheet" href="/erp/assets/sheets.css?v=' . ERP_ASSET_VER . '">';

if ($s && empty($_GET['edit'])) { // ---------- see and share ----------
    $share = sheet_share($s); $who = sheet_people(); $i = sheet_name_col($s['data']); $lost = [];
    foreach ($s['data']['cols'] as [$t]) if ($t === 'ig' || $t === 'yt') foreach ($s['data']['rows'] as $r) if (strpos(count_key($r['l']), $t . ':') !== 0 && ($who[or_key($r['c'][$i])][$t] ?? '') === '') $lost[$r['c'][$i]] = $r['c'][$i];
    page_start($s['title'], 'outreach');
    echo $css . head_row(($s['parent'] ? 'CLIENT SHEET · ' : 'QUOTE SHEET · ') . count($s['data']['rows']) . (count($s['data']['rows']) === 1 ? ' ARTIST' : ' ARTISTS'), $s['title'], btn(url('outreach_sheets'), 'All quote sheets') . btn(url('outreach_sheet', ['id' => $id, 'edit' => 1]), 'Edit') . ($s['data']['rows'] ? '<button class="btn pri" type="button" data-qs-pdf>Download PDF</button><button class="btn" type="button" data-qs-send hidden>Send PDF</button>' : ''));
    if (!$s['data']['rows']) { echo '<section class="card stack"><h2>No quotes yet</h2><p>Upload your file or type the prices in. Until then, artists’ pages show N/A for this sheet.</p><div class="row-actions">' . btn(url('outreach_sheet', ['new' => 'file', 'into' => $id]), 'Upload a file', true) . btn(url('outreach_sheet', ['id' => $id, 'edit' => 1]), 'Type them in') . '</div></section>'; page_end(['sheets.js']); return; }
    if ($lost) echo '<p class="flash info">No follower updates for ' . h(implode(', ', array_slice($lost, 0, 8)) . (count($lost) > 8 ? ' and ' . (count($lost) - 8) . ' more' : '')) . '. Click Edit and add their Instagram or YouTube link under the name.</p>'; ?>
<section class="card stack"><h2>Share</h2>
<?php if ($share !== ''): ?><p>Anyone with this link can see the sheet and download it, but not change it. It always shows your latest version.</p>
<div class="qs-share"><input readonly value="<?= h($share) ?>" aria-label="Share link" data-qs-link><button class="btn" type="button" data-qs-copy>Copy link</button><button class="btn" type="button" data-qs-sharelink hidden>Share link</button><a class="btn" href="<?= h('https://wa.me/?text=' . rawurlencode($s['title'] . ' by Circulr Entertainment: ' . $share)) ?>" target="_blank" rel="noopener">Send on WhatsApp</a></div><?php else: ?><p>Send the PDF, or turn on a link that shows this sheet to anyone you give it to.</p><?php endif; ?>
<div class="row-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="share"><button class="btn<?= $share === '' ? ' pri' : '' ?>" type="submit"><?= $share === '' ? 'Turn on share link' : 'Turn off this link' ?></button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="copy"><button class="btn" type="submit">Make a copy</button></form>
<form method="post" data-confirm="Move this quote sheet to the Bin?<?= $share !== '' ? ' Its share link stops working.' : '' ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete</button></form></div></section>
<section class="card stack" data-qs-pick><div class="qs-bar"><h2>Only some artists</h2><button class="btn" type="button" data-pick-on aria-expanded="false">Choose artists</button></div>
<p data-pick-say>Pick the artists a client asked for, then download a PDF or make a link with only them.</p>
<div class="stack" data-pick-box hidden><div class="fields"><label>Title for this client<input maxlength="150" value="<?= h($s['title']) ?>" data-pick-title></label><label>Find an artist<input type="search" placeholder="Type a name" data-pick-find autocomplete="off"></label></div>
<div class="row-actions"><button class="btn sm" type="button" data-pick-all>Select all</button><button class="btn sm" type="button" data-pick-none>Deselect all</button><label class="inline"><input type="checkbox" data-pick-only> Show only the chosen ones</label></div></div></section>
<section class="card" data-qs="<?= h(sheet_json($s)) ?>"><?= sheet_html($s) ?></section>
<form method="post" class="qs-pickbar" data-pick-bar hidden><?= csrf_field() ?><input type="hidden" name="act" value="pick"><input type="hidden" name="rev" value="<?= (int)$s['rev'] ?>"><input type="hidden" name="rows"><input type="hidden" name="title"><b role="status" data-pick-n>0 chosen</b><button class="btn pri" type="button" data-pick-pdf>Download PDF</button><button class="btn" type="button" data-pick-send hidden>Send PDF</button><button class="btn" type="submit">Make client link</button></form>
<?php
    page_end(['sheets.js']);
    return;
}

// ---------- make or change ----------
$file = !$s && ($_GET['new'] ?? '') === 'file';
$d = $s ? $s['data'] : sheet_clean(['terms' => SHEET_TERMS]);
page_start($s ? 'Edit ' . $s['title'] : 'New quote sheet', 'outreach');
echo $css . head_row('QUOTE SHEET', $s ? 'Edit ' . $s['title'] : ($file ? 'Upload a quote sheet' : 'New quote sheet'), btn($s ? url('outreach_sheet', ['id' => $id]) : url('outreach_sheets'), $s ? 'Back without saving' : 'All quote sheets'));
if ($file): ?>
<section class="card stack" data-qs-up><p>Choose a quote sheet in any layout. It’s read here, put into the Circulr design, and shown below for you to check. Nothing is saved until you click Save.</p>
<label class="drop" data-drop><span class="btn pri">Choose a file</span><span>or drop it here. PDF, JPG, PNG, Excel or CSV.</span><input type="file" class="sr" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png,.xlsx,.xls,.csv,text/csv,.json,application/json" data-qs-file></label>
<p role="status" data-qs-say></p><div data-qs-orig></div></section>
<form method="post" action="<?= h(url('outreach_sheet', ['new' => 1])) ?>" hidden data-qs-pack><?= csrf_field() ?><input type="hidden" name="act" value="pack"><input type="hidden" name="data"></form>
<?php endif; ?>
<form method="post" class="stack" data-qs-form<?= $file ? ' hidden' : '' ?>><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="data" value="<?= h(json_encode($d, JSON_UNESCAPED_UNICODE)) ?>"><input type="hidden" name="rev" value="<?= (int)($s['rev'] ?? 0) ?>">
<?php if ($file && ($empty = sheet_empties())): $into = get_int('into'); ?><section class="card fields"><label>Save it as<select name="into"><option value="0">A new quote sheet</option><?php foreach ($empty as $k => $t) echo '<option value="' . $k . '"' . ($k === $into ? ' selected' : '') . '>' . h($t) . '</option>'; ?></select></label><p class="hint">If you pick one of your empty sheets, it’s filled in and keeps its own title.</p></section><?php endif; ?>
<section class="card fields"><label>Title<input name="title" maxlength="150" required value="<?= h($s['title'] ?? '') ?>" placeholder="Corporate Show Quote Sheet"></label><label>Line under the title<input name="sub" maxlength="250" value="<?= h($s['sub'] ?? '') ?>" placeholder="For an indoor, non-ticketed show up to 700 people."></label></section>
<section class="card stack"><div class="qs-bar"><h2>Artists</h2><label class="inline">Sort by<select data-qs-sort><option value="">Choose…</option></select></label><button class="btn sm qs-heads" type="button" data-qs-heads aria-expanded="false">Edit headings</button><button class="btn sm" type="button" data-qs-col>+ Add a column</button></div>
<label class="sr" for="qs-find">Find an artist</label><input type="search" id="qs-find" placeholder="Find an artist" autocomplete="off" data-qs-find>
<p class="hint">Type an artist’s name and their link, followers and city fill in if they’re in the ERP. A link under the name makes the name clickable and keeps the followers up to date.</p>
<div class="qs-edit" tabindex="0" role="region" aria-label="Artists and quotes"><table data-qs-table></table></div><div><button class="btn" type="button" data-qs-row>+ Add an artist</button></div></section>
<section class="card stack"><label>Please note (one point on each line)<textarea rows="9" data-qs-terms><?= h(implode("\n", $d['terms'])) ?></textarea></label></section>
<div class="qs-save"><button class="btn pri" type="submit">Save</button><span data-qs-dirty hidden>You have changes that aren’t saved.</span></div>
<datalist id="qs-names"></datalist></form>
<script type="application/json" id="qs-data"><?= json_encode(['types' => SHEET_TYPES, 'artists' => sheet_artists()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php
page_end($file ? ['import.js', 'sheets.js'] : ['sheets.js']);
