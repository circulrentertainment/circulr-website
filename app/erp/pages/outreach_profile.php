<?php
// Sets up an artist's one-page profile: photo, numbers, videos and which past brands to show. Owner only.
$a = or_artist(get_int('id'));
if (!$a) { flash('That artist isn’t in Outreach.', 'warn'); redirect('outreach_artists'); }
$id = (int)$a['id'];
$past = or_past_list((string)$a['past']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $line = function (string $k, int $n): string { return trim(preg_replace('/\s+/u', ' ', post($k, $n))); };
    $num = function (string $k, int $lo, int $hi, int $d): int { $v = post($k, 6); return is_numeric($v) ? max($lo, min($hi, (int)round((float)$v))) : $d; };
    $p = ['x' => $num('x', 0, 100, 50), 'y' => $num('y', 0, 100, 0), 'z' => $num('z', 100, 250, 100), 'say' => $line('say', 260), 'aud' => $line('aud', 300), 'yt' => $line('yt', 40), 'yu' => $line('yu', 250), 'sn' => $line('sn', 10), 'sl' => $line('sl', 60), 'v' => [], 'past' => []];
    if ($p['say'] === trim(pf_say($a))) $p['say'] = ''; // left as it was, so it keeps following the artist's details
    if ($p['aud'] === trim((string)$a['audience'])) $p['aud'] = '';
    foreach ([1, 2, 3] as $i) if (($t = $line('vt' . $i, 60)) !== '') $p['v'][] = [$t, trim(preg_replace('/\s*views?$/i', '', $line('vn' . $i, 14)))];
    $p['past'] = array_values(array_intersect(array_column($past, 0), array_map('clean_text', array_filter((array)($_POST['past'] ?? []), 'is_string'))));
    if ($p['yu'] !== '' && !or_url($p['yu'])) $err = 'The YouTube link should start with https://.';
    elseif (($p['sn'] === '') !== ($p['sl'] === '')) $err = 'Fill in both the third number and what it counts, or leave both empty.';
    if (!$err) $err = doc_upload_error('photo', false);
    $tmp = $_FILES['photo']['tmp_name'] ?? '';
    $new = $tmp !== '' && is_uploaded_file($tmp);
    if (!$err && $new && cert_type($tmp) === 'pdf') $err = 'That PDF couldn’t be turned into a picture here. Try the photo as a JPG or PNG.';
    $a['pf'] = json_encode($p, JSON_UNESCAPED_UNICODE);
    if (!$err) {
        // A new photo gets a new name. The one before it is kept in the private folder.
        if ($new) $a['photo'] = doc_store('photo', 'artist-photos', 'a' . $id . '-' . bin2hex(random_bytes(6)));
        q('UPDATE outreach_artists SET pf = ?, photo = ? WHERE id = ?', [$a['pf'], $a['photo'], $id]);
        flash('Saved. This is how the page looks now.');
        redirect('outreach_profile', ['id' => $id]);
    }
}
$p = pf_data($a);
$img = pf_photo_url($a);
$file = $a['name'] . ' - Circulr Entertainment';
$cats = [];
foreach ($past as $x) foreach ($x[1] as $c) $cats[$c] = $c;
natcasesort($cats);
page_start($a['name'] . ' profile', 'outreach');
echo '<link rel="stylesheet" href="/erp/assets/profile.css?v=' . ERP_ASSET_VER . '">';
echo head_row('OUTREACH · ARTIST PROFILE', $a['name'], btn(url('outreach_artists'), 'Back to artists') . btn(url('outreach_artist', ['id' => $id]), 'Edit artist details'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>'; else echo pf_keep_box($a); ?>
<div class="pf-edit"><form method="post" enctype="multipart/form-data" class="stack" data-pf-form><?= csrf_field() ?>
<section class="card stack"><h2>Photo</h2>
<label>Photo (JPG, PNG or PDF), at least 1,500 pixels wide if you can<input type="file" name="photo" accept="image/jpeg,.jpg,.jpeg,image/png,.png,application/pdf,.pdf"></label>
<p class="hint" data-pf-note><?= $img === '' ? '<b>No photo yet.</b> Add one to make the PDF.' : (pf_photo_file($a) === '' ? 'Using the photo from your website. Upload a larger one for a sharper page.' : 'Photo saved. Choose another file to replace it.') ?></p>
<div class="fields"><label>Move up or down<input type="range" name="y" min="0" max="100" value="<?= $p['y'] ?>"></label><label>Move left or right<input type="range" name="x" min="0" max="100" value="<?= $p['x'] ?>"></label><label>Zoom<input type="range" name="z" min="100" max="250" value="<?= $p['z'] ?>"></label></div></section>
<section class="card stack"><h2>Words</h2><div class="fields">
<label class="span2">Main sentence<textarea name="say" rows="3" maxlength="260"><?= h($p['say'] !== '' ? $p['say'] : pf_say($a)) ?></textarea></label>
<label class="span2">Second sentence (optional)<textarea name="aud" rows="2" maxlength="300"><?= h($p['aud'] !== '' ? $p['aud'] : (string)$a['audience']) ?></textarea></label></div></section>
<section class="card stack"><h2>Numbers</h2><p class="hint">The Instagram count comes from <a href="<?= h(url('outreach_artist', ['id' => $id])) ?>">the artist’s details</a>. So does the YouTube one, unless you fill it in here. What you type here shows only on this page, not in emails.</p><div class="fields">
<label>YouTube subscribers, such as 134k+<input name="yt" maxlength="40" value="<?= h($p['yt']) ?>" placeholder="<?= h((string)$a['youtube']) ?>"></label><label>YouTube link<input name="yu" type="url" maxlength="250" value="<?= h($p['yu']) ?>" placeholder="<?= h((string)$a['yt_url']) ?>"></label>
<label>Third number, such as 6.2M<input name="sn" maxlength="10" value="<?= h($p['sn']) ?>"></label><label>What it counts, such as views on their top video<input name="sl" maxlength="60" value="<?= h($p['sl']) ?>"></label></div></section>
<section class="card stack"><h2>Top videos</h2><p class="hint">Up to three. Leave them empty to hide this part.</p><div class="fields"><?php foreach ([0, 1, 2] as $i): ?>
<label>Video <?= $i + 1 ?><input name="vt<?= $i + 1 ?>" maxlength="60" value="<?= h($p['v'][$i][0] ?? '') ?>"></label><label>Views, such as 5.6M<input name="vn<?= $i + 1 ?>" maxlength="14" value="<?= h($p['v'][$i][1] ?? '') ?>"></label><?php endforeach; ?></div></section>
<section class="card stack"><h2>Past work to show</h2><?php if (!$past): ?><p class="hint">None saved for this artist. Add it under <a href="<?= h(url('outreach_artist', ['id' => $id])) ?>">Edit artist details</a>.</p><?php else: ?>
<p class="hint">These show only in the PDF you download. The one that goes with outreach emails never names past brands. Tick only brands in the same or a similar category as the brand you’re sending it to.</p>
<?php if ($cats): ?><label>Sending to a brand in<select data-pf-cat><option value="">Choose a category to tick its brands</option><?php foreach ($cats as $c) echo '<option>' . h($c) . '</option>'; ?></select></label><?php endif; ?>
<div class="pf-past"><?php foreach ($past as [$n, $cs]) echo '<label class="inline"><input type="checkbox" name="past[]" value="' . h($n) . '" data-cats="' . h(implode('|', $cs)) . '"' . (in_array($n, $p['past'], true) ? ' checked' : '') . '><span>' . h($n) . ($cs ? ' <span class="small muted">' . h(implode(', ', $cs)) . '</span>' : '') . '</span></label>'; ?></div><?php endif; ?></section>
<div class="row-actions"><button class="btn pri" type="submit">Save</button><?= btn(url('outreach_artists'), 'Cancel') ?></div>
</form>
<aside class="pf-side"><?php if ($img !== '' && $err === ''): ?><button class="btn pri" type="button" data-pf-down="<?= h($file) ?>" data-html="<?= h(pf_poster($a)) ?>">Download the PDF</button><?php endif; ?><p class="hint">Preview. Photo changes show straight away, the rest when you save.</p><div class="pf-prev"><?= pf_poster($a) ?></div><p class="hint bad" data-pf-long hidden>There’s too much text to fit. Shorten a sentence or show fewer brands.</p></aside></div>
<?php
page_end(['profile.js']);
