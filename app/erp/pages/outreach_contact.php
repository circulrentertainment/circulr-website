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
    if ($act === 'save' && $mine && $st === 'Draft') {
        $v = ['subject' => preg_replace('/\s+/u', ' ', post('subject', 250)), 'body' => str_replace("\r\n", "\n", post('body', 5000))];
        $c = array_merge($c, $v);
        $err = or_problem($c, $a);
        if ($err === '') { $o = $v; $ok = 'Saved. This is what goes out.'; }
    } elseif ($act === 'hold' && ($st === 'Draft' || in_array($st, ['Emailed', 'No reply'], true))) { $o = ['status' => 'Held', 'approved' => 0, 'fu_ready' => 0, 'next_at' => null, 'note' => $c['sent_at'] ? 'You stopped the follow-ups.' : 'You cancelled this before it went.']; $ok = 'Stopped. Nothing more goes to them about ' . $c['artist_name'] . '.'; }
    elseif ($act === 'resume' && $mine && $st === 'Held' && $c['sent_at']) { $o = ['status' => 'Emailed', 'note' => '', 'next_at' => date('Y-m-d', strtotime('+' . (int)or_get('gap') . ' days'))]; $ok = 'The next follow-up is due in ' . or_get('gap') . ' days.'; }
    elseif ($act === 'retry' && $mine && $a && $st === 'Held' && !$c['sent_at']) { $err = or_problem($c, $a); if ($err === '') { $o = ['status' => 'Draft', 'approved' => 1, 'note' => '']; $ok = 'Back in line to be sent.'; } }
    elseif ($act === 'replied' && in_array($st, ['Emailed', 'No reply'], true)) { $o = ['status' => 'Replied', 'fu_ready' => 0, 'next_at' => null, 'reply_at' => date('Y-m-d H:i:s'), 'note' => 'You marked this as answered.']; $ok = 'Marked as replied.'; }
    elseif ($act === 'dnc' && $st !== 'Do not contact') {
        q('INSERT IGNORE INTO outreach_block (value, why, created_at) VALUES (?, ?, NOW())', [$c['email'], 'From an outreach']);
        $o = ['status' => 'Do not contact', 'approved' => 0, 'fu_ready' => 0, 'next_at' => null, 'note' => 'On the do-not-contact list.'];
        $ok = $c['email'] . ' won’t be emailed again, for any artist.';
    }
    if ($err === '') {
        if ($o && or_update($id, $o, $st)) { or_log(['save' => 'Wording changed', 'hold' => 'Stopped', 'resume' => 'Carried on', 'retry' => 'Back in line', 'dnc' => 'Do not contact', 'replied' => 'Marked replied'][$act], $c, '', (bool)$c['test']); flash($ok); }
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
$edit = $mine && $st === 'Draft';
$links = $a ? or_links($a) : [];
page_start($c['brands'], 'outreach');
echo head_row('OUTREACH · ' . $c['artist_name'], $c['brands'], btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<section class="card stack"><div class="row-actions"><?= or_chip($c) ?><?= $c['test'] ? '<span class="chip">Test</span>' : '' ?><span><?= h('To ' . $c['email'] . ($cc ? ' · CC ' . implode(', ', $cc) : '')) ?></span></div>
<?php if ($c['note'] !== ''): ?><p class="hint"><?= h($c['note']) ?></p><?php endif; ?>
<?php if ($c['sent_at']): ?><p class="hint"><?= h('First email ' . date('j M Y, H:i', strtotime($c['sent_at'])) . '. ' . $c['followups'] . ' of ' . $max . ' follow-ups sent.' . ($c['next_at'] && $st === 'Emailed' && $c['followups'] < $max ? ' Follow-up ' . ($c['followups'] + 1) . ' is due ' . date('j M Y', strtotime($c['next_at'])) . '. You send it from the Outreach page.' : '')) ?></p><?php endif; ?>
<div class="row-actions"><?php
if ($mine) {
    if ($st === 'Held' && $c['sent_at']) echo $one('resume', 'Carry on with follow-ups');
    if ($st === 'Held' && !$c['sent_at'] && $a) echo $one('retry', 'Send it after all');
    if (in_array($st, ['Emailed', 'No reply'], true)) echo $one('replied', 'They answered elsewhere');
    if ($st === 'Draft') echo $one('hold', 'Don’t send this'); elseif (in_array($st, ['Emailed', 'No reply'], true)) echo $one('hold', 'Stop follow-ups');
    if ($st !== 'Do not contact' && $st !== 'Sending') echo $one('dnc', 'Never contact them', 'Never email ' . $c['email'] . ' again, for any artist?', ' danger');
}
if ($st !== 'Sending') echo $one('delete', 'Delete', 'Move this email and its history to the Bin? No more follow-ups go out, and ' . $c['brands'] . ' can be picked for ' . $c['artist_name'] . ' again. You can restore it for ' . BIN_DAYS . ' days. An email already sent can’t be taken back.', ' danger'); ?></div></section>
<?php if ($c['reply_text']): ?><section class="card"><h2>Their reply</h2><p class="pre"><?= h($c['reply_text']) ?></p><?php if ($c['reply_link'] !== ''): ?><p><a href="<?= h($c['reply_link']) ?>" target="_blank" rel="noopener">Open in the outreach Gmail</a> <span class="muted small">(sign in as <?= h(or_get('mailbox')) ?>)</span></p><?php endif; ?></section><?php endif; ?>
<div class="grid2">
<section class="card stack"><h2>The email</h2><p class="hint">Subject: <b><?= h($c['subject']) ?></b></p><div class="mailview"><?= or_preview($c['body'], $links, $a ? or_names($a) : []) ?><p class="muted small">[Your Gmail signature]</p></div>
<?php if ($texts): ?><details><summary>The follow-ups</summary><?php foreach ($texts as $t) echo '<h3>Follow-up ' . (int)$t['n'] . ((int)$c['followups'] >= (int)$t['n'] ? ' (sent)' : '') . '</h3><div class="mailview">' . or_preview(or_fill($t['body'], $c, $a), $links) . '</div>'; ?></details><?php endif; ?></section>
<?php if ($edit): ?>
<section class="card stack"><h2>Change it before it goes</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="save"><label>Subject<input name="subject" value="<?= h($c['subject']) ?>" maxlength="250" required></label><label>Email<textarea name="body" rows="16" maxlength="5000" required><?= h($c['body']) ?></textarea></label><div><button class="btn" type="submit">Save</button></div></form></section>
<?php endif; ?>
<section class="card flush"><div class="card-h"><h2>What happened</h2></div><?php if (!$log): ?><p class="empty">Nothing yet.</p><?php else: ?><div class="tw"><table class="t"><tbody><?php foreach ($log as $r) echo '<tr><td class="nowrap">' . h(date('j M Y, H:i', strtotime($r['at']))) . '</td><td>' . h($r['what']) . '</td><td>' . h($r['detail']) . '</td></tr>'; ?></tbody></table></div><?php endif; ?></section></div>
<?php
page_end();
