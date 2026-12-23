<?php
// The facts about one artist that go into the emails. Owner only.
$id = get_int('id');
$a = $id ? or_artist($id) : null;
if ($id && !$a) { flash('That artist isn’t in Outreach.', 'warn'); redirect('outreach_settings'); }
$F = ['name' => ['Full name', 120], 'first_name' => ['First name', 60], 'act' => ['What they are, such as stand-up comedian', 80], 'wont_do' => ['Won’t do (commas between), such as Alcohol, Tobacco', 250], 'instagram' => ['Instagram, such as 50K+ followers', 80], 'ig_url' => ['Instagram link', 250], 'youtube' => ['YouTube, such as 100K+ subscribers', 80], 'yt_url' => ['YouTube link', 250],
    'fit' => ['Why a good fit (full sentence). {category} becomes the brand’s category', 500], 'audience' => ['Audience (full sentence, optional)', 500], 'past' => ['Past brand work (full sentence, optional)', 500]];
$PRO = ['she' => 'her', 'he' => 'him', 'they' => 'them'];
$v = $a ?: array_fill_keys(array_keys($F), '') + ['she' => 'they'];
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($F as $k => $x) $v[$k] = preg_replace('/\s+/u', ' ', post($k, $x[1]));
    $v['she'] = isset($PRO[post('she')]) ? post('she') : 'they';
    if ($v['name'] === '' || $v['first_name'] === '' || $v['act'] === '') $err = 'Fill in the name, first name and what they are.';
    foreach (['ig_url', 'yt_url'] as $k) if ($v[$k] !== '' && !or_url($v[$k])) $err = 'Links must start with https://';
    if (array_diff(or_unknown($v['fit']), ['category']) || preg_match('/\{(?!category\})/', $v['fit'])) $err = 'Only {category} works in the “good fit” sentence.';
    if (q('SELECT COUNT(*) FROM outreach_artists WHERE name = ? AND id <> ?', [$v['name'], $id])->fetchColumn()) $err = $v['name'] . ' is already here.';
    if (!$err) {
        $o = ['she' => $v['she'], 'her' => $PRO[$v['she']]];
        foreach ($F as $k => $x) $o[$k] = $v[$k];
        if ($a) q('UPDATE outreach_artists SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($o))) . ' WHERE id = ?', array_merge(array_values($o), [$id]));
        else q('INSERT INTO outreach_artists (' . implode(', ', array_keys($o)) . ') VALUES (' . implode(', ', array_fill(0, count($o), '?')) . ')', array_values($o));
        flash('Saved.' . ($a ? ' Emails already written keep their old words: open one and choose “Write again” to update it.' : ''));
        redirect('outreach_settings');
    }
}
page_start($a ? $a['name'] : 'Add an artist', 'outreach');
echo head_row('OUTREACH', $a ? $a['name'] : 'Add an artist', btn(url('outreach_settings'), 'Back to settings'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<section class="card narrow-form"><form method="post" class="stack"><?= csrf_field() ?><div class="fields">
<?php foreach ($F as $k => [$l, $n]) echo '<label' . ($n === 500 ? ' class="span2"' : '') . '>' . h($l) . ($n === 500 ? '<textarea name="' . $k . '" rows="3" maxlength="500">' . h($v[$k]) . '</textarea>' : '<input name="' . $k . '" value="' . h($v[$k]) . '" maxlength="' . $n . '"' . (in_array($k, ['name', 'first_name', 'act'], true) ? ' required' : '') . '>') . '</label>'; ?>
<label>Pronoun<select name="she"><?php foreach ($PRO as $k => $x) echo '<option value="' . $k . '"' . ($v['she'] === $k ? ' selected' : '') . '>' . $k . ' / ' . $x . '</option>'; ?></select></label></div>
<div><button class="btn pri" type="submit">Save</button></div></form></section>
<?php
page_end();
