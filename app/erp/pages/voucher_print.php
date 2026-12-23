<?php
// Vouchers to print or save as PDF, three to an A4 page.
$ids = isset($_POST['ids']) ? (array)$_POST['ids'] : [get_int('id')];
$rows = voucher_pick($ids);
if (!$rows) { flash('Tick the vouchers to print first.', 'warn'); redirect('vouchers'); }
$n = count($rows);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h('VOUCHER ' . str_replace('/', '-', $rows[0]['number'] . ($n > 1 ? ' to ' . $rows[$n - 1]['number'] : ''))) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/voucher.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print">
<div class="bar-top noprint">
  <a href="<?= h($n === 1 ? url('voucher_edit', ['id' => $rows[0]['id']]) : url('vouchers', ['event' => $rows[0]['event_id']])) ?>">← Back</a>
  <span><?= $n ?> voucher<?= $n === 1 ? '' : 's' ?>. In the print window choose “Save as PDF”, paper A4, margins Default.</span>
  <button type="button" data-print>Print / Save as PDF</button>
</div>
<?php foreach (array_chunk($rows, 3) as $three) echo '<div class="sheet">' . implode('', array_map('voucher_slip', $three)) . '</div>'; ?>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
