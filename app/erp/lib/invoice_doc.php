<?php
// The tax invoice as the client sees it, laid out to match Circulr's existing invoices.
// Used by the print page and by the preview on each invoice's page.

/** Settings the printed invoice needs that are still empty. */
function invoice_missing(): array
{
    $need = ['biz_address' => 'your address', 'biz_gstin' => 'your GSTIN', 'biz_pan' => 'your PAN',
             'bank_account_no' => 'bank account number', 'bank_ifsc' => 'IFSC'];
    $out = [];
    foreach ($need as $k => $label) if (trim(setting($k)) === '') $out[] = $label;
    if (!is_file(CIRCULR_PRIVATE . '/signature.img')) $out[] = 'your signature';
    return $out;
}

function invoice_missing_note(): string
{
    $m = invoice_missing();
    if (!$m) return '';
    return '<div class="flash warn noprint" role="status">Not on the invoice yet: <b>' . h(implode(', ', $m)) . '</b>. '
        . '<a href="' . h(url('settings')) . '">Add them in Settings</a>. They then appear on every invoice, drafts and old ones included.</div>';
}

function invoice_doc(array $inv): string
{
    $p = $inv['party'];
    $draft = $inv['status'] === 'draft';
    $cancelled = $inv['status'] === 'cancelled';
    $home = setting('biz_state', '18');

    // Tax rows: one per rate, split into CGST + SGST inside your state, IGST outside.
    $rates = [];
    foreach ($inv['lines'] as $l) {
        if ((float)$l['gst_rate'] <= 0) continue;
        $k = rtrim(rtrim((string)$l['gst_rate'], '0'), '.');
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
    $lines = function (string $s): array { return array_values(array_filter(array_map('trim', preg_split('/\R/', $s)), 'strlen')); };
    $sacs = array_values(array_unique(array_filter(array_map(function ($l) { return $l['sac']; }, $inv['lines']))));
    $contact = array_filter([setting('biz_phone'), setting('biz_email'), setting('biz_social')]);
    $footer = $lines(setting('invoice_footer', "100% advance payment to be made before the show.\nThis is a computer generated invoice."));
    $bizName = setting('biz_name', 'Circulr Entertainment');

    ob_start(); ?>
<article class="page<?= $draft ? ' is-draft' : '' ?><?= $cancelled ? ' is-cancelled' : '' ?>">
  <?php if ($draft || $cancelled): ?><div class="stamp" aria-hidden="true"><?= $draft ? 'DRAFT' : 'CANCELLED' ?></div><?php endif; ?>
  <header class="top">
    <div class="biz"><?= h(mb_strtoupper($bizName)) ?></div>
    <?php foreach ($lines(setting('biz_address')) as $a) echo '<div>' . h(mb_strtoupper($a)) . '</div>'; ?>
    <?php if ($contact): ?><div class="contact"><?= h(implode('  |  ', $contact)) ?></div><?php endif; ?>
    <img class="logo" src="/img/circulr-wordmark.png" alt="Circulr">
  </header>

  <div class="titlebar">
    <div>Date: <b><?= h(long_date($inv['inv_date'])) ?></b></div>
    <div class="ti">TAX INVOICE</div>
    <div>Invoice no: <b><?= h($draft ? 'DRAFT' : $inv['number']) ?></b></div>
  </div>

  <div class="parties">
    <div><div>From,</div><div class="pname"><?= h($bizName) ?></div></div>
    <div><div>Bill to,</div><div class="pname"><?= h($p['name']) ?></div><?php foreach ($lines((string)$p['address']) as $a) echo '<div>' . h($a) . '</div>'; ?></div>
    <div>State Name: <?= h(state_name($home)) ?> Code: <?= h($home) ?></div>
    <div>State Name: <?= h(state_name($inv['pos'])) ?> Code: <?= h($inv['pos']) ?></div>
    <div><?php if (setting('biz_pan')): ?><div>PAN: <?= h(setting('biz_pan')) ?></div><?php endif; ?><?php if (setting('biz_gstin')): ?><div>GSTIN: <?= h(setting('biz_gstin')) ?></div><?php endif; ?></div>
    <div><?php if ($p['pan']): ?><div>PAN: <?= h($p['pan']) ?></div><?php endif; ?><?php if ($p['gstin']): ?><div>GSTIN: <?= h($p['gstin']) ?></div><?php endif; ?></div>
  </div>

  <table class="items">
    <colgroup><col class="c1"><col class="c2"></colgroup>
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
    <?php if (is_file(CIRCULR_PRIVATE . '/signature.img')): ?><img src="<?= h(url('signature', ['v' => (string)filemtime(CIRCULR_PRIVATE . '/signature.img')])) ?>" alt="Signature"><?php else: ?><div class="sigspace"></div><?php endif; ?>
    <div>Authorized Signatory</div>
  </div>

  <footer class="foot"><?php foreach ($footer as $f) echo '<div>' . h($f) . '</div>'; ?></footer>
</article>
<?php
    return (string)ob_get_clean();
}
