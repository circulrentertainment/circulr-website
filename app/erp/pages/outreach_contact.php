<?php
// One contact: read the exact email, change it, approve it, and see what happened. Owner only.
$id = get_int('id');
$c = or_contact($id);
if (!$c) { flash('That contact isn’t in Outreach.', 'warn'); redirect('outreach'); }
$a = or_artist((int)$c['artist_id']);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    $st = $c['status'];
    $ok = '';
    if ($st === 'Sending') { flash('This one is being sent right now. Try again in a few minutes.', 'warn'); redirect('outreach_contact', ['id' => $id]); }
    if ($act === 'save' || $act === 'save_approve') {
        $v = ['first_name' => post('first_name', 120), 'email' => or_email(post('email', 190)), 'brands' => implode(', ', or_brands(post('brands', 400))), 'category' => post('category', 60),
            'subject' => preg_replace('/\s+/u', ' ', post('subject', 250)), 'body' => str_replace("\r\n", "\n", post('body', 5000))];
        $c = array_merge($c, $v);
        if ($c['sent_at'] && in_array($st, ['Emailed', 'Replied', 'You took over'], true)) $err = 'This person has already been emailed, so it can’t be changed.';
        elseif ($v['email'] === '') $err = 'That email address doesn’t look right.';
        elseif ($v['first_name'] === '' || $v['brands'] === '' || $v['subject'] === '' || $v['body'] === '') $err = 'Fill in every box.';
        elseif (preg_match('/\{\w+\}/', $v['subject'] . $v['body'])) $err = 'Replace the {field} with real words: this is the finished email.';
        elseif (q('SELECT COUNT(*) FROM outreach_contacts WHERE artist_id = ? AND email = ? AND id <> ?', [$c['artist_id'], $v['email'], $id])->fetchColumn()) $err = 'That email address is already a contact for ' . $c['artist'] . '.';
        if ($err === '') {
            $yes = $act === 'save_approve' && $st === 'Draft';
            if ($yes) $err = or_problem($c);
            if ($err === '') {
                or_update($id, $v + ($yes ? ['approved' => 1] : []), $st);
                flash($yes ? 'Saved and approved.' : 'Saved.');
                redirect('outreach_contact', ['id' => $id]);
            }
        }
    } else {
        $o = null;
        if ($act === 'unapprove' && $st === 'Draft') { $o = ['approved' => 0]; $ok = 'No longer approved.'; }
        elseif ($act === 'rewrite' && in_array($st, ['Draft', 'Backup', 'Held'], true) && !$c['sent_at']) { $o = or_write($c, $a) + ['approved' => 0]; $ok = 'Written again from the first-email text in Settings.'; }
        elseif ($act === 'use' && $st === 'Backup') { $o = ['status' => 'Draft', 'approved' => 0, 'note' => '']; $ok = 'Moved to “To approve”.'; }
        elseif ($act === 'hold' && in_array($st, ['Draft', 'Backup', 'Emailed', 'No reply'], true)) { $o = ['status' => 'Held', 'approved' => 0, 'next_at' => null, 'note' => 'You stopped this one.']; $ok = 'Stopped. Nothing more goes to this person.'; }
        elseif ($act === 'resume' && $st === 'Held' && $c['sent_at']) { $o = ['status' => 'Emailed', 'note' => '', 'next_at' => date('Y-m-d', strtotime('+' . (int)or_get('gap') . ' days'))]; $ok = 'Follow-ups carry on in ' . or_get('gap') . ' days.'; }
        elseif ($act === 'again' && in_array($st, ['Held', 'Bounced', 'No reply'], true)) {
            $o = ['status' => 'Draft', 'approved' => 0, 'note' => '', 'repeat_ok' => 1, 'sent_at' => null, 'followups' => 0, 'next_at' => null, 'reply_at' => null, 'reply_text' => null, 'reply_link' => '', 'thread_id' => '', 'message_id' => '', 'job' => ''];
            $ok = 'Back in “To approve”, as a new first email.';
        } elseif ($act === 'dnc' && $st !== 'Do not contact') {
            q('INSERT IGNORE INTO outreach_block (value, why, created_at) VALUES (?, ?, NOW())', [$c['email'], 'From their contact page']);
            $o = ['status' => 'Do not contact', 'approved' => 0, 'next_at' => null, 'note' => 'On the do-not-contact list.'];
            $ok = 'They won’t be emailed again, for any artist.';
        } elseif ($act === 'replied' && in_array($st, ['Emailed', 'No reply'], true)) { $o = ['status' => 'Replied', 'next_at' => null, 'reply_at' => date('Y-m-d H:i:s'), 'note' => 'You marked this as answered.']; $ok = 'Marked as replied. Follow-ups have stopped.'; }
        if ($o && or_update($id, $o, $st)) { or_log(['unapprove' => 'Approval off', 'rewrite' => 'Rewritten', 'use' => 'Backup used', 'hold' => 'Stopped', 'resume' => 'Carried on', 'again' => 'Started again', 'dnc' => 'Do not contact', 'replied' => 'Marked replied'][$act], $c); flash($ok); }
        else flash('That changed in the meantime. Nothing was done.', 'warn');
        redirect('outreach_contact', ['id' => $id]);
    }
}
$st = $c['status'];
$locked = $c['sent_at'] && in_array($st, ['Emailed', 'Replied', 'You took over'], true) || $st === 'Sending';
$log = q('SELECT * FROM outreach_log WHERE contact_id = ? ORDER BY id DESC LIMIT 50', [$id])->fetchAll();
$texts = q('SELECT n, body FROM outreach_followups WHERE n <= ? ORDER BY n', [(int)or_get('max')])->fetchAll();
$one = function (string $act, string $label, string $sure = '', string $cls = ''): string {
    return '<form method="post"' . ($sure !== '' ? ' data-confirm="' . h($sure) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="act" value="' . $act . '"><button class="btn sm' . $cls . '" type="submit">' . h($label) . '</button></form>';
};
page_start($c['brands'], 'outreach');
echo head_row('OUTREACH · ' . $c['artist'], $c['brands'], btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<section class="card stack"><div class="row-actions"><?= or_chip($c) ?><span><?= h($c['first_name'] . ' · ' . $c['email']) ?></span></div>
<?php if ($c['note'] !== ''): ?><p class="hint"><?= h($c['note']) ?></p><?php endif; ?>
<?php if ($c['sent_at']): ?><p class="hint"><?= h('First email ' . date('j M Y, H:i', strtotime($c['sent_at'])) . ($c['test'] ? ' (test, sent to you)' : '') . '. ' . $c['followups'] . ' of ' . or_get('max') . ' follow-ups sent.' . ($c['next_at'] ? ' Next: ' . (or_live() ? date('j M Y', strtotime($c['next_at'])) : 'in the next test run') . '.' : '')) ?></p><?php endif; ?>
<div class="row-actions"><?php
if ($st === 'Draft' && $c['approved']) echo $one('unapprove', 'Take approval off');
if ($st === 'Backup') echo $one('use', 'Use this person now');
if (in_array($st, ['Emailed', 'No reply'], true)) echo $one('replied', 'They answered elsewhere');
if ($st === 'Held' && $c['sent_at']) echo $one('resume', 'Carry on with follow-ups');
if (in_array($st, ['Held', 'Bounced', 'No reply'], true)) echo $one('again', 'Start again from the first email', 'Move this person back to “To approve”?');
if (in_array($st, ['Draft', 'Backup', 'Emailed', 'No reply'], true)) echo $one('hold', 'Stop this one');
if ($st !== 'Do not contact' && $st !== 'Sending') echo $one('dnc', 'Never contact them', 'Never email ' . $c['email'] . ' again, for any artist?', ' danger');
?></div></section>
<?php if ($c['reply_text']): ?><section class="card"><h2>Their reply</h2><p class="pre"><?= h($c['reply_text']) ?></p><?php if ($c['reply_link'] !== ''): ?><p><a href="<?= h($c['reply_link']) ?>" target="_blank" rel="noopener">Open in the outreach Gmail</a> <span class="muted small">(sign in as <?= h(or_get('mailbox')) ?>)</span></p><?php endif; ?></section><?php endif; ?>
<div class="grid2">
<section class="card stack"><h2>Exactly what they get</h2><p class="hint">Subject: <b><?= h($c['subject']) ?></b></p><div class="mailview"><?= or_preview($c['body'], or_links($a)) ?><p class="muted small">[Your Gmail signature]</p></div>
<?php if ($texts && !in_array($st, ['Replied', 'You took over', 'Do not contact'], true)): ?><details><summary>The follow-ups they would get</summary><?php foreach ($texts as $t) echo '<h3>Follow-up ' . (int)$t['n'] . ((int)$c['followups'] >= (int)$t['n'] ? ' (sent)' : '') . '</h3><div class="mailview">' . or_preview(or_fill($t['body'], $c, $a), or_links($a)) . '</div>'; ?></details><?php endif; ?></section>
<?php if (!$locked): ?>
<section class="card stack"><h2>Change it</h2>
<form method="post" class="stack"><?= csrf_field() ?><div class="fields">
<label>First name in the greeting<input name="first_name" value="<?= h($c['first_name']) ?>" maxlength="120" required></label>
<label>Email<input name="email" type="email" value="<?= h($c['email']) ?>" maxlength="190" required></label>
<label>Brand (use a comma between two)<input name="brands" value="<?= h($c['brands']) ?>" maxlength="400" required></label>
<label>Category<select name="category"><?php foreach (or_all_cats($c['category']) as $x) echo '<option' . ($x === $c['category'] ? ' selected' : '') . '>' . h($x) . '</option>'; ?></select></label>
<label class="span2">Subject<input name="subject" value="<?= h($c['subject']) ?>" maxlength="250" required></label>
<label class="span2">Email<textarea name="body" rows="16" maxlength="5000" required><?= h($c['body']) ?></textarea></label></div>
<p class="hint">If you change the name or brand, change it in the text too, or save and then use “Write again”. Your signature is added by itself.</p>
<div class="row-actions"><?php if ($st === 'Draft' && !$c['approved']): ?><button class="btn pri" type="submit" name="act" value="save_approve">Save and approve</button><?php endif; ?><button class="btn" type="submit" name="act" value="save">Save</button></div></form>
<?php if (in_array($st, ['Draft', 'Backup', 'Held'], true) && !$c['sent_at']) echo $one('rewrite', 'Write again from the template', 'Replace this email with a new one from the template? Your changes to this email are lost.'); ?></section>
<?php endif; ?></div>
<section class="card flush"><div class="card-h"><h2>History</h2></div><?php if (!$log): ?><p class="empty">Nothing yet.</p><?php else: ?><div class="tw"><table class="t"><tbody><?php foreach ($log as $r) echo '<tr><td class="nowrap">' . h(date('j M Y, H:i', strtotime($r['at']))) . '</td><td>' . h($r['what']) . ($r['test'] ? ' <span class="chip">Test</span>' : '') . '</td><td>' . h($r['detail']) . '</td></tr>'; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end();
