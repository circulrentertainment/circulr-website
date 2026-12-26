<?php
// Outreach home: start one, send follow-ups, and see everything that has been sent. Owner only (lib/access.php).
$max = (int)or_get('max');
$live = or_live();
$t = $live ? 0 : 1;
$VIEWS = ['' => 'Latest', 'brand' => 'Brands', 'category' => 'Categories', 'artist' => 'Artists'];
$STATES = ['due' => 'Follow-up due', 'going' => 'No reply yet', 'replied' => 'Replied', 'wait' => 'Waiting to go', 'ended' => 'Finished, no reply', 'stopped' => 'Stopped or not sent', 'bounced' => 'Not delivered'];
$v = isset($VIEWS[$_GET['v'] ?? '']) ? (string)($_GET['v'] ?? '') : '';
$f = array_filter(['v' => $v, 's' => clean_text($_GET['s'] ?? '', 80), 'a' => clean_text($_GET['a'] ?? '', 120), 'c' => clean_text($_GET['c'] ?? '', 60), 'st' => isset($STATES[$_GET['st'] ?? '']) ? $_GET['st'] : ''], 'strlen');
$fu = min($max, get_int('fu'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'follow') {
        $n = 0; $k = (int)post('n');
        foreach (array_slice(array_filter((array)($_POST['ids'] ?? []), 'is_scalar'), 0, 500) as $id) {
            $c = or_contact((int)$id);
            // Still the same follow-up, so an old tab can't send the next one early
            if ($c && !$c['archived'] && (int)$c['test'] === $t && (int)$c['followups'] + 1 === $k && $k <= $max && !$c['fu_ready'] && or_artist((int)$c['artist_id']) && or_update((int)$c['id'], ['fu_ready' => 1], 'Emailed')) $n++;
        }
        flash($n ? 'Follow-up ' . $k . ' is on its way to ' . $n . ($n === 1 ? ' brand' : ' brands') . '. Replies are checked once more first, so anyone who has answered is left out.' : 'Tick at least one brand first.', $n ? 'ok' : 'warn');
        redirect('outreach', $n ? [] : ['fu' => $k]);
    }
    if ($act === 'delete') {
        $ids = array_filter((array)($_POST['ids'] ?? []), 'is_scalar');
        $n = or_contact_bin(array_slice($ids, 0, 500), $t);
        $left = count(array_unique($ids)) - $n;
        flash(!$ids ? 'Tick at least one email first.' : $n . ($n === 1 ? ' email' : ' emails') . ' moved to the Bin.' . ($n ? ' No more follow-ups go out for ' . ($n === 1 ? 'it.' : 'them.') : '') . ($left ? ' ' . $left . ' couldn’t be moved just now.' : ''), $n && !$left ? 'ok' : 'warn');
        redirect('outreach', post('n') !== '' ? ['fu' => (int)post('n')] : $f);
    }
    if ($act === 'pause') {
        or_set('paused', or_paused() ? '0' : '1');
        or_log(or_paused() ? 'Paused' : 'Started again');
        flash(or_paused() ? 'Paused. Nothing is sent. Replies are still checked.' : 'Sending is on again.');
    } elseif ($act === 'cancel') {
        $n = q("UPDATE outreach_contacts SET status = 'Held', approved = 0, note = 'You cancelled this before it went.' WHERE archived = 0 AND test = ? AND status = 'Draft' AND approved = 1", [$t])->rowCount();
        $n += q('UPDATE outreach_contacts SET fu_ready = 0 WHERE archived = 0 AND test = ? AND fu_ready = 1', [$t])->rowCount();
        or_log('Cancelled before sending', null, $n . ' emails');
        flash($n . ($n === 1 ? ' email' : ' emails') . ' cancelled.');
    } elseif ($act === 'check') {
        or_set('wanted', '1');
        q('UPDATE outreach_contacts SET talk_at = \'2000-01-01\' WHERE talk_at IS NOT NULL AND ' . TALK_OF, [$t]);
        flash('Replies are checked within about 5 minutes.');
    }
    redirect('outreach', $f);
}
$rows = q('SELECT * FROM outreach_contacts WHERE archived = 0 AND test = ? ORDER BY id DESC', [$t])->fetchAll();
$when = []; // contact => follow-up => when it went
foreach (q("SELECT contact_id, what, at FROM outreach_log WHERE what LIKE 'Follow-up %' ORDER BY id")->fetchAll() as $l) $when[(int)$l['contact_id']][(int)substr($l['what'], 10)] = $l['at'];
$gone = array_diff(array_unique(array_column($rows, 'artist_id')), q('SELECT id FROM outreach_artists')->fetchAll(PDO::FETCH_COLUMN));
$today = date('Y-m-d');
$open = function (array $c) use ($max, $gone): bool { return $c['status'] === 'Emailed' && !$c['fu_ready'] && (int)$c['followups'] < $max && !in_array($c['artist_id'], $gone); };
$due = function (array $c) use ($open, $today): bool { return $open($c) && $c['next_at'] !== null && $c['next_at'] <= $today; };
$ready = array_fill(1, max(1, $max), []);
foreach ($rows as $c) if ($open($c)) $ready[(int)$c['followups'] + 1][] = $c;
foreach ($ready as &$l) usort($l, function ($a, $b) { return strcmp((string)$a['next_at'], (string)$b['next_at']) ?: strcasecmp($a['brands'], $b['brands']); });
unset($l);
$dueN = count(array_filter($rows, $due));
$sent = array_filter($rows, function ($c) { return $c['sent_at'] !== null; });
$nB = (int)q('SELECT COUNT(*) FROM outreach_brands')->fetchColumn();
$need = count(array_filter(q('SELECT * FROM outreach_artists')->fetchAll(), 'or_missing'));
$nA = (int)q('SELECT COUNT(*) FROM outreach_artists')->fetchColumn();
$card = function (string $r, string $title, string $sub, string $cls = ''): string { return '<a class="or-go' . $cls . '" href="' . h(url($r)) . '"><b>' . h($title) . '</b><span>' . h($sub) . '</span></a>'; };

