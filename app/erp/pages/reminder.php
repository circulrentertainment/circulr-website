<?php
$id = get_int('id');
$r = remind_rows($id)[0] ?? null;
if (!$id || !$r) { flash('Nothing is due on that invoice.', 'ok'); redirect('reminders'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'contact' && can('parties', 'edit') && ($p = party((int)$r['party_id']))) {
        $e = post('email', 190);
        if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) flash('That email doesn’t look right.', 'err');
        else { q('UPDATE erp_parties SET email = ?, phone = ? WHERE id = ?', [$e, post('phone', 40), $p['id']]); flash('Saved for ' . $p['name'] . '.'); }
        redirect('reminder', ['id' => $id]);
    }
    $via = in_array(post('via', 20), ['WhatsApp', 'Email', 'Phone call'], true) ? post('via', 20) : 'WhatsApp';
    q('INSERT INTO erp_reminders (invoice_id, sent_at, via, who) VALUES (?, NOW(), ?, ?)', [$id, $via, erp_user()['username'] ?? '']);
    erp_log('reminder_sent', $r['number'] . ' ' . $via);
    flash('Noted: ' . $r['party_name'] . ' was reminded about ' . $r['number'] . ' today.');
    redirect('reminders');
}
[$subject, $text] = remind_message($r);
$past = q('SELECT * FROM erp_reminders WHERE invoice_id = ? ORDER BY sent_at DESC LIMIT 20', [$id])->fetchAll();
$links = send_links($r['phone'], $r['email'], $subject, $text);
page_start('Reminder', 'reminders');
echo head_row('REMINDER · ' . $r['number'], $r['party_name'], btn(url('reminders'), 'Back to reminders')); ?>
<div class="grid-main"><div class="stack"><section class="card stack msgbox" data-msg-box><h2>1. Check the message</h2><label>Email subject<input value="<?= h($subject) ?>" data-subject></label><label>Message<textarea rows="16" data-text><?= h($text) ?></textarea></label>
<h2>2. Open it and send it yourself</h2><div class="row-actions"><?= $links ?: '<p class="flash warn">There is no phone or email for this client. Add one on the right.</p>' ?></div><p class="hint">These buttons only open the message with the client filled in. Nothing goes out until you press send there.</p></section>
<section class="card stack"><h2>3. Note that you sent it</h2><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="sent"><label class="inline">By<select name="via" class="stagesel"><option>WhatsApp</option><option<?= $r['phone'] === '' ? ' selected' : '' ?>>Email</option><option>Phone call</option></select></label><button class="btn pri" type="submit">I’ve reminded them</button></form></section></div>
<aside class="stack"><section class="card dark stack"><div class="row"><span>Invoice</span><a class="mono" href="<?= h(url('invoice', ['id' => $id])) ?>"><?= h($r['number']) ?></a></div><div class="row"><span>Dated</span><b><?= h(nice_date($r['inv_date'])) ?></b></div><div class="row"><span>Due</span><b><?= h($r['due_date'] ? nice_date($r['due_date']) : 'Not set') ?></b></div><div class="row"><span>When</span><b><?= h(remind_when($r)) ?></b></div><hr><div class="row total"><span>Still due</span><b><?= money((float)$r['balance']) ?></b></div></section>
<?php if (can('parties', 'edit') && party((int)$r['party_id'])): ?><section class="card"><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="contact"><h2>Client’s contact</h2><label>Phone / WhatsApp<input name="phone" value="<?= h($r['phone']) ?>" maxlength="40" inputmode="tel"></label><label>Email<input type="email" name="email" value="<?= h($r['email']) ?>" maxlength="190"></label><div><button class="btn sm" type="submit">Save</button></div></form></section><?php endif; ?>
<?php if ($past): ?><section class="card stack"><h2>Reminded before</h2><ul class="plain"><?php foreach ($past as $x) echo '<li>' . h(date('j M Y, H:i', strtotime($x['sent_at'])) . ' · ' . $x['via'] . ($x['who'] !== '' ? ' · ' . $x['who'] : '')) . '</li>'; ?></ul></section><?php endif; ?></aside></div>
<?php
page_end('msg.js');
