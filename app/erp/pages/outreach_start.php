<?php
// Start Outreach: choose an artist, tick brands, check the emails, send. Owner only.
$P = $_SERVER['REQUEST_METHOD'] === 'POST';
$act = $P ? post('act') : '';
$artists = q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll();
$a = or_artist($P ? (int)post('artist') : get_int('a'));
$cat = post('cat', 60);
$pick = [];
foreach (explode(',', post('sel', 40000)) as $x) if (preg_match('/^(\d+):(\d+)$/', trim($x), $m)) $pick[(int)$m[1]] = (int)$m[2];
$pick = array_slice($pick, 0, 1000, true);
$again = array_map('intval', array_filter((array)($_POST['again'] ?? []), 'is_scalar'));
$subject = $P && isset($_POST['subject']) ? post('subject', 250) : or_get('subject');
$intro = $P && isset($_POST['intro']) ? str_replace("\r\n", "\n", post('intro', 5000)) : or_get('intro');
// A running A/B test sets the wording, unless this send is left out of it
$ab = $P && ($act === 'review' || $act === 'send' || $act === 'choose') && $a ? ab_running() : null;
if ($ab && ($ab['artist_id'] && (int)$ab['artist_id'] !== (int)$a['id'])) $ab = null;
if ($ab && min(ab_stand($ab)['A']['sent'], ab_stand($ab)['B']['sent']) >= (int)$ab['per_side']) $ab = null; // every brand it needs has been emailed
$abOut = post('ab') === '0';
if ($ab && !$abOut) { $subject = $ab['subject_a']; $intro = $ab['intro_a']; }
$edits = $P ? ab_edits(is_string($_POST['edits'] ?? null) ? substr($_POST['edits'], 0, 4000000) : '') : [];
$err = '';
$plan = null;
if ($P && !$a) { flash('Choose the artist first.', 'warn'); redirect('outreach_start'); }
if ($act === 'review' || $act === 'send') {
    $bad = or_unknown($subject . $intro);
    if (!$pick) $err = 'Select at least one brand.';
    elseif (or_get('intro') === '') $err = 'Write the first email in Settings first.';
    elseif ($subject === '' || $intro === '') $err = 'The subject and email can’t be empty.';
    elseif ($bad) $err = '{' . $bad[0] . '} isn’t a field, so it would be sent as typed. Take it out or use one from the list.';
    elseif (or_overclaims($intro, $a)) $err = 'This says you exclusively manage ' . $a['name'] . ', who isn’t marked as exclusive. Change the wording, or tick “Exclusive” on the artist.';
    elseif ($ab && !$abOut && or_overclaims($ab['intro_b'] . $ab['subject_b'], $a)) $err = 'Version B of the test says you exclusively manage ' . $a['name'] . ', who isn’t marked as exclusive. Leave this send out of the test, or tick “Exclusive” on the artist.';
    elseif (strpos($intro, '{manage}') !== false && or_get(empty($a['is_exclusive']) ? 'line_other' : 'line_excl') === '') $err = 'Fill in the exclusive and non-exclusive lines in Settings first.';
    if ($pick) {
        $plan = or_plan($a, $pick, $again, $cat, $subject, $intro);
        if ($ab && !$abOut) $plan['emails'] = ab_split($ab, $a, $plan['emails']);
        $plan['emails'] = ab_put_edits($plan['emails'], $edits, $ab);
    }
    if ($act === 'send' && $err === '') {
        // Only what was on the screen. Anything contacted in the meantime (a double click, another tab) is asked about again.
        if (!hash_equals(ab_sign($plan['emails']), post('sign'))) $err = 'Something changed since you opened this page. Please check the list again before sending.';
        elseif (!$plan['emails']) $err = 'There’s nothing to send.';
        elseif ($no = array_values(array_filter(array_map(function ($e) use ($a) { $w = empty($e['edited']) ? '' : or_problem($e, $a); return $w !== '' ? $e['brands'] . ': ' . $w : ''; }, $plan['emails']), 'strlen'))) $err = $no[0];
        else {
            $n = or_send($a, $plan['emails'], $subject, $intro);
            flash($n . ($n === 1 ? ' email' : ' emails') . ' about ' . $a['name'] . ' ' . ($n === 1 ? 'is' : 'are') . ' on the way. ' . (or_live() ? 'You can follow them below.' : 'This is a test, so ' . ($n === 1 ? 'it comes' : 'they come') . ' only to ' . or_get('inbox') . '.'));
            redirect('outreach');
        }
    }
}
$keep = function (array $more = []) use ($a, $cat, $pick, $subject, $intro, $abOut): string {
    $o = csrf_field();
    foreach ($more + ['artist' => $a['id'], 'cat' => $cat, 'sel' => implode(',', array_map(function ($b, $p) { return $b . ':' . $p; }, array_keys($pick), $pick)), 'subject' => $subject, 'intro' => $intro, 'ab' => $abOut ? '0' : null] as $k => $x) if ($x !== null) $o .= '<input type="hidden" name="' . $k . '" value="' . h((string)$x) . '">';
    return $o;
};
page_start('Start Outreach', 'outreach');

