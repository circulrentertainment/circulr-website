<?php
// Brand outreach: who to approve, who has been emailed and who replied. Owner only (lib/access.php).
$TABS = ['approve' => ['To approve', "status = 'Draft'"], 'going' => ['In progress', "status IN ('Sending','Emailed')"], 'replies' => ['Replies', "status IN ('Replied','You took over')"],
    'backup' => ['Backups', "status = 'Backup'"], 'stopped' => ['Stopped', "status IN ('No reply','Bounced','Held','Do not contact')"], 'all' => ['Everyone', '1 = 1'], 'log' => ['History', '']];
$tab = isset($TABS[$_GET['t'] ?? '']) ? $_GET['t'] : 'approve';
$s = clean_text($_GET['s'] ?? '', 80);
$here = ['t' => $tab] + ($s !== '' ? ['s' => $s] : []);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'approve' || $act === 'unapprove') {
        $n = 0; $bad = '';
        foreach (array_slice(array_filter((array)($_POST['ids'] ?? []), 'is_scalar'), 0, 500) as $id) {
            $c = or_contact((int)$id);
            if (!$c || $c['status'] !== 'Draft') continue;
            $why = $act === 'approve' ? or_problem($c) : '';
            if ($why !== '') { $bad = $c['brands'] . ': ' . $why; continue; }
            or_update((int)$c['id'], ['approved' => $act === 'approve' ? 1 : 0], 'Draft');
            $n++;
        }
        if ($bad !== '') flash('Not approved. ' . $bad, 'warn');
        elseif (!$n) flash('Tick at least one contact first.', 'warn');
        else flash($n . ($n === 1 ? ' email' : ' emails') . ($act === 'approve' ? ' approved. ' . or_get('per_artist') . ' new per artist goes out each ' . (or_live() ? 'working day.' : 'test run.') : ' no longer approved.'));
    } elseif ($act === 'run') {
        if (or_get('key') === '') { flash('Connect the outreach Gmail first.', 'warn'); redirect('outreach_settings'); }
        or_set('wanted', '1');
        flash(or_live() ? 'Asked. Replies are checked, and anything due is sent, within about 5 minutes.' : 'Test run asked for. It starts within about 5 minutes, and every email goes to ' . or_get('inbox') . '.');
    } elseif ($act === 'pause') {
        or_set('paused', or_paused() ? '0' : '1');
        or_log(or_paused() ? 'Paused' : 'Started again');
        flash(or_paused() ? 'Paused. Nothing is sent. Replies are still checked.' : 'Sending is on again.');
    }
    redirect('outreach', $here);
}
$W = $s !== '' ? ' AND (c.brands LIKE ? OR c.first_name LIKE ? OR c.email LIKE ? OR a.name LIKE ?)' : '';
$args = $s !== '' ? array_fill(0, 4, '%' . addcslashes($s, '%_\\') . '%') : [];
$FROM = ' FROM outreach_contacts c JOIN outreach_artists a ON a.id = c.artist_id WHERE ';
$counts = [];
foreach ($TABS as $k => $t) if ($t[1] !== '') $counts[$k] = (int)q('SELECT COUNT(*)' . $FROM . $t[1] . $W, $args)->fetchColumn();
$live = or_live();
$t = $live ? 0 : 1;
$emailed = (int)q('SELECT COUNT(*) FROM outreach_contacts WHERE test = ? AND sent_at IS NOT NULL', [$t])->fetchColumn();
$replied = (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE test = ? AND status IN ('Replied','You took over')", [$t])->fetchColumn();
$approved = (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE status = 'Draft' AND approved = 1")->fetchColumn();
$week = (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE test = ? AND status = 'Emailed' AND next_at <= CURDATE() + INTERVAL 7 DAY", [$t])->fetchColumn();

page_start('Outreach', 'outreach');
echo head_row('BRANDS · ONLY YOU CAN SEE THIS', 'Outreach',
    btn(url('outreach_brands'), 'Brands & add contacts') . btn(url('outreach_settings'), 'Settings')
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="run"><button class="btn pri" type="submit">' . ($live ? 'Check and send now' : 'Run a test') . '</button></form>');
echo or_state_card();
?>
<section class="kpis">
<div class="kpi dark"><div class="lab">Approved, waiting to go</div><div class="val"><?= $approved ?></div><div class="sub"><?= $counts['approve'] && $s === '' ? $counts['approve'] - $approved . ' more to look at' : 'New emails' ?></div></div>
<div class="kpi"><div class="lab"><?= $live ? 'Contacts emailed' : 'Contacts tested' ?></div><div class="val"><?= $emailed ?></div><div class="sub"><?= $live ? or_sent_today() . ' emails sent today' : 'Test emails, sent only to you' ?></div></div>
<div class="kpi"><div class="lab">Replies</div><div class="val acc"><?= $replied ?></div><div class="sub"><?= $emailed ? round(100 * $replied / $emailed) . '% of contacts emailed' : '—' ?></div></div>
<div class="kpi"><div class="lab">Follow-ups due</div><div class="val"><?= $week ?></div><div class="sub">In the next 7 days</div></div>
</section>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach"><input type="hidden" name="t" value="<?= h($tab) ?>">
<?php foreach ($TABS as $k => $x) echo '<a class="pill' . ($k === $tab ? ' on' : '') . '" href="' . h(url('outreach', ['t' => $k] + ($s !== '' ? ['s' => $s] : []))) . '">' . h($x[0]) . (isset($counts[$k]) ? ' (' . $counts[$k] . ')' : '') . '</a>'; ?>
<label class="inline"><span class="sr">Search</span><input name="s" value="<?= h($s) ?>" placeholder="Brand, person or email"></label><button class="btn sm" type="submit">Search</button></form>
<?php if ($tab === 'log'):
    $log = q('SELECT * FROM outreach_log ORDER BY id DESC LIMIT 300')->fetchAll(); ?>
<section class="card flush"><?php if (!$log): ?><p class="empty">Nothing has happened yet.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">When</th><th scope="col">What</th><th scope="col">Who</th><th scope="col">Details</th></tr></thead><tbody>
<?php foreach ($log as $r) echo '<tr><td class="nowrap">' . h(date('j M Y, H:i', strtotime($r['at']))) . '</td><td>' . h($r['what']) . ($r['test'] ? ' <span class="chip">Test</span>' : '') . '</td><td>' . ($r['contact_id'] ? '<a href="' . h(url('outreach_contact', ['id' => $r['contact_id']])) . '">' . h($r['who']) . '</a>' : h($r['who'])) . '</td><td>' . h($r['detail']) . '</td></tr>'; ?>
</tbody></table></div><?php endif; ?></section>
<?php page_end(); return; endif;
$rows = q('SELECT c.*, a.name artist' . $FROM . $TABS[$tab][1] . $W . ' ORDER BY ' . ($tab === 'replies' ? 'c.reply_at DESC' : ($tab === 'going' ? 'c.next_at, c.id' : 'c.approved DESC, c.id')) . ' LIMIT 500', $args)->fetchAll();
$tick = $tab === 'approve';
if ($tick) echo '<form method="post">' . csrf_field(); ?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $s !== '' ? 'No matches.' : ['approve' => 'Nothing to approve. Add contacts under “Brands & add contacts”.', 'going' => 'Nobody has been emailed yet.', 'replies' => 'No replies yet. They show up here, and you get an email.', 'backup' => 'No backups.', 'stopped' => 'Nobody here.', 'all' => 'No contacts yet. Connect the outreach Gmail in Settings to copy them from your sheet.'][$tab] ?></p><?php else: ?>
<?php if ($tick): ?><div class="bulk"><label class="check"><input type="checkbox" data-checkall> Select all</label><button class="btn sm pri" type="submit" name="act" value="approve">Approve ticked</button><button class="btn sm" type="submit" name="act" value="unapprove">Take approval off</button></div><?php endif; ?>
<div class="tw"><table class="t"><thead><tr><?= $tick ? '<th scope="col"><span class="sr">Select</span></th>' : '' ?><th scope="col">Brand</th><th scope="col">Person</th><th scope="col">Artist</th><th scope="col">Status</th><th scope="col"><?= $tab === 'replies' ? 'Reply' : ($tick || $tab === 'backup' ? 'Note' : 'Progress') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): $to = h(url('outreach_contact', ['id' => $r['id']])); ?>
<tr><?= $tick ? '<td><input type="checkbox" name="ids[]" value="' . (int)$r['id'] . '" aria-label="' . h('Select ' . $r['brands'] . ', ' . $r['email']) . '"></td>' : '' ?>
<th scope="row"><a href="<?= $to ?>"><?= h($r['brands']) ?></a><br><span class="muted small"><?= h($r['category']) ?></span></th>
<td><?= h($r['first_name']) ?><br><span class="muted small"><?= h($r['email']) ?></span></td><td><?= h($r['artist']) ?></td><td><?= or_chip($r) ?></td>
<td class="small"><?php
if ($tab === 'replies') echo ($r['reply_at'] ? h(date('j M, H:i', strtotime($r['reply_at']))) . '<br>' : '') . h($r['reply_text'] ? mb_strimwidth(preg_replace('/\s+/', ' ', $r['reply_text']), 0, 160, '…') : $r['note']);
elseif ($r['sent_at']) echo h('Emailed ' . date('j M', strtotime($r['sent_at'])) . ' · ' . $r['followups'] . ' of ' . or_get('max') . ' follow-ups') . ($r['next_at'] ? '<br>Next: ' . ($live ? h(date('j M', strtotime($r['next_at']))) : 'in the next test run') : '') . ($r['note'] !== '' ? '<br>' . h($r['note']) : '');
else echo h($r['note']);
?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
if ($tick) echo '</form>';
page_end();
