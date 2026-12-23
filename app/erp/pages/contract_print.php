<?php
$c = contract(get_int('id'));
[$d, $inv] = $c ? contract_of($c) : [null, null];
if (!$d && !$inv) { flash('That contract isn’t in the ERP.', 'warn'); redirect('deals'); }
$gaps = contract_gaps($c['body']);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h($c['title'] . ' - ' . $c['who']) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print long-print"><style>@page{margin:15mm 16mm}</style>
<div class="bar-top noprint"><a href="<?= h(url('contract', ['id' => $c['id']])) ?>">← Back</a><span>In the print window choose “Save as PDF”, paper A4, margins Default.</span><button type="button" data-print>Print / Save as PDF</button></div>
<?php if ($gaps): ?><div class="inv-note noprint"><div class="flash warn">Still to fill in: <?= h(implode('  ', $gaps)) ?></div></div><?php endif; ?>
<?= contract_doc($c, $d, $inv) ?>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
