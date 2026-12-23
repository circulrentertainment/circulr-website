<?php
// Events that sell tickets, and what each one took.
$rows = event_rows();
page_start('Events', 'vouchers');
echo head_row('TICKETED EVENTS', 'Events', btn(url('vouchers'), 'All vouchers') . btn(url('event_edit'), 'Add event') . btn(url('voucher_edit'), '+ New vouchers', true));
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No events yet. <a href="<?= h(url('event_edit')) ?>">Add one</a>, or make vouchers and add the event as you go.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Event</th><th scope="col">Date</th><th scope="col" class="r">Vouchers</th><th scope="col" class="r">Before GST</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col" class="r">Cash</th><th scope="col" class="r">UPI</th><th scope="col" class="r">Bank</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= h(url('vouchers', ['event' => $r['id']])) ?>"><?= h($r['name']) ?></a><?= $r['venue'] !== '' ? '<br><span class="muted small">' . h($r['venue']) . '</span>' : '' ?></td><td><?= h(nice_date($r['event_date'])) ?></td><td class="r"><?= (int)$r['n'] ?></td>
<?php foreach (['taxable', 'tax', 'total', 'cash', 'upi', 'bank'] as $k) echo '<td class="r">' . ($k === 'total' ? '<b>' . money((float)$r[$k]) . '</b>' : money((float)$r[$k])) . '</td>'; ?>
<td class="nowrap"><a class="small" href="<?= h(url('voucher_edit', ['event' => $r['id']])) ?>">+ Vouchers</a> <a class="small" href="<?= h(url('event_edit', ['id' => $r['id']])) ?>">Edit</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
