<?php
// Who still owes you, and a reminder ready for each. You check and send every one yourself.
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // the wording, owner only
    if (post('act') === 'reset') { q("DELETE FROM erp_settings WHERE k IN ('remind_soon', 'remind_late', 'remind_open')"); flash('The original wording is back.'); }
    else {
        foreach (array_keys(REMIND_TEXT) as $k) if (($t = str_replace("\r\n", "\n", post('t_' . $k, 3000))) !== '') set_setting('remind_' . $k, $t);
        flash('Wording saved.');
    }
    redirect('reminders');
}
$rows = remind_rows();
$g = ['late' => ['Overdue', []], 'soon' => ['Not due yet', []], 'open' => ['No due date', []]];
foreach ($rows as $r) $g[$r['when']][1][] = $r;
$sum = function (array $l): float { return array_sum(array_column($l, 'balance')); };
page_start('Payment reminders', 'reminders');
echo head_row('MONEY TO COLLECT', 'Payment reminders'); ?>
<div class="kpis"><div class="kpi dark"><div class="lab">Overdue</div><div class="val"><?= money($sum($g['late'][1])) ?></div><div class="sub"><?= count($g['late'][1]) ?> invoice<?= count($g['late'][1]) === 1 ? '' : 's' ?></div></div><div class="kpi"><div class="lab">All money to collect</div><div class="val"><?= money($sum($rows)) ?></div><div class="sub"><?= count($rows) ?> invoice<?= count($rows) === 1 ? '' : 's' ?></div></div></div>
<?php if (!$rows): ?><section class="card"><p class="empty">Nobody owes you anything right now.</p></section><?php endif; ?>
<?php foreach ($g as $k => [$title, $list]) if ($list): ?><section class="card flush"><div class="card-h"><h2><?= $title ?></h2><b><?= money($sum($list)) ?></b></div><div class="tw"><table class="t"><thead><tr><th scope="col">Client</th><th scope="col">Invoice</th><th scope="col">Due</th><th scope="col" class="r">Still due</th><th scope="col">Last reminded</th><th scope="col"><span class="sr">Remind</span></th></tr></thead><tbody>
<?php foreach ($list as $r): $a = $r['asked']; $fresh = $a && strtotime($a['at']) > time() - 3 * 86400; ?><tr><th scope="row"><?= h($r['party_name']) ?><?= $r['email'] === '' && $r['phone'] === '' ? '<br><span class="small neg">No phone or email</span>' : '' ?></th><td><a class="mono" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h($r['number']) ?></a></td><td class="nowrap"><b<?= $k === 'late' ? ' class="neg"' : '' ?>><?= h(remind_when($r)) ?></b><?= $r['due_date'] ? '<br><span class="muted small">' . h(nice_date($r['due_date'])) . '</span>' : '' ?></td><td class="r"><b><?= money((float)$r['balance']) ?></b></td><td><?= $a ? h(nice_date(substr($a['at'], 0, 10))) . '<br><span class="muted small">' . (int)$a['n'] . ' so far</span>' : '<span class="muted">Never</span>' ?></td><td><a class="btn sm<?= $k === 'late' && !$fresh ? ' pri' : '' ?>" href="<?= h(url('reminder', ['id' => $r['id']])) ?>">Prepare reminder</a></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if (!erp_user()): ?><section class="card"><details><summary>Change the wording</summary><form method="post" class="stack or-pad"><?= csrf_field() ?><?php foreach (['soon' => 'Before the due date', 'late' => 'After the due date', 'open' => 'When there is no due date'] as $k => $l): ?><label><?= $l ?><textarea name="t_<?= $k ?>" rows="9" maxlength="3000"><?= h(setting('remind_' . $k, REMIND_TEXT[$k])) ?></textarea></label><?php endforeach; ?><p class="hint">These fill in for each invoice: {client} {amount} {invoice} {date} {due} {days} {bank} {business}</p><div class="row-actions"><button class="btn pri" type="submit" name="act" value="save">Save wording</button><button class="btn" type="submit" name="act" value="reset" data-confirm="Go back to the original wording?">Use the original wording</button></div></form></details></section><?php endif; ?>
<p class="hint">The ERP never sends these by itself. Add due dates on your invoices so late ones show up here.</p>
<?php
page_end();
