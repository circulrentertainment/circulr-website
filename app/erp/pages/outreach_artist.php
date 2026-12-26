<?php
// The facts about one artist that go into the emails, and the brand categories that suit them. Owner only.
$id = get_int('id');
$a = $id ? or_artist($id) : null;
if ($id && !$a) { flash('That artist isn’t in Outreach.', 'warn'); redirect('outreach_artists'); }
$F = ['name' => ['Full name', 120], 'first_name' => ['First name', 60], 'act' => ['What they do, such as stand-up comedian', 80],
    'instagram' => ['Instagram, such as 50k+ followers', 80], 'ig_url' => ['Instagram link', 250], 'youtube' => ['YouTube, such as 100k+ subscribers', 80], 'yt_url' => ['YouTube link', 250],
    'fit' => ['Why brands should work with them (a full sentence). {category} becomes the brand’s category', 500], 'audience' => ['Their audience (a full sentence, optional)', 500], 'past' => ['Past brand work, one brand on each line, then a colon and the brand categories it suits', 1000],
    'wont_do' => ['Won’t do (use commas), such as Alcohol, Tobacco, Betting', 250], 'note' => ['Private note. Never put in an email', 1000]];
$v = $a ?: array_fill_keys(array_keys($F), '') + ['gender' => '', 'cats' => '', 'is_exclusive' => 0, 'gmail_labels' => 0];
$cats = or_brands((string)$v['cats']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'delete' && $a) {
        or_bin('or_artist', $a);
        flash($a['name'] . ' is in the Bin for 30 days. Their outreach history is kept.');
        redirect('outreach_artists');
    }
    foreach ($F as $k => $x) $v[$k] = $k === 'past' ? or_past_text(or_past_list(post($k, $x[1]))) : ($k === 'note' ? post($k, $x[1]) : preg_replace('/\s+/u', ' ', post($k, $x[1])));
    $v['is_exclusive'] = isset($_POST['is_exclusive']) ? 1 : 0;
    $v['gmail_labels'] = isset($_POST['gmail_labels']) ? 1 : 0;
    $v['gender'] = isset(OR_GENDERS[post('gender')]) ? post('gender') : '';
    $cats = array_values(array_intersect(or_all_cats(), array_filter((array)($_POST['cats'] ?? []), 'is_string')));
    if ($v['name'] === '' || $v['first_name'] === '' || $v['act'] === '') $err = 'Fill in the name, first name and what they do.';
    foreach (['ig_url', 'yt_url'] as $k) if ($v[$k] !== '' && !or_url($v[$k])) $err = 'Links must start with https://';
    if (array_diff(or_unknown($v['fit']), ['category']) || preg_match('/\{(?!category\})/', $v['fit'] . $v['audience'] . $v['past'])) $err = 'Only {category} works in brackets here, and only in the “why brands should” sentence.';
    if (q('SELECT COUNT(*) FROM outreach_artists WHERE name = ? AND id <> ?', [$v['name'], $id])->fetchColumn()) $err = $v['name'] . ' is already here.';
    if (!$err) {
        [, $she, $her] = OR_GENDERS[$v['gender']] ?? OR_GENDERS['other'];
        $o = ['gender' => $v['gender'], 'she' => $she, 'her' => $her, 'cats' => implode(', ', $cats), 'is_exclusive' => $v['is_exclusive'], 'gmail_labels' => $v['gmail_labels']];
        foreach ($F as $k => $x) $o[$k] = $v[$k];
        if ($a) {
            q('UPDATE outreach_artists SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($o))) . ' WHERE id = ?', array_merge(array_values($o), [$id]));
            q('UPDATE outreach_contacts SET artist_name = ? WHERE artist_id = ?', [$v['name'], $id]);
        } else q('INSERT INTO outreach_artists (' . implode(', ', array_keys($o)) . ') VALUES (' . implode(', ', array_fill(0, count($o), '?')) . ')', array_values($o));
        [$bare, $odd] = or_past_check($v['past']);
        flash($v['name'] . ' is saved.' . ($bare ? ' Never mentioned in emails until you add categories: ' . implode(', ', $bare) . '.' : '') . ($odd ? ' Not on your category list, so never matched: ' . implode(', ', $odd) . '.' : ''), $bare || $odd ? 'warn' : 'ok');
        redirect('outreach_artists');
    }
}
$in = function (string $k) use ($F, $v): string {
    [$l, $n] = $F[$k];
    return '<label' . ($n >= 500 ? ' class="span2"' : '') . '>' . h($l) . ($n >= 500 ? '<textarea name="' . $k . '" rows="3" maxlength="' . $n . '">' . h($k === 'past' ? or_past_text(or_past_list($v[$k]), "\n") : $v[$k]) . '</textarea>' : '<input name="' . $k . '" value="' . h($v[$k]) . '" maxlength="' . $n . '"' . (in_array($k, ['name', 'first_name', 'act'], true) ? ' required' : '') . '>') . '</label>';
};
page_start($a ? $a['name'] : 'Add an artist', 'outreach');
echo head_row('ARTISTS', $a ? $a['name'] : 'Add an artist', btn(url('outreach_artists'), 'Back to artists')) . ($a ? pf_tabs($a, 'edit') : '');
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if ($a && ($quotes = sheet_quotes($a['name']))): ?>
<section class="aq"><h2>Artist quotes</h2><div class="aq-g"><?php foreach ($quotes as [$qid, $qt, $wait, $qp]): ?><div class="aq-s<?= count($qp) > 1 ? ' many' : '' ?>"><div class="aq-t"><h3><?= h($qt) ?></h3><a href="<?= h(url('outreach_sheet', $wait ? ['new' => 'file', 'into' => $qid] : ['id' => $qid])) ?>" aria-label="<?= h(($wait ? 'Upload: ' : 'Open sheet: ') . $qt) ?>"><?= $wait ? 'Upload' : 'Open sheet' ?></a></div>
<dl><?php foreach ($qp as [$l, $x]): ?><div<?= $x === '' ? ' class="na"' : '' ?>><dt><?= h($l) ?></dt><dd><?= $x === '' ? 'N/A' : h($x) ?></dd></div><?php endforeach; ?></dl></div><?php endforeach; ?></div></section>
<?php endif; ?>
<form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="save">
<section class="card stack"><h2>About</h2><div class="fields"><?= $in('name') . $in('first_name') . $in('act') ?>
<label>Gender (sets she, he or they in the emails)<select name="gender"><option value="">Not set</option><?php foreach (OR_GENDERS as $k => $x) echo '<option value="' . $k . '"' . ($v['gender'] === $k ? ' selected' : '') . '>' . h($x[0] . ' (' . $x[1] . ')') . '</option>'; ?></select></label></div><label class="check"><input type="checkbox" name="is_exclusive" value="1"<?= $v['is_exclusive'] ? ' checked' : '' ?>> Exclusive: emails say you exclusively manage them</label><label class="check"><input type="checkbox" name="gmail_labels" value="1"<?= $v['gmail_labels'] ? ' checked' : '' ?>> Gmail labels: file their emails under artist, brand category and brand</label></section>
<section class="card stack" data-chips><h2>Suitable brand categories</h2><p class="hint">Tick the ones that suit this artist. They come up first in Start Outreach.</p>
<div class="or-row"><input type="search" data-chipfind placeholder="Search categories" aria-label="Search categories"><button class="linkish" type="button" data-chipall>Select all shown</button><button class="linkish" type="button" data-chipnone>Deselect all</button><span class="hint" data-chipn></span></div>
<div class="or-chips" role="group" aria-label="Brand categories"><?php foreach (or_all_cats() as $c) echo '<label class="or-chip"><input type="checkbox" name="cats[]" value="' . h($c) . '"' . (in_array($c, $cats, true) ? ' checked' : '') . '><span>' . h($c) . '</span></label>'; ?></div>
<div class="fields"><?= $in('wont_do') ?></div><p class="hint">Any brand or category that contains one of these words is never emailed for this artist.</p></section>
<section class="card stack"><h2>Followers</h2><div class="fields"><?= $in('instagram') . $in('ig_url') . $in('youtube') . $in('yt_url') ?></div></section>
<section class="card stack"><h2>For the emails</h2><div class="fields"><?= $in('fit') . $in('audience') . $in('past') . $in('note') ?></div><p class="hint">Past work example: <b>Blinkit: Quick commerce &amp; e-commerce, Food</b>. An email mentions a past brand only when it goes to a brand in one of those categories, and never to that same brand. To use your own words, start the line with He, She or They.</p></section>
<div class="row-actions"><button class="btn pri" type="submit">Save</button><?= btn(url('outreach_artists'), 'Cancel') ?></div></form>
<?php if ($a): ?><form method="post" data-confirm="<?= h('Move ' . $a['name'] . ' to the Bin? You can restore them for 30 days.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn sm danger" type="submit">Delete this artist</button></form><?php endif;
page_end(['outreach.js']);