page_start('Outreach', 'outreach');
echo head_row('BRANDS · ONLY YOU CAN SEE THIS', 'Outreach', btn(url('outreach_results'), 'Results') . btn(url('outreach_settings'), 'Settings'));
echo or_state_card();
or_planned_fill();
$plan = q("SELECT COUNT(*) n, MIN(send_on) d, SUM(email = '') e FROM outreach_contacts WHERE status = 'Planned' AND archived = 0 AND send_on >= CURDATE()")->fetch();
if ($plan['n']) echo '<div class="flash info or-state"><span><b>' . $plan['n'] . ($plan['n'] == 1 ? ' email is' : ' emails are') . ' scheduled.</b> The first ' . h('is for ' . date('l j F', strtotime($plan['d']))) . '.' . ($plan['e'] ? ' ' . $plan['e'] . ' still ' . ($plan['e'] == 1 ? 'needs' : 'need') . ' a contact.' : '') . ($live ? '' : ' Nothing goes while test mode is on.') . '</span>' . btn(url('outreach_planned'), 'See and edit') . '</div>';
?>
<nav class="or-gos" aria-label="Outreach"><?= $card('outreach_start', 'Start Outreach', 'Pick an artist and brands, then send', ' pri')
    . $card('outreach_planned', 'Scheduled Emails', $plan['n'] ? $plan['n'] . ' waiting for their day' : 'Load, edit and schedule emails')
    . $card('outreach_replies', 'Replies', ($todo = talk_todo()) ? $todo . ($todo === 1 ? ' needs you' : ' need you') : 'What brands wrote back')
    . $card('outreach_brands', 'Brand & Category Manager', $nB . ' brands in ' . count(or_all_cats()) . ' categories')
    . $card('outreach_artists', 'Manage Artists', $nA . ' artists' . ($need ? ', ' . $need . ' need details' : ''))
    . $card('outreach_mode', $live ? 'Test Mode is OFF' : 'Test Mode is ON', $live ? 'Emails go to real brands. Change' : 'Emails only come to you. Change', $live ? ' live' : ' test') ?></nav>
