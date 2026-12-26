<?php
// A/B tests: the list, and starting a new one. Owner only.
$run = ab_running();
if ($run) { ab_stand($run); $run = ab_running(); } // one that has just finished makes room for the next
$new = isset($_GET['new']) && !$run;
$err = '';
$V = ['kind' => 'subject', 'subject_b' => '', 'opening_b' => '', 'subject_e' => or_get('subject'), 'intro_b' => or_get('intro'), 'per' => 200, 'artist' => 0];
$SA = or_get('subject'); $IA = str_replace("\r\n", "\n", or_get('intro'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = true;
    $V = ['kind' => isset(AB_KINDS[post('kind')]) ? post('kind') : 'subject', 'subject_b' => preg_replace('/\s+/u', ' ', post('subject_b', 250)), 'opening_b' => trim(str_replace("\r\n", "\n", post('opening_b', 2000))),
        'subject_e' => preg_replace('/\s+/u', ' ', post('subject_e', 250)), 'intro_b' => trim(str_replace("\r\n", "\n", post('intro_b', 5000))), 'per' => (int)post('per'), 'artist' => (int)post('artist')];
    $k = $V['kind']; $who = $V['artist'] ? or_artist($V['artist']) : null;
    $sb = $k === 'subject' ? $V['subject_b'] : ($k === 'email' ? $V['subject_e'] : $SA);
    $ib = $k === 'email' ? $V['intro_b'] : ($k === 'opening' && $V['opening_b'] !== '' ? ab_with_opening($IA, $V['opening_b']) : $IA);
    $bad = or_unknown($sb . $ib);
    if ($run) $err = 'A test is already running. Finish or stop it first.';
    elseif ($IA === '' || $SA === '') $err = 'Write the first email in Settings first.';
    elseif ($sb === '' || $ib === '' || ($k === 'opening' && $V['opening_b'] === '')) $err = 'Write version B first.';
    elseif (ab_part($k, $sb, $ib) === ab_part($k, $SA, $IA)) $err = 'Version B is the same as version A. Change it, so there’s something to compare.';
    elseif ($k === 'opening' && preg_match('/\n\s*\n/', $V['opening_b'])) $err = 'The opening is one paragraph. Take out the empty line.';
    elseif ($bad) $err = '{' . $bad[0] . '} isn’t a field, so it would be sent as typed. Take it out or use one from the list.';
    elseif ($V['artist'] && !$who) $err = 'That artist isn’t in Manage Artists.';
    elseif (or_overclaims($sb . "\n" . $ib, $who ?: ['is_exclusive' => 0])) $err = 'Version B says you exclusively manage the artist, which isn’t true for everyone in this test. Use {manage} instead: it says the right thing for each artist.';
    elseif (strpos($ib, '{manage}') !== false && (or_get('line_excl') === '' || or_get('line_other') === '')) $err = 'Fill in the exclusive and non-exclusive lines in Settings first.';
    elseif ($V['per'] < AB_MIN || $V['per'] > AB_MAX) $err = 'Choose between ' . AB_MIN . ' and ' . number_format(AB_MAX) . ' brands for each version.';
    else {
        q('INSERT INTO outreach_tests (kind, subject_a, intro_a, subject_b, intro_b, per_side, artist_id, artist_name, seed, started_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$k, $SA, $IA, $sb, $ib, $V['per'], $who ? $who['id'] : null, $who ? $who['name'] : '', bin2hex(random_bytes(8))]);
        $id = (int)db()->lastInsertId();
        or_log('A/B test started', null, AB_KINDS[$k][0]);
        flash('The test is on. From now on, Start Outreach splits brands between A and B.');
        redirect('outreach_test', ['id' => $id]);
    }
}
if ($new):
    $brands = count(or_reachable());
    page_start('New A/B test', 'outreach');
    echo head_row('A/B TESTS', 'New test', btn(url('outreach_tests'), 'Cancel'));
    if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
    if ($SA === '' || $IA === ''): ?><section class="card"><p>Write the first email in <a href="<?= h(url('outreach_settings')) ?>#words">Settings</a> first. That becomes version A.</p></section><?php page_end(); return; endif;
    $sample = strtr($SA, ['{artist}' => 'Sample Artist', '{artistFirst}' => 'Sample', '{brand}' => 'Sample Brand', '{first}' => 'Asha']); ?>
<form method="post" action="<?= h(url('outreach_tests', ['new' => 1])) ?>" class="stack" data-abnew><?= csrf_field() ?>
<section class="card stack"><h2>What are you testing?</h2><div class="ab-kinds" role="radiogroup" aria-label="What are you testing?"><?php foreach (AB_KINDS as $k => [$l, $d]) echo '<label class="ab-k"><input type="radio" name="kind" value="' . $k . '"' . ($V['kind'] === $k ? ' checked' : '') . '><b>' . h($l) . '</b><span>' . h($d) . '</span></label>'; ?></div></section>
<section class="card stack"><h2>The two versions</h2><div class="ab-two">
<div class="ab-v"><div class="ab-h"><?= ab_badge('A') ?> Version A <span class="chip s-draft">What you send now</span></div>
<div data-ab="subject"><p class="ab-q"><?= h($SA) ?></p><p class="hint">Reads as: <b><?= h($sample) ?></b></p></div>
<div data-ab="opening"><p class="ab-q"><?= h(ab_opening($IA)) ?></p></div>
<div data-ab="email"><p class="ab-q"><?= h($SA) ?></p><p class="ab-q pre"><?= h($IA) ?></p></div></div>
<div class="ab-v"><div class="ab-h"><?= ab_badge('B') ?> Version B</div>
<div data-ab="subject"><label>Subject<input name="subject_b" value="<?= h($V['subject_b']) ?>" maxlength="250"></label><p class="hint" data-abreads hidden>Reads as: <b></b></p></div>
<div data-ab="opening"><label>Opening line<textarea name="opening_b" rows="5" maxlength="2000"><?= h($V['opening_b']) ?></textarea></label></div>
<div data-ab="email" class="stack"><label>Subject<input name="subject_e" value="<?= h($V['subject_e']) ?>" maxlength="250"></label><label>Email<textarea name="intro_b" rows="14" maxlength="5000"><?= h($V['intro_b']) ?></textarea></label></div></div></div>
<p class="hint">Words in {brackets} fill themselves in for each brand. You can use <?= h('{' . implode('}, {', OR_FIELDS) . '}') ?>.</p></section>
<section class="card stack"><h2>How long it runs</h2><div class="fields"><label>Brands for each version<input type="number" name="per" value="<?= (int)$V['per'] ?>" min="<?= AB_MIN ?>" max="<?= AB_MAX ?>" required data-abper></label>
<label>Artists<select name="artist"><option value="0">All artists</option><?php foreach (q('SELECT id, name FROM outreach_artists ORDER BY name')->fetchAll() as $x) echo '<option value="' . (int)$x['id'] . '"' . ($V['artist'] === (int)$x['id'] ? ' selected' : '') . '>' . h($x['name']) . '</option>'; ?></select></label></div>
<p class="hint"><span data-abshows><?= (int)$V['per'] ?> each is enough to tell a 10% reply rate from a <?= ab_shows(max(1, (int)$V['per'])) ?>% one.</span> With fewer brands, only a very big difference will show.</p>
<p class="flash<?= $brands < 2 * $V['per'] ? ' warn' : ' info' ?>">You have <?= number_format($brands) ?> <?= $brands === 1 ? 'brand' : 'brands' ?> with an email address now, and each brand counts once. <?= $brands < 2 * $V['per'] ? 'The test keeps running as you add more brands.' : '' ?></p></section>
<div><button class="btn pri" type="submit">Start the test</button></div></form>
<?php page_end('outreach.js'); return; endif;

$all = q('SELECT * FROM outreach_tests ORDER BY id DESC')->fetchAll();
page_start('A/B tests', 'outreach');
echo head_row('OUTREACH', 'A/B tests', $run ? '' : btn(url('outreach_tests', ['new' => 1]), 'New test', 'pri'));
if (!$all): ?><section class="card stack"><h2>Find out which email gets more replies</h2><p>Write a second version of your subject, opening line or whole email. Half the brands get your usual one and half get the new one, chosen by chance. You see here which one brands answer more.</p><div><?= btn(url('outreach_tests', ['new' => 1]), 'Set up the first test', 'pri') ?></div></section>
<?php else: ?><section class="card flush"><div class="tw"><table class="t neat"><thead><tr><th scope="col">Test</th><th scope="col">Started</th><th scope="col" class="r">Brands emailed</th><th scope="col" class="r">A</th><th scope="col" class="r">B</th><th scope="col">Result</th></tr></thead><tbody>
<?php foreach ($all as $t): $o = ab_stand($t); ?><tr><th scope="row"><?= name_btn(url('outreach_test', ['id' => $t['id']]), AB_KINDS[$t['kind']][0], $t['artist_name'] !== '' ? $t['artist_name'] : 'All artists') ?></th><td class="nowrap"><?= h(nice_date(substr($t['started_at'], 0, 10))) ?></td><td class="r"><?= $o['A']['sent'] + $o['B']['sent'] ?> of <?= 2 * $t['per_side'] ?></td><td class="r"><?= ab_rate($o['A']) ?></td><td class="r"><?= ab_rate($o['B']) ?></td><td><b><?= h(ab_title($o)) ?></b><?= $t['choice'] !== '' ? '<br><span class="small muted">You use ' . h($t['choice']) . '</span>' : '' ?></td></tr>
<?php endforeach; ?></tbody></table></div></section><?php if ($run): ?><p class="hint">One test runs at a time, so two can’t mix up each other’s results.</p><?php endif; endif;
page_end();
