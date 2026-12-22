<?php
// The invoice as your client sees it, laid out like Circulr's existing tax invoices. Print → Save as PDF.
$inv = invoice(get_int('id'));
if (!$inv || $inv['kind'] !== 'sale') { flash('That invoice doesn’t exist.', 'warn'); redirect('invoices'); }
$p = $inv['party'];
$draft = $inv['status'] === 'draft';
$cancelled = $inv['status'] === 'cancelled';
$home = setting('biz_state', '18');
$hasSig = is_file(CIRCULR_PRIVATE . '/signature.img');

// Tax rows: one per rate, split into CGST + SGST inside your state, IGST outside.
$rates = [];
foreach ($inv['lines'] as $l) {
    $k = rtrim(rtrim((string)$l['gst_rate'], '0'), '.');
    if ((float)$l['gst_rate'] <= 0) continue;
    $rates[$k] = ($rates[$k] ?? 0) + (float)$l['tax'];
}
$taxRows = [];
foreach ($rates as $r => $tax) {
    if ($inv['intra']) {
        $half = rtrim(rtrim(number_format((float)$r / 2, 2, '.', ''), '0'), '.');
        $taxRows[] = ['CGST @' . $half . '%', round($tax / 2, 2)];
        $taxRows[] = ['SGST @' . $half . '%', $tax - round($tax / 2, 2)];
    } else {
        $taxRows[] = ['IGST @' . $r . '%', $tax];
    }
}
$sacs = array_values(array_unique(array_filter(array_map(function ($l) { return $l['sac']; }, $inv['lines']))));
$addr = array_filter(array_map('trim', preg_split('/\R/', setting('biz_address'))));
$contact = array_filter([setting('biz_phone'), setting('biz_email'), setting('biz_social')]);
$billAddr = array_filter(array_map('trim', preg_split('/\R/', (string)$p['address'])));
$footer = array_filter(array_map('trim', preg_split('/\R/', setting('invoice_footer', "100% advance payment to be made before the show.\nThis is a computer generated invoice."))));
$fileTitle = 'TAX INVOICE - ' . ($inv['lines'][0]['description'] ?? '') . ' - ' . date('dmy', strtotime($inv['inv_date']));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h($draft ? 'DRAFT - ' . $fileTitle : $fileTitle) ?></title>
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body>
<div class="bar-top noprint">
  <a href="<?= h(url('invoice', ['id' => $inv['id']])) ?>">← Back</a>
  <span><?= $draft ? 'Draft preview: issue it to give it a number.' : 'In the print window choose “Save as PDF”, paper A4, margins Default.' ?></span>
  <button type="button" data-print>Print / Save as PDF</button>
</div>
<article class="page<?= $draft ? ' is-draft' : '' ?><?= $cancelled ? ' is-cancelled' : '' ?>">
  <?php if ($draft || $cancelled): ?><div class="stamp"><?= $draft ? 'DRAFT' : 'CANCELLED' ?></div><?php endif; ?>
  <header class="top">
    <div>
      <div class="biz"><?= h(mb_strtoupper(setting('biz_name', 'Circulr Entertainment'))) ?></div>
      <?php foreach ($addr as $a) echo '<div class="addr">' . h(mb_strtoupper($a)) . '</div>'; ?>
      <?php if ($contact): ?><div class="contact"><?= h(implode('  |  ', $contact)) ?></div><?php endif; ?>
    </div>
    <img class="logo" src="/img/circulr-wordmark.png" alt="Circulr">
  </header>

  <div class="titlebar">
    <div>Date: <b><?= h(long_date($inv['inv_date'])) ?></b></div>
    <div class="ti">TAX INVOICE</div>
    <div>Invoice no: <b><?= h($draft ? 'DRAFT' : $inv['number']) ?></b></div>
  </div>

  <div class="parties">
    <div>
      <div>From,</div>
      <div class="pname"><?= h(setting('biz_name', 'Circulr Entertainment')) ?></div>
      <div class="gap"></div>
      <div>State Name: <?= h(state_name($home)) ?> Code: <?= h($home) ?></div>
      <div class="gap sm"></div>
      <?php if (setting('biz_pan')): ?><div>PAN: <?= h(setting('biz_pan')) ?></div><?php endif; ?>
      <?php if (setting('biz_gstin')): ?><div>GSTIN: <?= h(setting('biz_gstin')) ?></div><?php endif; ?>
    </div>
    <div>
      <div>Bill to,</div>
      <div class="pname"><?= h($p['name']) ?></div>
      <?php foreach ($billAddr as $a) echo '<div>' . h($a) . '</div>'; ?>
      <div class="gap"></div>
      <div>State Name: <?= h(state_name($inv['pos'])) ?> Code: <?= h($inv['pos']) ?></div>
      <div class="gap sm"></div>
      <?php if ($p['pan']): ?><div>PAN: <?= h($p['pan']) ?></div><?php endif; ?>
      <?php if ($p['gstin']): ?><div>GSTIN: <?= h($p['gstin']) ?></div><?php endif; ?>
    </div>
  </div>

  <table class="items">
    <thead><tr><th scope="col">Description</th><th scope="col">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($inv['lines'] as $l): $q = (float)$l['qty']; ?>
      <tr><td><b><?= h($l['description']) ?></b><?= $q != 1 ? '<span class="qty"> (' . h(rtrim(rtrim((string)$l['qty'], '0'), '.')) . ' × ' . amt((float)$l['rate']) . ')</span>' : '' ?></td><td class="r"><?= amt((float)$l['amount']) ?></td></tr>
    <?php endforeach; ?>
    <?php if ($sacs): ?><tr><td class="r hsn">HSN Code: <?= h(implode(', ', $sacs)) ?></td><td></td></tr><?php endif; ?>
    <?php foreach ($taxRows as [$label, $val]): ?><tr><td class="r"><?= h($label) ?></td><td class="r"><?= amt((float)$val) ?></td></tr><?php endforeach; ?>
    <tr><td class="r">Total</td><td class="r"><b><?= amt((float)$inv['total']) ?></b></td></tr>
    </tbody>
  </table>
  <div class="words">In words: <b><?= h(invoice_words((float)$inv['total'])) ?></b></div>

  <div class="bank">
    <div class="bh">BANK DETAILS:</div>
    <?php if (setting('bank_account_name')): ?><div>Account Name: <b><?= h(setting('bank_account_name')) ?></b></div><?php endif; ?>
    <?php if (setting('bank_account_no')): ?><div>Account No: <b><?= h(setting('bank_account_no')) ?><?= setting('bank_account_type') ? ' (' . h(setting('bank_account_type')) . ')' : '' ?></b></div><?php endif; ?>
    <?php if (setting('bank_ifsc')): ?><div>IFSC: <b><?= h(setting('bank_ifsc')) ?></b></div><?php endif; ?>
    <?php if (setting('bank_address')): ?><div>Address: <b><?= h(setting('bank_address')) ?></b></div><?php endif; ?>
    <?php if (setting('bank_upi')): ?><div>UPI: <b><?= h(setting('bank_upi')) ?></b></div><?php endif; ?>
  </div>

  <div class="sign">
    <?php if ($hasSig): ?><img src="<?= h(url('signature')) ?>" alt="Signature"><?php else: ?><div class="sigspace"></div><?php endif; ?>
    <div>Authorized Signatory</div>
  </div>

  <footer class="foot"><?php foreach ($footer as $f) echo '<div>' . h($f) . '</div>'; ?></footer>
</article>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
