<?php
// Test Mode on or off, in two steps so it can't happen by a stray click. Owner only.
$live = or_live();
$word = $live ? 'TEST' : 'LIVE';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('to') !== $word) { flash('Test mode was already changed. Nothing was done.', 'warn'); redirect('outreach'); } // an old tab
    if (post('word') !== $word) $err = 'Nothing changed. Type ' . $word . ' in capitals to confirm.';
    elseif (!$live && !or_connected()) $err = 'Connect the outreach Gmail first, in Settings.';
    elseif (!$live && (int)or_get('version') < OR_SCRIPT) $err = 'Paste version ' . OR_SCRIPT . ' of the script into the outreach Gmail first.';
    elseif (!$live && or_get('signature') !== '1') $err = 'No signature was found in the Gmail settings of ' . or_get('mailbox') . '. Add it there first.';
    else {
        $n = or_mode(!$live);
        erp_log($live ? 'outreach_test' : 'outreach_live');
        flash(($live ? 'Test mode is on. Emails only come to ' . or_get('inbox') . '.' : 'Test mode is off. From now on, outreach goes to real brands.') . ($n ? ' ' . $n . ' waiting ' . ($n === 1 ? 'email was' : 'emails were') . ' cancelled.' : ''));
        redirect('outreach');
    }
}
$plan = (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE status = 'Planned' AND archived = 0 AND send_on >= CURDATE()")->fetchColumn();
$step = $err !== '' || get_int('step') === 2;
page_start('Test Mode', 'outreach');
echo head_row('OUTREACH', 'Test Mode', btn(url('outreach'), 'Back to Outreach'));
if ($err !== '') echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<section class="card narrow-form stack"><p class="or-mode <?= $live ? 'live' : 'test' ?>">Test Mode is <?= $live ? 'OFF' : 'ON' ?></p>
<?php if ($live): ?><p>Emails go to real brands. If you turn test mode on:</p><ul class="steps"><li>Every email comes only to <b><?= h(or_get('inbox')) ?></b>.</li><li>Your real outreach is kept and comes back when you turn test mode off. No follow-ups go to brands until then.</li><li>Anything waiting to go is cancelled. Scheduled emails are kept, but don’t go while test mode is on.</li></ul>
<?php else: ?><p>Every email comes only to <b><?= h(or_get('inbox') ?: 'your own inbox') ?></b>. No brand gets anything. If you turn test mode off:</p><ul class="steps"><li>Outreach and follow-ups go to <b>real brands</b>, up to <?= (int)or_get('cap') ?> a day, Monday to Friday, <?= h(or_get('from')) ?>:00 to <?= h(or_get('until')) ?>:00.</li><li>Your test emails are hidden and never sent to a brand.</li><li>Anything waiting to go is cancelled, so you start fresh.</li><?php if ($plan): ?><li><b><?= $plan ?> scheduled <?= $plan === 1 ? 'email is' : 'emails are' ?> kept</b> and will go to real brands on their day. <a href="<?= h(url('outreach_planned')) ?>">Check them first</a>.</li><?php endif; ?></ul><?php endif; ?>
<?php if (!$step): ?><p class="hint">Step 1 of 2</p><div><a class="btn<?= $live ? '' : ' danger' ?>" href="<?= h(url('outreach_mode', ['step' => 2])) ?>">Turn test mode <?= $live ? 'on' : 'off' ?>…</a></div>
<?php else: ?><p class="hint">Step 2 of 2</p><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="to" value="<?= $word ?>"><label class="inline">Type <?= $word ?> to confirm<input name="word" size="8" autocomplete="off" required autofocus></label><button class="btn<?= $live ? ' pri' : ' danger' ?>" type="submit">Turn test mode <?= $live ? 'on' : 'off' ?></button><?= btn(url('outreach'), 'Cancel') ?></form><?php endif; ?></section>
<?php
page_end();
