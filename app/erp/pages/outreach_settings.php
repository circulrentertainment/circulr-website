<?php
// Outreach: the Gmail connection, limits, the wording and the do-not-contact list. Owner only.
$err = '';
$NUM = ['gap' => ['Days until each follow-up is due', 1, 60], 'max' => ['Number of follow-ups', 0, 10], 'cap' => ['Most emails per day, follow-ups included', 1, 200], 'from' => ['Send from (hour, 0 to 23)', 0, 23], 'until' => ['Send until (hour)', 1, 24]];
$P = $_SERVER['REQUEST_METHOD'] === 'POST';
$act = $P ? post('act') : '';
if ($act === 'feed_key') {
    $key = 'cot_' . bin2hex(random_bytes(24));
    or_set('feed_key', hash('sha256', $key));
    or_set('feed_seen', '');
    or_log('New import key');
    $_SESSION['outreach_feed_key'] = $key; // shown once
    redirect('outreach_settings');
}
if ($act === 'feed_off') {
    or_set('feed_key', '');
    or_log('Automatic contacts turned off');
    flash('Automatic contacts are off. The old key no longer works. Contacts already added are kept.');
    redirect('outreach_settings');
}
if ($act === 'key') {
    $key = 'cot_' . bin2hex(random_bytes(24));
    or_set('key', hash('sha256', $key));
    or_set('seen', '');
    or_log('New connection key');
    $_SESSION['outreach_key'] = $key; // shown once
    redirect('outreach_settings');
} elseif ($act === 'rules') {
    $v = ['inbox' => or_email(post('inbox', 190)), 'name' => post('name', 80), 'first' => post('first', 60), 'role' => post('role', 60)];
    foreach ($v as $x) if ($x === '') $err = 'Fill in your name, first name, role and a valid inbox address.';
    if ($v['inbox'] !== '' && $v['inbox'] === mb_strtolower(or_get('mailbox'))) $err = 'The test and alert inbox must be a different address from the one that sends.';
    foreach ($NUM as $k => [$l, $lo, $hi]) { $v[$k] = post($k, 5); if (!ctype_digit($v[$k]) || (int)$v[$k] < $lo || (int)$v[$k] > $hi) $err = $l . ' needs to be a number from ' . $lo . ' to ' . $hi . '.'; }
    if (!$err && (int)$v['until'] <= (int)$v['from']) $err = '“Send until” must be later than “Send from”.';
    if (!$err) { foreach ($v as $k => $x) or_set($k, (string)$x); flash('Saved.'); redirect('outreach_settings'); }
} elseif ($act === 'texts') {
    $sub = post('subject', 250); $intro = str_replace("\r\n", "\n", post('intro', 5000));
    $ln = ['line_excl' => post('line_excl', 500), 'line_other' => post('line_other', 500), 'line_pdf' => post('line_pdf', 300)];
    $f = [];
    for ($i = 1; $i <= max(1, (int)or_get('max')); $i++) $f[$i] = str_replace("\r\n", "\n", post('f' . $i, 3000));
    $bad = or_unknown($sub . $intro . implode('', $f) . implode('', $ln));
    if ($sub === '' || $intro === '') $err = 'The subject and first email can’t be empty.';
    elseif ($bad) $err = '{' . $bad[0] . '} isn’t a field. Use one from the list.';
    elseif (preg_match('/\{(manage|attached)\}/', implode('', $ln))) $err = '{manage} and {attached} only work in the first email and the follow-ups.';
    elseif (strpos($intro . implode('', $f), '{manage}') !== false && ($ln['line_excl'] === '' || $ln['line_other'] === '')) $err = 'Fill in both {manage} lines: one for exclusive artists, one for everyone else.';
    elseif (preg_match('/\bexclusive(ly)? (manag|represent)/i', $ln['line_other'])) $err = 'The line for all other artists can’t say you manage them exclusively.';
    else {
        or_set('subject', $sub); or_set('intro', $intro);
        foreach ($ln as $k => $x) or_set($k, $x);
        foreach ($f as $i => $x) q('INSERT INTO outreach_followups (n, body) VALUES (?, ?) ON DUPLICATE KEY UPDATE body = VALUES(body)', [$i, $x]);
        flash('Saved. New emails and follow-ups use this wording from now on.');
        redirect('outreach_settings');
    }
} elseif ($act === 'block') {
    $v = ltrim(mb_strtolower(post('value', 190)), '@');
    if (or_email($v) === '' && !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $v)) $err = 'Type an email address, or a company’s domain such as brand.com.';
    else {
        q('INSERT IGNORE INTO outreach_block (value, why, created_at) VALUES (?, ?, NOW())', [$v, post('why', 250)]);
        $n = q("UPDATE outreach_contacts SET status = 'Do not contact', approved = 0, fu_ready = 0, next_at = NULL, note = 'On the do-not-contact list.' WHERE archived = 0 AND status IN ('Planned','Draft','Emailed','Held','No reply') AND (email = ? OR SUBSTRING_INDEX(email, '@', -1) = ?)", [$v, $v])->rowCount();
        flash($v . ' won’t be emailed.' . ($n ? ' ' . $n . ($n === 1 ? ' outreach' : ' outreaches') . ' stopped.' : '')); redirect('outreach_settings');
    }
} elseif ($act === 'unblock') {
    q('DELETE FROM outreach_block WHERE value = ?', [post('value', 190)]);
    flash('Taken off the list.'); redirect('outreach_settings');
}
$feed = $_SESSION['outreach_feed_key'] ?? '';
unset($_SESSION['outreach_feed_key']);
$key = $_SESSION['outreach_key'] ?? '';
unset($_SESSION['outreach_key']);
$g = function (string $k) use ($err, $act): string { return $err !== '' && isset($_POST[$k]) && in_array($act, ['rules', 'texts'], true) ? post($k, 5000) : or_get($k); };
$ft = q('SELECT n, body FROM outreach_followups')->fetchAll(PDO::FETCH_KEY_PAIR);
$old = q('SELECT * FROM outreach_contacts WHERE archived = 1 ORDER BY brands')->fetchAll();
$log = q('SELECT * FROM outreach_log ORDER BY id DESC LIMIT 200')->fetchAll();
$block = q('SELECT * FROM outreach_block ORDER BY value')->fetchAll();
page_start('Outreach settings', 'outreach');
echo head_row('OUTREACH · ONLY YOU CAN SEE THIS', 'Outreach settings', btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>';
if ($feed !== ''): ?>
<section class="card warn-card stack"><h2>Your import key: copy it now</h2><p>This is shown <b>once</b>. Paste it only into the secure form Claude opens for circulrentertainment.com.</p><code class="key"><?= h($feed) ?></code><p class="hint">Treat it like a password. Don’t send it to anyone or paste it into a chat. All it can do is see which brands have no contact and add people to them.</p></section>
<?php endif;
if ($key !== ''): ?>
<section class="card warn-card stack"><h2>Your connection key: copy it now</h2><p>This is shown <b>once</b>. In the outreach Apps Script, paste it between the quotes on the <b>KEY</b> line near the top. Save, choose <b>connect</b> and click <b>Run</b>.</p><code class="key"><?= h($key) ?></code><p class="hint">Treat it like a password. Don’t send it to anyone or paste it into a chat.</p></section>
<?php endif; ?>
<section class="card stack"><h2>Outreach Gmail</h2>
<p><?= or_connected() ? 'Connected to <b>' . h(or_get('mailbox')) . '</b>. Last heard from ' . h(date('j M Y, H:i', strtotime(or_get('seen')))) . '. Signature: ' . (or_get('signature') === '1' ? 'found.' : '<b>not found</b> in its Gmail settings.') : (or_get('key') === '' ? 'Not connected yet.' : (or_get('seen') === '' ? 'Waiting for the script to connect with the key.' : 'Not heard from since ' . h(date('j M Y, H:i', strtotime(or_get('seen')))) . '. In the outreach Apps Script, choose “connect” and click Run to see what’s wrong.')) ?></p>
<form method="post"<?= or_get('key') !== '' ? ' data-confirm="Make a new key? The old one stops working at once, so you’ll need to paste the new one into the script."' : '' ?>><?= csrf_field() ?><input type="hidden" name="act" value="key"><button class="btn<?= or_get('key') === '' ? ' pri' : '' ?>" type="submit"><?= or_get('key') === '' ? 'Make a connection key' : 'Make a new key' ?></button></form></section>
<section class="card stack"><h2>Automatic contacts</h2>
<p><?= or_get('feed_last') !== '' ? 'On. Last update ' . h(date('j M Y, H:i', strtotime(or_get('feed_seen') ?: 'now'))) . ': ' . h(or_get('feed_last')) . '.' : ((int)or_get('version') >= 9 ? 'On. Waiting for the first contacts.' : 'Not on yet. It needs version 9 of the outreach Gmail script.') ?></p>
<p class="hint">Claude looks up brand contacts in Apollo, Lusha, Hunter, FullEnrich and on the web, and puts them in your private Google Sheet. The outreach Gmail script brings them here. It only adds people to brands you already have. It never sends an email.</p>
<details><summary>Import key (not needed with the Google Sheet)</summary><div class="inline-form"><form method="post"<?= or_get('feed_key') !== '' ? ' data-confirm="Make a new key? The old one stops working at once."' : '' ?>><?= csrf_field() ?><input type="hidden" name="act" value="feed_key"><button class="btn<?= or_get('feed_key') === '' ? ' pri' : '' ?>" type="submit"><?= or_get('feed_key') === '' ? 'Make an import key' : 'Make a new import key' ?></button></form><?php if (or_get('feed_key') !== ''): ?>
<form method="post" data-confirm="Turn off automatic contacts?"><?= csrf_field() ?><input type="hidden" name="act" value="feed_off"><button class="btn" type="submit">Turn off</button></form><?php endif; ?></div></details></section>
<section class="card stack"><h2>Sending</h2><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="rules"><div class="fields">
<label>Test and alert inbox<input name="inbox" type="email" value="<?= h($g('inbox')) ?>" required></label><label>Sender name<input name="name" value="<?= h($g('name')) ?>" required></label>
<label>Your first name<input name="first" value="<?= h($g('first')) ?>" required></label><label>Your role<input name="role" value="<?= h($g('role')) ?>" required></label>
<?php foreach ($NUM as $k => [$l, $lo, $hi]) echo '<label>' . h($l) . '<input name="' . $k . '" type="number" min="' . $lo . '" max="' . $hi . '" value="' . h($g($k)) . '" required></label>'; ?></div>
<p class="hint">Emails to brands go out Monday to Friday, India time, a few every 5 minutes. Test emails go at any time.</p><div><button class="btn pri" type="submit">Save</button></div></form></section>
<section class="card stack" id="words"><h2>Email wording</h2><form method="post" class="stack" data-orwords><label>Load a wording file from Claude<input type="file" accept=".json,application/json" data-orwfile></label><p class="hint" data-orwsay role="status">It fills the boxes below. Nothing changes until you click Save.</p><?= csrf_field() ?><input type="hidden" name="act" value="texts">
<label>Subject<input name="subject" value="<?= h($g('subject')) ?>" maxlength="250" required></label><label>First email<textarea name="intro" rows="13" maxlength="5000" required><?= h($g('intro')) ?></textarea></label>
<label>{manage} for your exclusive artists<textarea name="line_excl" rows="2" maxlength="500"><?= h($g('line_excl')) ?></textarea></label><label>{manage} for all other artists<textarea name="line_other" rows="2" maxlength="500"><?= h($g('line_other')) ?></textarea></label>
<label>{attached}, left out when the artist has no profile PDF<input name="line_pdf" value="<?= h($g('line_pdf')) ?>" maxlength="300"></label>
<?php for ($i = 1; $i <= max(1, (int)or_get('max')); $i++) echo '<label>Follow-up ' . $i . '<textarea name="f' . $i . '" rows="5" maxlength="3000">' . h($err !== '' && $act === 'texts' ? post('f' . $i, 3000) : ($ft[$i] ?? '')) . '</textarea></label>'; ?>
<details><summary>Fields you can use</summary><p class="hint"><b>{first}</b> their first name · <b>{brand}</b> · <b>{category}</b> · <b>{artist}</b> full name · <b>{artistFirst}</b> first name · <b>{act}</b> such as stand-up comedian · <b>{fit}</b> why a good fit · <b>{reach}</b> the followers sentence · <b>{audience}</b> · <b>{past}</b> past work with brands in the same category, if there is any · <b>{she}</b> <b>{her}</b> <b>{their}</b> the right word for each artist · <b>{me}</b> your first name · <b>{role}</b> · <b>{manage}</b> the exclusive or non-exclusive line · <b>{attached}</b> the profile PDF line</p></details>
<p class="hint">“on Instagram” and “on YouTube” become links to the artist’s profiles by themselves. In first emails, “Circulr Entertainment” links to your website and the artist’s name to their Instagram, or YouTube if they have no Instagram link.</p><div><button class="btn pri" type="submit">Save</button></div></form></section>
<section class="card stack"><h2>Do not contact</h2><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="block"><label class="inline">Email or domain<input name="value" maxlength="190" required></label><label class="inline">Why<input name="why" maxlength="250"></label><button class="btn sm" type="submit">Add</button></form>
<?php if ($block): ?><div class="tw"><table class="t"><tbody><?php foreach ($block as $b) echo '<tr><th scope="row">' . h($b['value']) . '</th><td>' . h($b['why']) . '</td><td><form method="post" data-confirm="' . h('Allow emails to ' . $b['value'] . ' again?') . '">' . csrf_field() . '<input type="hidden" name="act" value="unblock"><input type="hidden" name="value" value="' . h($b['value']) . '"><button class="linkbtn small" type="submit">Take off</button></form></td></tr>'; ?></tbody></table></div><?php endif; ?></section>
<section class="card stack"><h2>Records</h2><details><summary>Activity (latest <?= count($log) ?>)</summary><div class="tw or-box"><table class="t"><tbody><?php foreach ($log as $r) echo '<tr><td class="nowrap">' . h(date('j M Y, H:i', strtotime($r['at']))) . '</td><td>' . h($r['what']) . ($r['test'] ? ' <span class="chip">Test</span>' : '') . '</td><td>' . h($r['who']) . '</td><td>' . h($r['detail']) . '</td></tr>'; ?></tbody></table></div></details>
<?php if ($old): ?><details><summary>Archived emails (<?= count($old) ?>)</summary><p class="hint">Written before Start Outreach and never sent to a brand. Kept only for reference.</p><div class="tw or-box"><table class="t"><tbody><?php foreach ($old as $r) echo '<tr><th scope="row"><a href="' . h(url('outreach_contact', ['id' => $r['id']])) . '">' . h($r['brands']) . '</a></th><td>' . h($r['artist_name']) . '</td><td>' . h($r['email']) . '</td></tr>'; ?></tbody></table></div></details><?php endif; ?></section>
<?php
page_end(['outreach.js']);
