<?php
$r = quote(get_int('id'));
if (!$r) { flash('That quote isn’t in the ERP.', 'warn'); redirect('quotes'); }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h('QUOTATION - ' . str_replace('/', '-', $r['number'])) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print">
<div class="bar-top noprint"><a href="<?= h(url('quote', ['id' => $r['id']])) ?>">← Back</a><span>In the print window choose “Save as PDF”, paper A4, margins Default.</span><button type="button" data-print>Print / Save as PDF</button></div>
<div class="inv-note noprint"><?= invoice_missing_note() ?></div>
<div><?= quote_doc($r) ?></div>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