// ---------- step 3: check and send ----------
if ($plan && ($plan['emails'] || $plan['repeat'])):
    $E = $plan['emails']; $n = count($E); $left = array_filter($plan['repeat'], function ($k) use ($again) { return !in_array($k, $again, true); }, ARRAY_FILTER_USE_KEY);
    echo head_row('START OUTREACH · CHECK AND SEND', $a['name'], '<form method="post">' . $keep(['act' => 'choose']) . '<button class="btn" type="submit">Back to brands</button></form>');
    if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<form method="post" class="stack" id="orsend"><?= $keep(['subject' => null, 'intro' => null, 'ab' => null]) ?><input type="hidden" name="sign" value="<?= ab_sign($E) ?>"><input type="hidden" name="edits" value="<?= h($edits ? json_encode($edits, JSON_UNESCAPED_UNICODE) : '') ?>" data-oredits>
<?php if ($ab): $N = array_count_values(array_column($E, 'ab_side')) + ['A' => 0, 'B' => 0]; ?><section class="card ab-on"><div><b><?= h(AB_KINDS[$ab['kind']][0]) ?> test is on</b><p class="hint"><?= $abOut ? 'This send is left out. It uses your usual wording and isn’t counted.' : (array_sum($N) ? 'These brands were split by chance, evenly within each category.' . (array_sum($N) < $n ? ' ' . ($n - array_sum($N)) . ' go out as usual, because the test has enough brands or a contact is shared.' : '') : 'None of these are in it. They go out as usual.') . (or_live() ? '' : ' Test Mode is on, so this isn’t counted.') ?></p></div>
<?php if (!$abOut) foreach (['A', 'B'] as $s) echo '<div class="ab-h">' . ab_badge($s) . ' ' . $N[$s] . ($N[$s] === 1 ? ' brand' : ' brands') . '</div>'; ?><input type="hidden" name="ab" value="<?= $abOut ? '0' : '1' ?>"><button class="linkbtn" type="submit" name="act" value="review" data-abflip><?= $abOut ? 'Put this send in the test' : 'Leave this send out of the test' ?></button></section><?php endif; ?>
<?php if ($plan['repeat']): ?><section class="card warn-card stack" role="alert"><h2>Already contacted this brand for this artist</h2><p><?= $left ? 'These are left out unless you tick them.' : 'You chose to email these again.' ?></p>
<div class="or-chips"><?php foreach ($plan['repeat'] as $id => $x) echo '<label class="or-chip"><input type="checkbox" name="again[]" value="' . (int)$id . '"' . (in_array($id, $again, true) ? ' checked' : '') . '><span>' . h($x['name']) . '</span><small>' . h(date('j M Y', strtotime($x['at']))) . '</small></label>'; ?></div>
<div><button class="btn sm" type="submit" name="act" value="review">Update the list</button></div></section><?php endif; ?>
<?php if ($plan['wont']): ?><div class="flash warn"><?= h('Left out, because ' . $a['first_name'] . ' won’t do them: ' . implode(', ', $plan['wont']) . '.') ?></div><?php endif; ?>
<?php if ($plan['none']): ?><div class="flash warn"><?= h('Left out, because nobody there can be emailed: ' . implode(', ', $plan['none']) . '.') ?></div><?php endif; ?>
<link rel="stylesheet" href="/erp/assets/profile.css?v=<?= ERP_ASSET_VER ?>"><?= pf_keep_box($a) ?>
<section class="card or-send"><div><b><?= $n ?> <?= $n === 1 ? 'email' : 'emails' ?></b> <?= or_live() ? 'to <b>real brands</b>, from ' . h(or_get('mailbox')) : 'in test mode, so they come only to ' . h(or_get('inbox')) ?></div>
<button class="btn pri" type="submit" name="act" value="send" data-pf-wait<?= $n ? '' : ' disabled' ?>>Send <?= $n ?> <?= $n === 1 ? 'email' : 'emails' ?></button></section>
<section class="card stack"><h2>What each brand gets</h2><p class="hint">Click one to read or edit the whole email.<?= $ab && !$abOut ? ' If you rewrite the ' . ['subject' => 'subject', 'opening' => 'opening line', 'email' => 'email'][$ab['kind']] . ', it still goes out but isn’t counted in the test.' : '' ?></p>
<div class="or-mails"><?php foreach ($E as $i => $e): $cc = or_brands($e['cc']); ?><details<?= $i === 0 ? ' open' : '' ?> data-m="<?= ab_mail_key($e) ?>"><summary><?= ($e['ab_side'] ?? '') !== '' ? ab_badge($e['ab_side']) : '' ?><b><?= h($e['brands']) ?></b><?= !empty($e['edited']) ? '<em class="chip s-part">Edited' . (($e['ab_side'] ?? '') !== '' && !$e['ab_counts'] ? ', not counted' : '') . '</em>' : '' ?><span>To <?= h($e['email']) ?><?= $cc ? ' · CC ' . h(implode(', ', $cc)) : '' ?></span></summary><div class="mailview"><p class="muted small">Subject: <b><?= h($e['subject']) ?></b></p><p><?= or_preview($e['body'], or_links($a), or_names($a)) ?></p><p class="muted small">[Your Gmail signature]</p></div><button class="btn sm" type="button" data-oredit="<?= h(json_encode([$e['subject'], $e['body']], JSON_UNESCAPED_UNICODE)) ?>">Edit this email</button><div class="or-ed" hidden></div></details><?php endforeach; ?></div></section>
<?php if (!$ab || $abOut): ?><section class="card"><details<?= $err !== '' || $subject !== or_get('subject') || $intro !== or_get('intro') ? ' open' : '' ?>><summary>Change the wording for this send only</summary><div class="stack or-pad"><label>Subject<input name="subject" value="<?= h($subject) ?>" maxlength="250"></label><label>Email<textarea name="intro" rows="12" maxlength="5000"><?= h($intro) ?></textarea></label>
<p class="hint">Words in {brackets} fill themselves in for each brand. To change the wording for good, use <a href="<?= h(url('outreach_settings')) ?>#words">Settings</a>.</p><div><button class="btn sm" type="submit" name="act" value="review">Update the emails above</button></div></div></details></section><?php endif; ?></form>
<?php page_end(['outreach.js', 'profile.js']); return; endif;