<?php if ($sent && $max): ?>
<section class="card stack" id="followups"><div class="or-h"><h2>Follow-ups</h2><p class="hint"><?= $dueN ? '<b class="or-due">' . $dueN . ' due now.</b> ' : 'None due today. ' ?>Each one is due <?= (int)or_get('gap') ?> days after the last email, if there’s no reply.</p></div>
<div class="or-fus"><?php for ($i = 1; $i <= $max; $i++) { $d = count(array_filter($ready[$i], $due)); $l = count($ready[$i]) - $d; echo '<a class="or-fu' . ($i === $fu ? ' on' : '') . ($d ? ' has' : '') . '"' . ($i === $fu ? ' aria-current="true"' : '') . ' href="' . h(url('outreach', $i === $fu ? [] : ['fu' => $i])) . '#followups"><b>Follow-up ' . $i . '</b><span>' . ($d ? $d . ' due' : '') . ($d && $l ? ', ' : '') . ($l ? $l . ' later' : (!$d ? 'None waiting' : '')) . '</span></a>'; } ?></div>
<?php if ($fu): $list = $ready[$fu]; ?>
<?php if (!$list): ?><p class="hint">No brand is waiting for follow-up <?= $fu ?>.</p><?php else: ?>
<form method="post" class="stack" data-orfu><?= csrf_field() ?><input type="hidden" name="act" value="follow"><input type="hidden" name="n" value="<?= $fu ?>">
<div class="or-row"><button class="btn sm" type="button" data-tick="due">Select all due</button><button class="btn sm" type="button" data-tick="all">Select all <?= count($list) ?></button><button class="btn sm" type="button" data-tick="">Clear</button></div>
<div class="tw or-box"><table class="t"><thead><tr><th scope="col"><span class="sr">Select</span></th><th scope="col">Brand</th><th scope="col">Artist</th><th scope="col">Goes to</th><th scope="col">Last email</th><th scope="col">Due</th></tr></thead><tbody>
<?php foreach ($list as $c): $last = $when[(int)$c['id']][(int)$c['followups']] ?? $c['sent_at']; $n = count(or_brands((string)$c['cc'])); ?>
<tr<?= $due($c) ? ' data-due' : '' ?>><td><input type="checkbox" name="ids[]" value="<?= (int)$c['id'] ?>" aria-label="<?= h('Follow up with ' . $c['brands'] . ' for ' . $c['artist_name']) ?>"></td><th scope="row"><a href="<?= h(url('outreach_contact', ['id' => $c['id']])) ?>"><?= h($c['brands']) ?></a></th><td><?= h($c['artist_name']) ?></td><td><?= h($c['email']) ?><?= $n ? '<br><span class="muted small">and ' . $n . ' in CC</span>' : '' ?></td><td class="nowrap"><?= h(date('j M', strtotime($last))) ?></td><td class="nowrap"><?= $due($c) ? '<span class="chip s-overdue">Due</span>' : h(date('j M', strtotime($c['next_at'] ?: 'now'))) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<div class="or-row"><button class="btn pri" type="submit" data-sendfu>Send Follow Up</button><button class="btn danger" type="submit" name="act" value="delete" data-del>Delete</button><span data-n role="status"></span></div>
<details><summary>See what follow-up <?= $fu ?> says</summary><div class="mailview"><?php $a = or_artist((int)$list[0]['artist_id']); echo or_preview(or_fill((string)q('SELECT body FROM outreach_followups WHERE n = ?', [$fu])->fetchColumn(), $list[0], $a), or_links($a)); ?></div><p class="hint">Shown for <?= h($list[0]['brands']) ?>. Change the wording in <a href="<?= h(url('outreach_settings')) ?>#words">Settings</a>.</p></details></form>
<?php endif; endif; ?></section>
<?php endif;
// ---------- history ----------
$artists = array_unique(array_column($rows, 'artist_name')); natcasesort($artists);
$cats = array_filter(array_unique(array_column($rows, 'category')), 'strlen'); natcasesort($cats);
$is = function (array $c, string $s) use ($due): bool {
    switch ($s) {
        case 'due': return $due($c);
        case 'going': return $c['status'] === 'Emailed';
        case 'replied': return in_array($c['status'], ['Replied', 'You took over'], true);
        case 'wait': return in_array($c['status'], ['Planned', 'Draft', 'Sending'], true) || $c['fu_ready'];
        case 'ended': return $c['status'] === 'No reply';
        case 'bounced': return $c['status'] === 'Bounced';
        default: return in_array($c['status'], ['Held', 'Do not contact'], true);
    }
};
$show = array_filter($rows, function ($c) use ($f, $is) {
    return (!isset($f['a']) || $c['artist_name'] === $f['a']) && (!isset($f['c']) || $c['category'] === $f['c']) && (!isset($f['st']) || $is($c, $f['st']))
        && (!isset($f['s']) || mb_stripos($c['brands'] . ' ' . $c['artist_name'] . ' ' . $c['category'] . ' ' . $c['email'] . ' ' . $c['cc'] . ' ' . $c['first_name'], $f['s']) !== false);
});
$groups = [];
foreach ($show as $c) foreach ($v === 'brand' ? or_brands($c['brands']) : [$v === 'category' ? ($c['category'] ?: 'No category') : ($v === 'artist' ? $c['artist_name'] : '')] as $g) $groups[$g][] = $c;
uksort($groups, 'strnatcasecmp');
$sel = function (string $k, string $all, array $opts) use ($f): string {
    $o = '<option value="">' . h($all) . '</option>';
    foreach ($opts as $x => $l) $o .= '<option value="' . h((string)$x) . '"' . (($f[$k] ?? '') === (string)$x ? ' selected' : '') . '>' . h($l) . '</option>';
    return '<select name="' . $k . '" aria-label="' . h($all) . '" data-autosubmit>' . $o . '</select>';
};
$cols = 8 - ($v !== '' ? 1 : 0);
?>
<section class="card flush" id="history"><div class="card-h or-hist"><h2>Outreach history</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="check"><button class="btn sm" type="submit">Check for replies now</button></form></div>
<?php if (!$rows): ?><p class="empty">Nothing sent yet. Your first outreach shows up here, with its follow-ups and replies. <a href="<?= h(url('outreach_start')) ?>">Start Outreach</a></p><?php else: ?>
<div class="or-tools"><div class="filters" aria-label="Group by"><?php foreach ($VIEWS as $k => $l) echo '<a class="pill' . ($k === $v ? ' on' : '') . '" href="' . h(url('outreach', array_filter(['v' => $k] + $f, 'strlen'))) . '#history">' . h($k === '' ? $l : 'By ' . ['brand' => 'brand', 'category' => 'category', 'artist' => 'artist'][$k]) . '</a>'; ?></div>
<form class="filters" method="get" action="/erp/#history"><input type="hidden" name="p" value="outreach"><input type="hidden" name="v" value="<?= h($v) ?>"><?= $sel('a', 'All artists', array_combine($artists, $artists)) . $sel('c', 'All categories', array_combine($cats, $cats)) . $sel('st', 'Any status', $STATES) ?>
<label class="inline"><span class="sr">Search</span><input name="s" type="search" value="<?= h($f['s'] ?? '') ?>" placeholder="Search"></label><button class="btn sm" type="submit">Search</button><?php if (array_diff_key($f, ['v' => 1])) echo '<a class="small" href="' . h(url('outreach', array_filter(['v' => $v], 'strlen'))) . '#history">Clear</a>'; ?></form></div>
<?php if (!$show): ?><p class="empty">No matches.</p><?php else: ?>
<form method="post" data-ordel><?= csrf_field() ?><input type="hidden" name="act" value="delete">
<div class="or-row or-delbar"><button class="btn sm" type="button" data-tick="all">Select all <?= count($show) ?></button><button class="btn sm" type="button" data-tick="">Clear</button><button class="btn sm danger" type="submit" data-del>Delete</button><span data-n role="status"></span></div>
<div class="tw"><table class="t or-t"><thead><tr><th scope="col"><span class="sr">Select</span></th><?= $v !== 'brand' ? '<th scope="col">Brand</th>' : '' ?><?= $v !== 'category' ? '<th scope="col">Category</th>' : '' ?><?= $v !== 'artist' ? '<th scope="col">Artist</th>' : '' ?><th scope="col">First email</th><th scope="col">Follow-ups</th><th scope="col">Next reminder</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach ($groups as $g => $list):
    if ($v !== '') { $r = count(array_filter($list, function ($c) use ($is) { return $is($c, 'replied'); })); $d = count(array_filter($list, $due)); echo '<tr class="or-g"><th colspan="' . $cols . '" scope="colgroup">' . h((string)$g) . ' <span>' . count($list) . ' outreach' . ($r ? ' · ' . $r . ($r === 1 ? ' reply' : ' replies') : '') . ($d ? ' · ' . $d . ' due' : '') . '</span></th></tr>'; }
    foreach ($list as $c): $to = h(url('outreach_contact', ['id' => $c['id']])); $link = '<a href="' . $to . '">'; ?>
