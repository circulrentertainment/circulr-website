<?php
// One A/B test: how it is going, or which version won. Owner only.
$id = get_int('id');
$t = ab_test($id);
if (!$t) { flash('That test isn’t in the ERP.', 'warn'); redirect('outreach_tests'); }
if ($t['status'] === 'saved') redirect('outreach_tests', ['saved' => $id]);
$o = ab_stand($t);
$t = ab_test($id); // it may have finished just now
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'stop' && $t['status'] === 'running') {
        q("UPDATE outreach_tests SET status = 'stopped', ended_at = NOW() WHERE id = ? AND status = 'running'", [$id]);
        or_log('A/B test stopped', null, AB_KINDS[$t['kind']][0]);
        flash('The test is stopped. New emails use your usual wording.');
    } elseif ($act === 'per' && $t['status'] === 'running') {
        $per = (int)post('per'); $low = ab_low($o);
        if ($per < $low || $per > AB_MAX) flash('Choose a number from ' . $low . ' to ' . number_format(AB_MAX) . '.', 'err');
        elseif ($per !== (int)$t['per_side']) {
            q("UPDATE outreach_tests SET per_side = ? WHERE id = ? AND status = 'running'", [$per, $id]);
            or_log('A/B test size changed', null, AB_KINDS[$t['kind']][0] . ': ' . (int)$t['per_side'] . ' to ' . $per . ' brands each');
            flash('Saved. The test now needs ' . number_format($per) . ' brands for each version, ' . number_format(2 * $per) . ' in all.');
        }
    } elseif (in_array($act, ['A', 'B'], true) && $t['status'] === 'done' && $t['choice'] === '') {
        ab_choose($t, $act);
        flash($act === 'B' ? 'Done. New emails now use version B.' : 'You kept version A. Nothing changed.');
    } else flash('That changed in the meantime. Nothing was done.', 'warn');
    redirect('outreach_test', ['id' => $id]);
}
$st = $o['state']; $sent = $o['A']['sent'] + $o['B']['sent']; $goal = 2 * (int)$t['per_side']; $b = $o['ahead'];
$btn = function (string $act, string $label, bool $pri, string $sure = ''): string {
    return '<form method="post"' . ($sure !== '' ? ' data-confirm="' . h($sure) . '"' : '') . '>' . csrf_field() . '<button class="btn' . ($pri ? ' pri' : '') . '" type="submit" name="act" value="' . $act . '">' . h($label) . '</button></form>';
};
page_start(ab_title($o), 'outreach');
echo head_row('A/B TEST · ' . AB_KINDS[$t['kind']][0] . ' · ' . ($t['artist_name'] !== '' ? $t['artist_name'] : 'All artists'), ab_title($o), btn(url('outreach_tests'), 'All tests')
    . ($t['status'] === 'running' ? $btn('stop', 'Stop the test', false, 'Stop this test? It can’t be started again, and there won’t be a winner. Emails already sent stay as they are.') : ''));
if (in_array($st, ['empty', 'early', 'waiting'], true)): ?>
<section class="card stack"><div class="ab-top"><b><?= min($sent, $goal) ?> of <?= $goal ?> brands emailed</b><span class="muted"><?= $o['queued'] ? $o['queued'] . ' on the way' : ($sent < $goal ? $goal - $sent . ' to go' : '') ?></span></div><div class="ab-prog" role="img" aria-label="<?= $goal ? min(100, (int)round($sent / $goal * 100)) : 0 ?>% done"><i style="width:<?= min(100, round($sent / $goal * 100, 1)) ?>%"></i></div>
<p class="hint"><?php
if ($st === 'empty') echo 'Send emails from <a href="' . h(url('outreach_start')) . '">Start Outreach</a> as usual. Brands are split between A and B for you.' . (or_live() ? '' : ' Test Mode is on, and test emails aren’t counted.');
elseif ($st === 'waiting') echo 'Every brand has its email. ' . $o['wait'] . ' ' . ($o['wait'] === 1 ? 'can' : 'can still') . ' reply or get a follow-up, so the result comes by ' . h(nice_date($o['until'])) . '.';
else echo ($b !== '' ? $b . ' is ahead for now, but at this size a few replies either way could change it.' : 'They’re level so far.') . ' The result comes once all ' . $goal . ' are emailed and the follow-ups are done.'; ?></p></section>
<section class="card"><details<?= $st === 'empty' ? ' open' : '' ?>><summary><b>Change the number of brands</b></summary><form method="post" class="stack ab-per"><?= csrf_field() ?>
<label>Brands for each version<input type="number" name="per" value="<?= (int)$t['per_side'] ?>" min="<?= ab_low($o) ?>" max="<?= AB_MAX ?>" required></label>
<p class="hint">Now <?= number_format((int)$t['per_side']) ?> each, <?= number_format($goal) ?> in all.<?= ab_low($o) > AB_MIN ? ' It can’t go below ' . ab_low($o) . ', because that many already have their email or are in line for it.' : '' ?><?= $sent ? ' Decide by how long you can wait, not by which version is ahead. Stopping when one is in front makes luck look like a winner.' : '' ?></p>
<div><button class="btn pri" type="submit" name="act" value="per">Save number</button></div></form></details></section>
<?php else:
    $w = $b !== '' ? $o[$b] : null; $l = $b !== '' ? $o[$b === 'A' ? 'B' : 'A'] : null; ?>
