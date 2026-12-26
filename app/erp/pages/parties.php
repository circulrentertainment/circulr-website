<?php
$kind = in_array($_GET['k'] ?? '', ['client', 'vendor'], true) ? $_GET['k'] : '';
$rows = $kind ? parties($kind) : parties();
$name = ['' => 'Clients & vendors', 'client' => 'Clients', 'vendor' => 'Vendors'][$kind];
$add = ['client' => btn(url('party_edit', ['kind' => 'client']), '+ Client', $kind !== 'vendor'), 'vendor' => btn(url('party_edit', ['kind' => 'vendor']), '+ Vendor', $kind === 'vendor')];
page_start($name, $kind === 'vendor' ? 'vendors' : 'clients');
echo head_row(['' => 'PEOPLE YOU BILL AND PAY', 'client' => 'PEOPLE YOU BILL', 'vendor' => 'PEOPLE YOU PAY'][$kind], $name, $kind === '' ? $add['vendor'] . $add['client'] : $add[$kind]);
echo '<div class="filters">';
foreach (['' => 'All', 'client' => 'Clients', 'vendor' => 'Vendors (artists, suppliers)'] as $k => $l) echo '<a class="pill' . ($k === $kind ? ' on' : '') . '" href="' . h(url('parties', ['k' => $k])) . '">' . h($l) . '</a>';
echo '</div>';
?>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $kind === 'vendor' ? 'No vendors yet.' : 'No one yet. Add your first client to start invoicing.' ?></p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Name</th><th scope="col">Type</th><th scope="col">GSTIN</th><th scope="col">State</th><th scope="col">Contact</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><th scope="row"><a href="<?= h(url('party', ['id' => $r['id']])) ?>"><?= h($r['name']) ?></a></th><td><?= h(ucfirst($r['kind'] === 'both' ? 'Client & vendor' : $r['kind'])) ?></td><td class="mono"><?= h($r['gstin'] ?: '—') ?></td><td><?= h(state_name($r['state_code'])) ?></td><td><?= h(trim($r['email'] . ' ' . $r['phone'])) ?></td><td><a class="small" href="<?= h(url('party_edit', ['id' => $r['id']])) ?>">Edit</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
