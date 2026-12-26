<?php
// Every brand that wrote back, what they want, and what to do next. Owner only.
$VIEWS = ['todo' => 'To do', 'answered' => 'You answered', 'done' => 'Done', 'all' => 'All'];
$v = isset($VIEWS[$_GET['v'] ?? '']) ? (string)$_GET['v'] : 'todo';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $c = or_contact((int)post('id')); $act = post('act');
    if ($act === 'check') { or_set('wanted', '1'); q('UPDATE outreach_contacts SET talk_at = \'2000-01-01\' WHERE talk_at IS NOT NULL AND ' . TALK_OF, [or_live() ? 0 : 1]); flash('Replies are checked within about 5 minutes.'); redirect('outreach_replies', ['v' => $v]); }
    if (!$c || talk_state($c) === 'none') flash('That isn’t in Replies any more.', 'warn');
    elseif ($act === 'done' && post('last') !== ($c['talk_last'] ?: TALK_FIRST)) flash($c['brands'] . ' has written again since you opened this. Read it first.', 'warn');
    elseif ($act === 'done' || $act === 'open') {
        or_update((int)$c['id'], ['done_for' => $act === 'done' ? ($c['talk_last'] ?: TALK_FIRST) : '']);
        or_log($act === 'done' ? 'Reply marked done' : 'Reply opened again', $c, $c['brands'], (bool)$c['test']);
        flash($act === 'done' ? $c['brands'] . ' is done. It comes back here if they write again.' : $c['brands'] . ' is back in your list.');
    }
    post('back') === 'contact' && $c ? redirect('outreach_contact', ['id' => $c['id']]) : redirect('outreach_replies', isset($VIEWS[post('back')]) ? ['v' => post('back')] : []);
}
$rows = q('SELECT * FROM outreach_contacts WHERE ' . TALK_OF . ' ORDER BY COALESCE(talk_when, reply_at) DESC, id DESC', [or_live() ? 0 : 1])->fetchAll();
$n = array_count_values(array_map('talk_state', $rows)) + ['todo' => 0, 'answered' => 0, 'done' => 0]; $n['all'] = count($rows);
$show = array_filter($rows, function ($c) use ($v) { return $v === 'all' || talk_state($c) === $v; });
// Those who want something come before a "not now"
if ($v === 'todo') usort($show, function ($a, $b) { return (talk_summed($b) ? (int)$b['sum_need'] : 1) <=> (talk_summed($a) ? (int)$a['sum_need'] : 1) ?: strcmp((string)($b['talk_when'] ?: $b['reply_at']), (string)($a['talk_when'] ?: $a['reply_at'])); });
page_start('Replies', 'outreach');
echo head_row('OUTREACH', 'Replies', '<form method="post">' . csrf_field() . '<button class="btn" type="submit" name="act" value="check">Check for replies now</button></form>');
echo or_state_card();
if ((int)or_get('version') < 16) echo '<p class="flash warn">To bring in whole conversations and summaries, paste version 16 of the script into the outreach Gmail. Until then you see only each brand’s first reply.</p>';
?>
<nav class="filters" aria-label="Show"><?php foreach ($VIEWS as $k => $l) echo '<a class="pill' . ($k === $v ? ' on' : '') . '"' . ($k === $v ? ' aria-current="true"' : '') . ' href="' . h(url('outreach_replies', $k === 'todo' ? [] : ['v' => $k])) . '">' . h($l) . ' (' . $n[$k] . ')</a>'; ?></nav>
<section class="card flush"><?php if (!$show): ?><p class="empty"><?= !$rows ? 'No replies yet. When a brand answers, it shows up here with a short summary.' : ($v === 'todo' ? 'Nothing needs you right now.' : 'Nothing here.') ?></p><?php else: ?>
<div class="tw"><table class="t neat rp-t"><thead><tr><th scope="col">Brand</th><th scope="col">What they said</th><th scope="col">Next step</th><th scope="col">Last reply</th><th scope="col"><span class="sr">Done</span></th></tr></thead><tbody>
<?php foreach ($show as $c): $s = talk_summed($c); ?>
<tr><th scope="row"><?= name_btn(url('outreach_contact', ['id' => $c['id']]), $c['brands'], $c['artist_name']) ?></th>
<td><?php if ($s) echo talk_chip($c) . '<p class="rp-s">' . h($c['sum_text']) . '</p>'; else { $x = $c['talk_last'] !== '' ? q('SELECT body FROM outreach_messages WHERE contact_id = ? AND msg = ?', [$c['id'], $c['talk_last']])->fetchColumn() : talk_clean((string)$c['reply_text']); echo '<span class="chip">' . ($c['talk_last'] !== '' ? 'Summary on its way' : 'New reply') . '</span><p class="rp-s muted">' . h(mb_strimwidth(preg_replace('/\s+/u', ' ', (string)$x) ?: 'No text.', 0, 160, '…')) . '</p>'; } ?></td>
<td><?= $s && $c['sum_next'] !== '' ? h($c['sum_next']) : '—' ?></td>
<td class="nowrap"><?= h(date('j M, H:i', strtotime($c['talk_when'] ?: ($c['reply_at'] ?: $c['sent_at'])))) ?></td><td><?= talk_button($c, $v) ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="card-f hint">Summaries are written by AI a few times a day, so read the reply itself before you agree to anything. Nothing is ever sent from this page.</p><?php endif; ?></section>
<?php page_end();
