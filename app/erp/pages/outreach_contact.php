<?php
// One outreach: what was sent, who got it, what happened, and the ways to stop it. Owner only.
$id = get_int('id');
$c = or_contact($id);
if (!$c) { flash('That isn’t in Outreach.', 'warn'); redirect('outreach'); }
$a = or_artist((int)$c['artist_id']);
$err = '';
$st = $c['status'];
$mine = !$c['archived'] && (int)$c['test'] === (or_live() ? 0 : 1); // test ones can't be touched while live, and the other way round
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    $o = null; $ok = '';
    if ($st === 'Sending') { flash('This one is being sent right now. Try again in a few minutes.', 'warn'); redirect('outreach_contact', ['id' => $id]); }
    if ($act === 'delete') {
        $n = or_contact_bin([$id]);
        flash($n ? $c['brands'] . ' for ' . $c['artist_name'] . ' is in the Bin. No more follow-ups go out for it.' : 'That changed in the meantime. Nothing was done.', $n ? 'ok' : 'warn');
        redirect('outreach');
    }
    if ($act === 'save' && $st === 'Planned' && !$c['archived']) {
        $day = or_day(post('send_on', 10)); $typed = trim(post('email', 190)); $e = or_email($typed); $first = clean_text(post('first', 120), 120);
        $v = ['subject' => preg_replace('/\s+/u', ' ', post('subject', 250)), 'body' => str_replace("\r\n", "\n", post('body', 5000)), 'send_on' => $day ?: $c['send_on'], 'email' => $e, 'first_name' => $first];
        if ($first !== '') foreach (['subject', 'body'] as $k) $v[$k] = str_replace('{first}', $first, $v[$k]);
        $cc = array_values(array_filter(or_brands((string)$c['cc']), function ($x) use ($e) { return $x !== $e; })); $v['cc'] = implode(', ', $cc);
        if ($day === '') $err = 'Choose a weekday, from today on. Nothing goes at weekends.';
        elseif ($typed !== '' && $e === '') $err = 'That email address doesn’t look right.';
        elseif (preg_match('/\{(?!first\})\w+\}/', $v['subject'] . $v['body'])) $err = 'The text still has a {field} that isn’t filled in.';
        else $err = or_problem(['email' => $e ?: 'x@example.com', 'subject' => str_replace('{first}', 'x', $v['subject']), 'body' => str_replace('{first}', 'x', $v['body'])] + $c, $a);
        if ($err === '' && $e !== '' && strpos($v['subject'] . $v['body'], '{first}') !== false) $err = 'Type their first name, or take {first} out of the email.';
        if ($err !== '') { $c = array_merge($c, $v, ['email' => $typed]); }
        else { $o = $v; $ok = 'Saved. This is what goes to ' . $c['brands'] . ' on ' . date('l j F', strtotime($day)) . '.'; }
    } elseif ($act === 'replan' && $st === 'Held' && $c['send_on'] && !$c['sent_at'] && !$c['archived'] && $a) { $o = ['status' => 'Planned', 'approved' => 1, 'note' => '']; $ok = $c['send_on'] >= date('Y-m-d') ? 'Scheduled again for ' . date('l j F', strtotime($c['send_on'])) . '.' : 'Its day has passed, so choose a new one below.';
    } elseif ($act === 'save' && $mine && $st === 'Draft') {
        $v = ['subject' => preg_replace('/\s+/u', ' ', post('subject', 250)), 'body' => str_replace("\r\n", "\n", post('body', 5000))];
        $ab = ab_after_edit($c, $v['subject'], $v['body']);
        $c = array_merge($c, $v);
        $err = or_problem($c, $a);
        if ($err === '') { $o = $v + $ab; $ok = 'Saved. This is what goes out.' . ($ab ? ' It isn’t counted in the A/B test, because you changed the part being tested.' : ''); }
    } elseif ($act === 'hold' && ($st === 'Draft' || $st === 'Planned' || in_array($st, ['Emailed', 'No reply'], true))) { $o = ['status' => 'Held', 'approved' => 0, 'fu_ready' => 0, 'next_at' => null, 'note' => $c['sent_at'] ? 'You stopped the follow-ups.' : 'You cancelled this before it went.']; $ok = 'Stopped. Nothing more goes to them about ' . $c['artist_name'] . '.'; }
    elseif ($act === 'resume' && $mine && $st === 'Held' && $c['sent_at']) { $o = ['status' => 'Emailed', 'note' => '', 'next_at' => date('Y-m-d', strtotime('+' . (int)or_get('gap') . ' days'))]; $ok = 'The next follow-up is due in ' . or_get('gap') . ' days.'; }
    elseif ($act === 'retry' && $mine && $a && $st === 'Held' && !$c['sent_at']) { $err = or_problem($c, $a); if ($err === '') { $o = ['status' => 'Draft', 'approved' => 1, 'note' => '']; $ok = 'Back in line to be sent.'; } }
    elseif ($act === 'replied' && in_array($st, ['Emailed', 'No reply'], true)) { $o = ['status' => 'Replied', 'fu_ready' => 0, 'next_at' => null, 'reply_at' => date('Y-m-d H:i:s'), 'note' => 'You marked this as answered.']; $ok = 'Marked as replied.'; }
    elseif ($act === 'dnc' && $st !== 'Do not contact') {
        q('INSERT IGNORE INTO outreach_block (value, why, created_at) VALUES (?, ?, NOW())', [$c['email'], 'From an outreach']);
        $o = ['status' => 'Do not contact', 'approved' => 0, 'fu_ready' => 0, 'next_at' => null, 'note' => 'On the do-not-contact list.'];
        $ok = $c['email'] . ' won’t be emailed again, for any artist.';
    }
    if ($err === '') {
        if ($o && or_update($id, $o, $st)) { or_log(['save' => 'Wording changed', 'hold' => 'Stopped', 'resume' => 'Carried on', 'retry' => 'Back in line', 'replan' => 'Scheduled again', 'dnc' => 'Do not contact', 'replied' => 'Marked replied'][$act], $c, '', (bool)$c['test']); flash($ok); }
        else flash($o === null ? 'That changed in the meantime. Nothing was done.' : 'Nothing changed.', 'warn');
        redirect('outreach_contact', ['id' => $id]);
    }
}
$max = (int)or_get('max');
$log = q('SELECT * FROM outreach_log WHERE contact_id = ? ORDER BY id DESC LIMIT 50', [$id])->fetchAll();
$texts = $a ? q('SELECT n, body FROM outreach_followups WHERE n <= ? ORDER BY n', [$max])->fetchAll() : [];
$one = function (string $act, string $label, string $sure = '', string $cls = ''): string {
    return '<form method="post"' . ($sure !== '' ? ' data-confirm="' . h($sure) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="act" value="' . $act . '"><button class="btn sm' . $cls . '" type="submit">' . h($label) . '</button></form>';
};
$cc = or_brands((string)$c['cc']);
if ($st === 'Planned' && $err === '') { or_planned_fill(); $c = or_contact($id); $cc = or_brands((string)$c['cc']); }
$plan = $st === 'Planned' && !$c['archived'];
$edit = $plan || ($mine && $st === 'Draft');
$links = $a ? or_links($a) : [];
page_start($c['brands'], 'outreach');
echo head_row('OUTREACH · ' . $c['artist_name'], $c['brands'], ($c['send_on'] ? btn(url('outreach_planned'), 'Scheduled emails') : '') . (talk_state($c) !== 'none' ? btn(url('outreach_replies'), 'All replies') : '') . btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<section class="card stack"><div class="row-actions"><?= or_chip($c) ?><?= $c['test'] ? '<span class="chip">Test</span>' : '' ?><?= $c['ab_side'] !== '' ? '<a class="chip s-draft" href="' . h(url('outreach_test', ['id' => $c['ab_test']])) . '">A/B test: version ' . h($c['ab_side']) . ($c['ab_counts'] ? '' : ', not counted') . '</a>' : '' ?><span><?= h('To ' . ($c['email'] ?: 'nobody yet') . ($cc ? ' · CC ' . implode(', ', $cc) : '')) ?></span></div>
<?php if ($c['note'] !== ''): ?><p class="hint"><?= h($c['note']) ?></p><?php endif; ?>
<?php if ($c['sent_at']): ?><p class="hint"><?= h('First email ' . date('j M Y, H:i', strtotime($c['sent_at'])) . '. ' . $c['followups'] . ' of ' . $max . ' follow-ups sent.' . ($c['next_at'] && $st === 'Emailed' && $c['followups'] < $max ? ' Follow-up ' . ($c['followups'] + 1) . ' is due ' . date('j M Y', strtotime($c['next_at'])) . '. You send it from the Outreach page.' : '')) ?></p><?php endif; ?>
<?php if ($plan): ?><p class="hint"><?= $c['send_on'] < date('Y-m-d') ? 'Its day, ' . h(date('l j F', strtotime($c['send_on']))) . ', has passed, so it won’t go until you choose a new one.' : 'Goes on <b>' . h(date('l j F', strtotime($c['send_on']))) . '</b> from ' . h(or_get('from')) . ':00' . (or_live() ? '' : ', but only if test mode is off by then') . '.' ?><?= $c['email'] === '' ? ' It has no contact yet, so it can’t go. Type one below, or add one to the brand.' : '' ?></p><?php endif; ?>
<div class="row-actions"><?php
if ($plan) echo $one('hold', 'Don’t send this');
if ($st === 'Held' && $c['send_on'] && !$c['sent_at'] && !$c['archived'] && $a) echo $one('replan', 'Schedule it again');
elseif ($mine && !$plan) {
    if ($st === 'Held' && $c['sent_at']) echo $one('resume', 'Carry on with follow-ups');
    if ($st === 'Held' && !$c['sent_at'] && $a) echo $one('retry', 'Send it after all');
    if (in_array($st, ['Emailed', 'No reply'], true)) echo $one('replied', 'They answered elsewhere');
    if ($st === 'Draft') echo $one('hold', 'Don’t send this'); elseif (in_array($st, ['Emailed', 'No reply'], true)) echo $one('hold', 'Stop follow-ups');
    if ($st !== 'Do not contact' && $st !== 'Sending') echo $one('dnc', 'Never contact them', 'Never email ' . $c['email'] . ' again, for any artist?', ' danger');
}
if ($st !== 'Sending') echo $one('delete', 'Delete', 'Move this email and its history to the Bin? No more follow-ups go out, and ' . $c['brands'] . ' can be picked for ' . $c['artist_name'] . ' again. You can restore it for ' . BIN_DAYS . ' days. An email already sent can’t be taken back.', ' danger'); ?></div></section>
<?php $talk = talk_messages($id); $gm = $c['reply_link'] !== '' ? '<p class="hint"><a href="' . h($c['reply_link']) . '" target="_blank" rel="noopener">Answer in the outreach Gmail</a> (sign in as ' . h(or_get('mailbox')) . ')</p>' : '';
if (talk_state($c) !== 'none'): ?><section class="card stack rp-top"><div class="row-actions"><h2><?= talk_summed($c) ? 'In short' : 'They replied' ?></h2><?= talk_chip($c) ?><?= ['done' => '<span class="chip s-paid">Done</span>', 'answered' => '<span class="chip">You answered</span>'][talk_state($c)] ?? '' ?></div>
<?php if (talk_summed($c)): ?><p><?= h($c['sum_text']) ?></p><?php if ($c['sum_next'] !== ''): ?><p><b>Next step:</b> <?= h($c['sum_next']) ?></p><?php endif; ?><p class="hint">Written by AI. Read the reply below before you agree to anything.</p>
<?php elseif ($c['talk_last'] !== ''): ?><p class="hint">The summary is on its way. It’s written a few times a day.</p><?php endif; ?><?= $gm ?><div><?= talk_button($c, 'contact') ?></div></section><?php endif; ?>
<?php if ($talk): ?><section class="card stack"><h2>The conversation</h2><div class="rp-c"><?php foreach ($talk as $m) echo '<article class="rp-m' . ($m['ours'] ? ' us' : '') . '"><header><b>' . h($m['ours'] ? 'You' : ($m['name'] ?: $m['email'])) . '</b><span>' . h(date('j M Y, H:i', strtotime($m['at']))) . '</span></header><p class="pre">' . h($m['body'] !== '' ? $m['body'] : 'No text.') . '</p>' . ($m['files'] !== '' ? '<p class="hint">Attached: ' . h($m['files']) . '. Open it in Gmail.</p>' : '') . '</article>'; ?></div></section>
<?php elseif ($c['reply_text']): ?><section class="card"><h2>Their reply</h2><p class="pre"><?= h($c['reply_text']) ?></p></section><?php endif; ?>
<div class="grid2">
<section class="card stack"><h2>The email</h2><p class="hint">Subject: <b><?= h($c['subject']) ?></b></p><div class="mailview"><?= or_preview($c['body'], $links, $a ? or_names($a) : []) ?><p class="muted small">[Your Gmail signature]</p></div>
<?php if ($texts): ?><details><summary>The follow-ups</summary><?php foreach ($texts as $t) echo '<h3>Follow-up ' . (int)$t['n'] . ((int)$c['followups'] >= (int)$t['n'] ? ' (sent)' : '') . '</h3><div class="mailview">' . or_preview(or_fill($t['body'], $c, $a), $links) . '</div>'; ?></details><?php endif; ?></section>
<?php if ($edit): ?>
<section class="card stack"><h2>Change it before it goes</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="save"><?php if ($plan): ?><div class="or-row"><label>Goes on<input type="date" name="send_on" value="<?= h($c['send_on']) ?>" min="<?= date('Y-m-d') ?>" required></label><label>First name<input name="first" value="<?= h($c['first_name']) ?>" maxlength="120"></label><label>Goes to<input name="email" type="email" value="<?= h($c['email']) ?>" maxlength="190"></label></div><?php endif; ?><label>Subject<input name="subject" value="<?= h($c['subject']) ?>" maxlength="250" required></label><label>Email<textarea name="body" rows="16" maxlength="5000" required><?= h($c['body']) ?></textarea></label><div><button class="btn" type="submit">Save</button></div></form></section>
<?php endif; ?>
<section class="card flush"><div class="card-h"><h2>What happened</h2></div><?php if (!$log): ?><p class="empty">Nothing yet.</p><?php else: ?><div class="tw"><table class="t"><tbody><?php foreach ($log as $r) echo '<tr><td class="nowrap">' . h(date('j M Y, H:i', strtotime($r['at']))) . '</td><td>' . h($r['what']) . '</td><td>' . h($r['detail']) . '</td></tr>'; ?></tbody></table></div><?php endif; ?></section></div>
<?php
page_end();