// ---------- steps 1 and 2: artist, then brands ----------
if ($plan && $err === '') $err = 'None of those can be emailed. ' . ($plan['wont'] ? $a['first_name'] . ' won’t do: ' . implode(', ', $plan['wont']) . '. ' : '') . ($plan['none'] ? 'Nobody to email at: ' . implode(', ', $plan['none']) . '.' : '');
echo head_row('OUTREACH', 'Start Outreach', btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if (!$artists) { echo '<section class="card"><p>Add an artist first. <a href="' . h(url('outreach_artists')) . '">Manage Artists</a></p></section>'; page_end(); return; }
?>
<section class="card stack"><h2><span class="or-num">1</span> Artist</h2><form method="get" class="or-one"><input type="hidden" name="p" value="outreach_start"><label><span class="sr">Artist</span><select name="a" data-autosubmit><option value="">Choose an artist</option><?php foreach ($artists as $x) echo '<option value="' . (int)$x['id'] . '"' . ($a && $a['id'] === $x['id'] ? ' selected' : '') . '>' . h($x['name']) . '</option>'; ?></select></label><noscript><button class="btn" type="submit">Next</button></noscript></form>
<?php if ($a && ($miss = or_missing($a))): ?><p class="flash warn">Not filled in for <?= h($a['name']) ?>: <?= h(or_list($miss)) ?>. The emails leave those parts out. <a href="<?= h(url('outreach_artist', ['id' => $a['id']])) ?>">Fill them in</a></p><?php endif; ?></section>
<?php if ($a):
    $people = or_reachable(); $done = or_contacted((int)$a['id']); $mine = or_brands((string)$a['cats']);
    $rows = q('SELECT * FROM outreach_brands ORDER BY name')->fetchAll(); $all = count($rows);
    $rows = array_values(array_filter($rows, function ($b) use ($people) { return isset($people[(int)$b['id']]); }));
    $count = []; $pref = 0;
    foreach ($rows as $b) { foreach (or_cats($b) ?: ['No category'] as $c) $count[$c] = ($count[$c] ?? 0) + 1; if (array_intersect(or_cats($b), $mine)) $pref++; }
    uksort($count, 'strcasecmp');
    $was = $P ? post('cat', 60) : ($pref ? '*' : ''); ?>
<section class="card stack"><h2><span class="or-num">2</span> Brands</h2>
<?php if (!$rows): ?><p>No brand has an email address yet. <a href="<?= h(url('outreach_brands')) ?>">Open the Brand &amp; Category Manager</a></p><?php else: ?>
<div class="or-find"><label>Brand category<select data-cat><option value="">All categories (<?= count($rows) ?> brands)</option><?php if ($pref) echo '<option value="*"' . ($was === '*' ? ' selected' : '') . '>' . h($a['first_name'] . '’s categories (' . $pref . ($pref === 1 ? ' brand)' : ' brands)')) . '</option>'; foreach ($count as $c => $n) echo '<option value="' . h((string)$c) . '"' . ($was === (string)$c ? ' selected' : '') . '>' . h($c . ' (' . $n . ($n === 1 ? ' brand)' : ' brands)')) . '</option>'; ?></select></label>
<label>Search<input type="search" data-find placeholder="Brand, person or email"></label></div>
<div class="or-row"><button class="btn sm" type="button" data-all>Select all</button><button class="btn sm" type="button" data-none>Deselect all</button><label class="inline"><input type="checkbox" data-only> Show only selected</label><span class="hint" data-shown></span></div>
<div class="tw or-box"><table class="t" data-orstart><thead><tr><th scope="col"><span class="sr">Select</span></th><th scope="col">Brand</th><th scope="col">Category</th><th scope="col">To</th><th scope="col">CC</th></tr></thead><tbody>
<?php foreach ($rows as $b): $id = (int)$b['id']; $l = $people[$id]; $c = or_cats($b) ?: ['No category']; $no = or_wont($a, $b['name'] . ' ' . implode(' ', $c)); $at = $done[mb_strtolower($b['name'])] ?? '';
    $name = function (array $p): string { return $p['name'] !== '' ? $p['name'] . ' (' . $p['email'] . ')' : $p['email']; };
    $now = $pick[$id] ?? 0; ?>
<tr data-c="<?= h(implode('|', $c)) ?>"<?= array_intersect($c, $mine) ? ' data-mine' : '' ?> data-s="<?= h($b['name'] . ' ' . implode(' ', array_map(function ($p) { return $p['name'] . ' ' . $p['email']; }, $l))) ?>"><td><input type="checkbox" value="<?= $id ?>" aria-label="<?= h('Select ' . $b['name']) ?>"<?= $no !== '' ? ' disabled' : (isset($pick[$id]) ? ' checked' : '') ?>></td>
<th scope="row"><?= h($b['name']) ?><?= $no !== '' ? '<br><span class="chip s-overdue">Won’t do ' . h($no) . '</span>' : ($at !== '' ? '<br><span class="chip s-part">Contacted ' . h(date('j M', strtotime($at))) . '</span>' : '') ?></th><td><?= h(implode(', ', $c)) ?></td>
<td><?php if (count($l) === 1) echo '<span data-to="' . (int)$l[0]['id'] . '">' . h($name($l[0])) . '</span>'; else { echo '<select data-to aria-label="' . h('Main person at ' . $b['name']) . '">'; foreach ($l as $p) echo '<option value="' . (int)$p['id'] . '"' . ($now === (int)$p['id'] ? ' selected' : '') . '>' . h($name($p)) . '</option>'; echo '</select>'; } ?></td>
<td class="small"><?= count($l) > 1 ? '<span data-cc>' . (count($l) - 1) . (count($l) === 2 ? ' other person' : ' other people') . '</span>' : '—' ?></td></tr>
<?php endforeach; ?></tbody></table></div><p class="empty" data-nomatch hidden>No brands match.</p>
<?php if ($all > count($rows)): ?><p class="hint"><?= ($all - count($rows) === 1 ? '1 brand isn’t' : $all - count($rows) . ' brands aren’t') . ' shown, because there’s' ?> no email address yet. <a href="<?= h(url('outreach_brands', ['w' => 'none'])) ?>">See them</a></p><?php endif; ?>
<?php endif; ?></section>
<?php if ($rows): ?><form method="post" class="or-bottom" data-orgo><?= csrf_field() ?><input type="hidden" name="act" value="review"><input type="hidden" name="artist" value="<?= (int)$a['id'] ?>"><input type="hidden" name="cat" value=""><input type="hidden" name="sel" value="">
<?php if ($P) echo '<input type="hidden" name="subject" value="' . h($subject) . '"><input type="hidden" name="intro" value="' . h($intro) . '">' . ($abOut ? '<input type="hidden" name="ab" value="0">' : ''); ?>
<span data-count role="status">No brands selected</span><button class="btn pri" type="submit">Next: check the emails</button></form><?php endif; ?>
<?php endif;
page_end(['outreach.js']);
