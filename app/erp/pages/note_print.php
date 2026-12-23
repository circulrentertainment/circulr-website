<?php
// A credit or debit note you issued, to print or save as PDF.
$n = note(get_int('id'));
$inv = $n ? invoice((int)$n['invoice_id']) : null;
if (!$inv || $n['issued_by'] !== 'us') { flash('Only notes you issue can be printed. Open the uploaded file for the others.', 'warn'); redirect('dashboard'); }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h(strtoupper($n['type']) . ' NOTE - ' . str_replace('/', '-', note_label($n))) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print">
<div class="bar-top noprint">
  <a href="<?= h(url('invoice', ['id' => $inv['id']])) ?>">← Back</a>
  <span>In the print window choose “Save as PDF”, paper A4, margins Default.</span>
  <a class="bar-btn" href="<?= h(url('note_edit', ['id' => $n['id']])) ?>">Edit this note</a>
  <button type="button" data-print>Print / Save as PDF</button>
</div>
<div class="inv-note noprint"><?= invoice_missing_note() ?></div>
<div><?= note_doc($n, $inv) ?></div>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
