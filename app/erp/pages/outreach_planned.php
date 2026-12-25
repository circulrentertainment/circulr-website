<?php
// Emails written ahead for one brand each, waiting for their day. Owner only.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'load') {
        $f = $_FILES['file'] ?? null;
        $good = is_array($f) && is_string($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 1000000;
        $r = $good ? or_planned_load($f['tmp_name'], in_array(post('how'), ['mine', 'all'], true) ? post('how') : 'keep') : ['error' => 'Choose the .csv file first.'];
        if (isset($r['error'])) flash($r['error'], 'err');
        else flash($r['new'] . ($r['new'] === 1 ? ' email' : ' emails') . ' scheduled.' . ($r['brands'] ? ' ' . $r['brands'] . ' new ' . ($r['brands'] === 1 ? 'brand' : 'brands') . ' added.' : '') . ($r['people'] ? ' ' . $r['people'] . ' new ' . ($r['people'] === 1 ? 'contact' : 'contacts') . ' added.' : '')
            . ($r['changed'] ? ' ' . $r['changed'] . ($r['changed'] === 1 ? ' email has' : ' emails have') . ' the new words.' : '') . ($r['edited'] ? ' Not changed, because you edited ' . (count($r['edited']) === 1 ? 'it' : 'them') . ' by hand: ' . implode(', ', $r['edited']) . '.' : '')
            . ($r['had'] ? ' ' . $r['had'] . ' already here, so ' . ($r['had'] === 1 ? 'its words weren’t' : 'their words weren’t') . ' changed.' : '') . ($r['bad'] ? ' Not loaded: ' . implode(', ', array_slice($r['bad'], 0, 20)) . '.' : ''), $r['bad'] || $r['edited'] ? 'warn' : 'ok');
    } elseif ($act === 'move' || $act === 'stop') {
        $ids = array_map('intval', array_slice(array_filter((array)($_POST['ids'] ?? []), 'is_scalar'), 0, 500));
        $day = or_day(post('day', 10)); $n = 0;
        if (!$ids) flash('Tick at least one email first.', 'warn');
        elseif ($act === 'move' && $day === '') flash('Choose a weekday, from today on. Nothing goes at weekends.', 'warn');
        else {
            foreach ($ids as $id) if (($c = or_contact($id)) && !$c['archived'] && or_update($id, $act === 'move' ? ['send_on' => $day] : ['status' => 'Held', 'approved' => 0, 'note' => 'You cancelled this before it went.'], 'Planned')) { $n++; or_log($act === 'move' ? 'Moved to ' . date('j M Y', strtotime($day)) : 'Stopped', $c); }
            flash($n . ($n === 1 ? ' email ' : ' emails ') . ($act === 'move' ? 'moved to ' . date('l j F', strtotime($day)) . '.' : 'stopped. You can schedule them again from their own page.'));
        }
    }
    redirect('outreach_planned');
}
or_planned_fill();
$rows = q("SELECT * FROM outreach_contacts WHERE archived = 0 AND send_on IS NOT NULL AND (status = 'Planned' OR (status = 'Held' AND sent_at IS NULL)) ORDER BY status = 'Held', send_on, artist_name, brands")->fetchAll();
$who = [];
foreach (q('SELECT email, name, title FROM outreach_people WHERE email IS NOT NULL')->fetchAll() as $p) $who[$p['email']] = $p;
$wait = array_filter($rows, function ($c) { return $c['status'] === 'Planned'; });
page_start('Scheduled Emails', 'outreach');
echo head_row('OUTREACH', 'Scheduled Emails', btn(url('outreach'), 'Back to Outreach'));
echo or_state_card();
if ($wait) echo '<div class="flash ' . (or_live() ? 'info' : 'warn') . '">' . (or_live() ? 'Test mode is off, so these go to real brands on their day, from ' . h(or_get('from')) . ':00. Until then you can open any of them and change it.' : 'Test mode is on, so none of these will go yet. Check and edit them, then <a href="' . h(url('outreach_mode')) . '">turn test mode off</a> before their day.') . '</div>';
?>
<section class="card flush"><div class="card-h"><h2>Emails waiting for their day</h2></div>
<?php if (!$rows): ?><p class="empty">Nothing is scheduled.</p><?php else: ?>
<form method="post" data-orpl><?= csrf_field() ?>
<div class="or-row or-delbar"><button class="btn sm" type="button" data-tick="all">Select all <?= count($rows) ?></button><button class="btn sm" type="button" data-tick="">Clear</button><label class="inline">New day<input type="date" name="day" min="<?= date('Y-m-d') ?>"></label><button class="btn sm" type="submit" name="act" value="move">Move to this day</button><button class="btn sm" type="submit" name="act" value="stop">Don’t send</button><span data-n role="status"></span></div>
<div class="tw"><table class="t or-t"><thead><tr><th scope="col"><span class="sr">Select</span></th><th scope="col">Brand</th><th scope="col">Artist</th><th scope="col">Goes to</th><th scope="col">Goes on</th><th scope="col">Status</th><th scope="col"><span class="sr">Edit</span></th></tr></thead><tbody>
<?php foreach ($rows as $c): $p = $who[$c['email']] ?? null; $to = h(url('outreach_contact', ['id' => $c['id']])); $n = count(or_brands((string)$c['cc'])); ?>
<tr><td><?= $c['status'] === 'Planned' ? '<input type="checkbox" name="ids[]" value="' . (int)$c['id'] . '" aria-label="' . h('Select ' . $c['brands'] . ' for ' . $c['artist_name']) . '">' : '' ?></td><th scope="row"><a href="<?= $to ?>"><?= h($c['brands']) ?></a><div class="small muted"><?= h($c['category']) ?></div></th><td><?= h($c['artist_name']) ?></td>
<td><?= $c['email'] === '' ? '<b>No contact yet</b>' : ($p && $p['name'] !== '' ? h($p['name']) . ($p['title'] !== '' ? ', ' . h($p['title']) : '') . '<br>' : '') . '<span class="small">' . h($c['email']) . ($n ? ' and ' . $n . ' in CC' : '') . '</span>' ?></td>
<td class="nowrap"><?= h(date('D j M Y', strtotime($c['send_on']))) ?></td><td><?= or_chip($c) ?><?= $c['note'] !== '' ? '<div class="small muted or-n">' . h($c['note']) . '</div>' : '' ?></td><td><a class="btn sm" href="<?= $to ?>"><?= $c['status'] === 'Planned' ? 'Edit' : 'Open' ?></a></td></tr>
<?php endforeach; ?></tbody></table></div></form><?php endif; ?></section>
<section class="card"><details<?= $rows ? '' : ' open' ?>><summary>Load written emails from a file</summary><form method="post" enctype="multipart/form-data" class="inline-form or-pad"><?= csrf_field() ?><input type="hidden" name="act" value="load"><label class="inline">File (.csv)<input type="file" name="file" accept=".csv,text/csv" required></label><label class="inline">Emails already here<select name="how"><option value="mine">Update, except ones I edited</option><option value="all">Update all, even ones I edited</option><option value="keep">Leave them as they are</option></select></label><button class="btn pri" type="submit">Load and schedule</button></form><p class="hint">New brands and contacts in the file are added too. Emails that have already been sent never change.</p></details></section>
<?php
page_end(['outreach.js']);
