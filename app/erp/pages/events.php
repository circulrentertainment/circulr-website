<?php
// Events that sell tickets, and what each one took.
$rows = event_rows();
page_start('Events', 'vouchers');
echo head_row('TICKETED EVENTS', 'Events', btn(url('vouchers'), 'All vouchers') . btn(url('event_edit'), 'Add event') . btn(url('voucher_edit'), '+ New vouchers', true));
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No events yet. <a href="<?= h(url('event_edit')) ?>">Add one</a>, or make vouchers and add the event as you go.</p><?php else: ?>
<div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Event</th><th scope="col">Date</th><th scope="col" class="r">Before GST</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col" class="r">Cash</th><th scope="col" class="r">UPI</th><th scope="col" class="r">Bank</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><th scope="row"><?= name_btn(url('vouchers', ['event' => $r['id']]), $r['name'], (string)$r['venue']) ?></th><td class="nowrap"><?= h(nice_date($r['event_date'])) ?><br><span class="muted small"><?= (int)$r['n'] ?> voucher<?= (int)$r['n'] === 1 ? '' : 's' ?></span></td>
<?php foreach (['taxable', 'tax', 'total', 'cash', 'upi', 'bank'] as $k) echo '<td class="r">' . ($k === 'total' ? '<b>' . money((float)$r[$k]) . '</b>' : money((float)$r[$k])) . '</td>'; ?>
<td class="nowrap"><a class="small" href="<?= h(url('voucher_edit', ['event' => $r['id']])) ?>">+ Vouchers</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
