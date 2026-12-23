<?php
$f = isset(QUOTE_STATUSES[$_GET['f'] ?? '']) ? $_GET['f'] : '';
$all = quote_rows();
$rows = array_filter($all, function ($r) use ($f) { return $f === '' || $r['shown'] === $f; });
page_start('Quotes', 'quotes');
echo head_row('PRICE OFFERS', 'Quotes', btn(url('quote_edit'), '+ New quote', true));
echo '<div class="filters">';
foreach (['' => 'All'] + QUOTE_STATUSES as $k => $l) echo '<a class="pill' . ($k === $f ? ' on' : '') . '" href="' . h(url('quotes', $k === '' ? [] : ['f' => $k])) . '">' . $l . '</a>';
echo '</div>'; ?>
<section class="card flush"><?php if (!$rows): ?><p class="empty"><?= $all ? 'No quotes here.' : 'No quotes yet. A quote looks like your invoice, and becomes one in a click when the client says yes.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Quote</th><th scope="col">Date</th><th scope="col">For</th><th scope="col" class="r">Before GST</th><th scope="col" class="r">Total</th><th scope="col">Status</th><th scope="col">Valid until</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a class="mono" href="<?= h(url('quote', ['id' => $r['id']])) ?>"><?= h($r['number']) ?></a></td><td class="nowrap"><?= h(nice_date($r['quote_date'])) ?></td><td><b><?= h($r['bill_name']) ?></b><?= $r['event_ref'] !== '' ? '<br><span class="muted small">' . h($r['event_ref']) . '</span>' : '' ?></td><td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><b><?= money((float)$r['total']) ?></b></td><td><?= quote_chip($r['shown']) ?></td><td class="nowrap"><?= h(nice_date($r['valid_until']) ?: '—') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php
page_end();
