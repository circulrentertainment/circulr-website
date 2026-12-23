<?php
// Print → Save as PDF.
$inv = invoice(get_int('id'));
if (!$inv || $inv['kind'] !== 'sale') { flash('That invoice doesn’t exist.', 'warn'); redirect('invoices'); }
$draft = $inv['status'] === 'draft';
$editable = can('invoices', 'edit') && ($draft || ($inv['uploaded'] && $inv['status'] !== 'cancelled'));
$fileTitle = 'TAX INVOICE - ' . mb_strtoupper(trim(explode(' - ', $inv['lines'][0]['description'] ?? '')[0])) . ' - ' . date('dmy', strtotime($inv['inv_date']));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h($draft ? 'DRAFT - ' . $fileTitle : $fileTitle) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print">
<div class="bar-top noprint">
  <a href="<?= h(url('invoice', ['id' => $inv['id']])) ?>">← Back</a>
  <span><?= $draft ? 'Draft preview: click any orange label to change that part, or edit everything at once.' : 'In the print window choose “Save as PDF”, paper A4, margins Default.' ?></span>
  <?php if ($editable): ?><a class="bar-btn pri" href="<?= h(url('invoice_edit', ['id' => $inv['id']])) ?>">Edit this <?= $draft ? 'draft' : 'invoice' ?></a><a class="bar-btn" href="<?= h(url('settings')) ?>">Edit your details</a><?php endif; ?>
  <button type="button" data-print>Print / Save as PDF</button>
</div>
<div class="inv-note noprint"><?= invoice_missing_note() ?></div>
<div class="<?= $editable ? 'print-edit' : '' ?>"><?= invoice_doc($inv, $editable) ?></div>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
