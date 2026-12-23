<?php
$STATUSES = ['New', 'Contacted', 'Quoted', 'Confirmed', 'Closed'];
$per = period_get('all');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $st = (string)($_POST['status'] ?? '');
    if (in_array($st, $STATUSES, true)) q('UPDATE bookings SET status = ? WHERE id = ?', [$st, (int)($_POST['id'] ?? 0)]);
    redirect('bookings', ['f' => is_string($_GET['f'] ?? null) ? $_GET['f'] : ''] + $per['q']);
}
$f = in_array($_GET['f'] ?? '', $STATUSES, true) ? $_GET['f'] : '';
$rows = q('SELECT * FROM bookings WHERE received_at >= ? AND received_at <= ?' . ($f ? ' AND status = ?' : '') . ' ORDER BY received_at DESC LIMIT 1000', array_merge([$per['a'] . ' 00:00:00', $per['b'] . ' 23:59:59'], $f ? [$f] : []))->fetchAll();
$dealOf = can('deals') ? q('SELECT d.booking_id, d.id FROM erp_deals d WHERE d.booking_id IS NOT NULL' . deal_visible())->fetchAll(PDO::FETCH_KEY_PAIR) : [];
page_start('Website bookings', 'bookings');
echo head_row('REQUESTS FROM THE BOOKING FORM', 'Website bookings');
echo period_bar('bookings', $per, ['f' => $f]);
echo '<div class="filters"><a class="pill' . ($f === '' ? ' on' : '') . '" href="' . h(url('bookings', $per['q'])) . '">All</a>';
foreach ($STATUSES as $s) echo '<a class="pill' . ($f === $s ? ' on' : '') . '" href="' . h(url('bookings', ['f' => $s] + $per['q'])) . '">' . h($s) . '</a>';
echo '</div>';
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $per['key'] === 'all' && $f === '' ? 'No booking requests yet.' : 'No booking requests match.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Received</th><th scope="col">Request</th><th scope="col">From</th><th scope="col">When / where</th><th scope="col">Budget</th><th scope="col">Status</th><th scope="col"><span class="sr">Invoice</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= h(date('j M Y, H:i', strtotime($r['received_at']))) ?></td>
<td><b><?= h($r['request']) ?></b><?= $r['artist'] ? '<br>' . h($r['artist']) : '' ?><?= $r['what'] ? '<br><span class="muted small">' . h($r['what']) . '</span>' : '' ?><?= $r['details'] ? '<details><summary class="small">Details</summary><p class="small pre">' . h($r['details']) . '</p></details>' : '' ?></td>
<td><?= h($r['name']) ?><?= $r['org'] ? '<br><span class="muted small">' . h($r['org']) . '</span>' : '' ?><br><a class="small" href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a><br><a class="small" href="https://wa.me/<?= h(preg_replace('/\D/', '', $r['phone'])) ?>" rel="noopener" target="_blank"><?= h($r['phone']) ?></a></td>
<td><?= h($r['event_date']) ?><?= $r['flexible'] === 'Yes' ? ' (flexible)' : '' ?><br><?= h($r['city']) ?></td><td><?= h($r['budget'] ?: '—') ?></td>
<td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><label class="sr" for="st<?= (int)$r['id'] ?>">Status</label><select id="st<?= (int)$r['id'] ?>" name="status" data-autosubmit><?php foreach ($STATUSES as $s) echo '<option' . ($s === $r['status'] ? ' selected' : '') . '>' . h($s) . '</option>'; ?></select><noscript><button class="btn sm" type="submit">Save</button></noscript></form></td>
<td class="nowrap"><?php if (isset($dealOf[$r['id']])): ?><a class="small" href="<?= h(url('deal', ['id' => $dealOf[$r['id']]])) ?>">Open deal →</a><br><?php endif; ?><a class="small" href="<?= h(url('invoice_edit', ['kind' => 'sale', 'booking' => $r['id']])) ?>">Make invoice →</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