<tr><td><?= $c['status'] === 'Sending' ? '' : '<input type="checkbox" name="ids[]" value="' . (int)$c['id'] . '" aria-label="' . h('Select ' . $c['brands'] . ' for ' . $c['artist_name']) . '">' ?></td><?= $v !== 'brand' ? '<th scope="row">' . $link . h($c['brands']) . '</a></th>' : '' ?><?= $v !== 'category' ? '<td>' . h($c['category']) . '</td>' : '' ?><?= $v !== 'artist' ? '<td>' . ($v === 'brand' ? $link . h($c['artist_name']) . '</a>' : h($c['artist_name'])) . '</td>' : '' ?>
<td class="nowrap"><?= $c['sent_at'] ? h(date('j M Y', strtotime($c['sent_at']))) : '—' ?></td>
<td><?php if ($c['sent_at']) { echo '<span class="or-dots">'; for ($i = 1; $i <= $max; $i++) { $x = $i <= (int)$c['followups']; $w = $when[(int)$c['id']][$i] ?? ''; echo '<span class="' . ($x ? 'y' : ($i === (int)$c['followups'] + 1 && $due($c) ? 'd' : '')) . '" title="Follow-up ' . $i . ($x ? ': sent' . ($w ? ' ' . date('j M', strtotime($w)) : '') : ': not sent') . '">' . $i . '</span>'; } echo '</span><span class="small muted">' . ($c['followups'] ? 'Last ' . h(date('j M', strtotime($when[(int)$c['id']][(int)$c['followups']] ?? $c['sent_at']))) : 'None yet') . '</span>'; } else echo '—'; ?></td>
<td class="nowrap"><?= $due($c) ? '<a href="' . h(url('outreach', ['fu' => $c['followups'] + 1])) . '#followups"><b>Follow-up ' . ($c['followups'] + 1) . ' due</b></a>' : ($open($c) && $c['next_at'] ? h(date('j M', strtotime($c['next_at']))) . '<br><span class="small muted">Follow-up ' . ($c['followups'] + 1) . '</span>' : '—') ?></td>
<td><?= or_chip($c) ?><?php $n = $c['status'] === 'Replied' ? mb_strimwidth(preg_replace('/\s+/u', ' ', talk_summed($c) ? $c['sum_label'] . ': ' . $c['sum_text'] : (string)$c['reply_text']) ?? '', 0, 90, '…') : $c['note']; if ($n !== '') echo '<div class="small muted or-n">' . h($n) . '</div>'; ?></td></tr>
<?php endforeach; endforeach; ?></tbody></table></div></form><?php endif; endif; ?></section>
<?php
page_end(['outreach.js']);