<section class="card dark ab-win"><h2><?= h($st === 'won' ? ab_rate($w) . ' replied to version ' . $b . ', against ' . ab_rate($l) . ' to version ' . ($b === 'A' ? 'B' : 'A') : ($st === 'none' ? 'The gap is small enough to be luck' : ($st === 'few' ? 'Fewer than 10 brands replied' : 'Stopped after ' . $sent . ($sent === 1 ? ' brand' : ' brands')))) ?></h2>
<p><?= h($st === 'won' ? ab_luck_text((float)$o['luck']) : ($st === 'none' ? ab_luck_text((float)$o['luck']) . ' Use whichever you like, or test a bigger change.' : ($st === 'few' ? 'That’s too few to compare fairly. Use whichever you like, or try again with more brands.' : 'That’s before the number you set, so there’s no winner. Your usual wording is back in use.'))) ?></p>
<?php if ($t['status'] === 'done'): ?><div class="ab-do"><?php if ($t['choice'] !== '') echo '<p><b>' . ($t['choice'] === 'B' ? 'You chose version B. It’s your usual wording now.' : 'You kept version A.') . '</b></p>';
    else { $bf = $st === 'won' && $b === 'B'; $one = $btn('B', 'Use version B from now on', $bf); $two = $btn('A', 'Keep version A', !$bf && $st === 'won'); echo $bf ? $one . $two : $two . $one; } ?></div><?php endif; ?></section>
<?php endif;
if ($sent): $top = max(1, 1.2 * max($o['A']['replied'] / max(1, $o['A']['sent']), $o['B']['replied'] / max(1, $o['B']['sent'])) * 100); ?>
<section class="card"><h2>Reply rate<?= $t['status'] === 'running' ? ' so far' : '' ?></h2><?php foreach (['A', 'B'] as $s): $x = $o[$s]; $r = $x['sent'] ? $x['replied'] / $x['sent'] * 100 : 0; ?><div class="ab-bar"><?= ab_badge($s) ?><div class="ab-t"><i<?= $s === 'B' ? ' class="b"' : '' ?> style="width:<?= round($r / $top * 100, 1) ?>%"></i></div><div><strong><?= ab_rate($x) ?></strong><small><?= $x['replied'] ?> of <?= $x['sent'] ?> replied</small></div></div><?php endforeach; ?></section>
<section class="card flush"><div class="card-h"><h2>All the numbers</h2></div><div class="tw"><table class="t ab-n"><thead><tr><th scope="col">Version</th><th scope="col" class="r">Emailed</th><th scope="col" class="r">Replied</th><th scope="col" class="r">Before follow-up</th><th scope="col" class="r">Bounced</th><th scope="col" class="r">Deals won</th></tr></thead><tbody>
<?php foreach (['A', 'B'] as $s) echo '<tr><th scope="row">' . $s . '</th><td class="r">' . implode('</td><td class="r">', [$o[$s]['sent'], $o[$s]['replied'], $o[$s]['first'], $o[$s]['bounced'], $o[$s]['won']]) . '</td></tr>'; ?></tbody></table></div>
<p class="card-f hint">Each brand counts once, by its first email in the test.<?= $o['out'] ? ' ' . $o['out'] . ($o['out'] === 1 ? ' email isn’t' : ' emails aren’t') . ' counted, because you rewrote the part being tested.' : '' ?></p></section>
<?php endif; ?>
<div class="ab-two"><?php foreach (['A', 'B'] as $s): $x = strtolower($s); $body = $t['kind'] === 'subject' ? '' : ($t['kind'] === 'opening' ? ab_opening($t['intro_' . $x]) : $t['intro_' . $x]); ?><section class="ab-v"><div class="ab-h"><?= ab_badge($s) ?> Version <?= $s ?></div><?= $t['kind'] !== 'opening' ? '<p class="ab-q">' . h($t['subject_' . $x]) . '</p>' : '' ?><?= $body !== '' ? '<p class="ab-q pre">' . h($body) . '</p>' : '' ?></section><?php endforeach; ?></div>
<?php page_end();
