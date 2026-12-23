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

/** Who the invoice is billed to, as printed: this invoice's own copy if it has one, else the saved client. */
function bill_to(array $inv): array
{
    $p = $inv['party'];
    if (($inv['bill_name'] ?? '') === '') return ['name' => $p['name'], 'address' => (string)$p['address'], 'gstin' => $p['gstin'], 'pan' => $p['pan']];
    return ['name' => $inv['bill_name'], 'address' => (string)$inv['bill_address'], 'gstin' => $inv['bill_gstin'], 'pan' => $inv['bill_pan']];
}

/** $edit: on a draft's page, each part of the invoice gets a link to where it is changed. */
function invoice_doc(array $inv, bool $edit = false): string
{
    $p = bill_to($inv);
    $E = function (string $href, string $label) use ($edit) {
        return $edit ? '<a class="edit-pill noprint" href="' . h($href) . '">' . h($label) . '</a>' : '';
    };
    $form = url('invoice_edit', ['id' => $inv['id']]);
    $set = url('settings');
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
    $isNote = isset($inv['doc_title']); // a credit or debit note, printed in the same layout
    $isQuote = !empty($inv['quote']); // a price offer, printed in the same layout
    if ($isNote) $footer = ['This is a computer generated document.'];

    ob_start(); ?>
<article class="page<?= $draft ? ' is-draft' : '' ?><?= $cancelled ? ' is-cancelled' : '' ?>">
  <?php if ($draft || $cancelled): ?><div class="stamp" aria-hidden="true"><?= $draft ? 'DRAFT' : 'CANCELLED' ?></div><?php endif; ?>
  <?php if (!$draft && !$cancelled): ?><div class="wm" aria-hidden="true"><img src="/img/circulr-wordmark.png" alt=""></div><?php endif; ?>
  <header class="top"><?= $E($set, 'Edit your details') ?>
    <div class="biz"><?= h(mb_strtoupper($bizName)) ?></div>
    <?php foreach ($lines(setting('biz_address')) as $a) echo '<div>' . h(mb_strtoupper($a)) . '</div>'; ?>
    <?php if ($contact): ?><div class="contact"><?= h(implode('  |  ', $contact)) ?></div><?php endif; ?>
    <img class="logo" src="/img/circulr-wordmark.png" alt="Circulr">
  </header>

  <div class="titlebar"><?= $E($form . '#sec-details', 'Edit date & number') ?>
    <div>Date: <b><?= h(long_date($inv['inv_date'])) ?></b></div>
    <div class="ti"><?= h($inv['doc_title'] ?? 'TAX INVOICE') ?></div>
    <div><?= $isQuote ? 'Quote' : ($isNote ? 'Note' : 'Invoice') ?> no: <b><?= h($draft ? 'DRAFT' : $inv['number']) ?></b></div>
  </div>

  <div class="parties"><?= $E($form . '#sec-client', 'Edit bill to') ?>
    <div><div>From,</div><div class="pname"><?= h($bizName) ?></div></div>
    <div><div><?= $isNote ? 'To,' : 'Bill to,' ?></div><div class="pname"><?= h($p['name']) ?></div><?php foreach ($lines((string)$p['address']) as $a) echo '<div>' . h($a) . '</div>'; ?></div>
    <div class="p-state">State Name: <?= h(state_name($home)) ?> Code: <?= h($home) ?></div>
    <div class="p-state">State Name: <?= h(state_name($inv['pos'])) ?> Code: <?= h($inv['pos']) ?></div>
    <div class="p-pan"><?= setting('biz_pan') !== '' ? 'PAN: ' . h(setting('biz_pan')) : '&nbsp;' ?></div>
    <div class="p-pan"><?= $p['pan'] !== '' ? 'PAN: ' . h($p['pan']) : '&nbsp;' ?></div>
    <div class="p-gst"><?= setting('biz_gstin') !== '' ? 'GSTIN: ' . h(setting('biz_gstin')) : '&nbsp;' ?></div>
    <div class="p-gst"><?= $p['gstin'] !== '' ? 'GSTIN: ' . h($p['gstin']) : '&nbsp;' ?></div>
  </div>

  <div class="items-wrap"><?= $E($form . '#sec-lines', 'Edit lines & amounts') ?>
  <table class="items">
    <colgroup><col class="c1"><col class="c2"></colgroup>
    <thead><tr><th scope="col">Description</th><th scope="col">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($inv['lines'] as $l): $q = (float)$l['qty']; ?>
      <tr><td><b><?= h($l['description']) ?></b><?= $q != 1 ? '<span class="qty"> (' . h(rtrim(rtrim((string)$l['qty'], '0'), '.')) . ' × ' . amt((float)$l['rate']) . ')</span>' : '' ?><?= $isNote && !$isQuote ? '<br>' . h($inv['against']) : '' ?></td><td class="r"><?= amt((float)$l['amount']) ?></td></tr>
    <?php endforeach; ?>
    <?php if ($sacs): ?><tr><td class="r hsn">HSN Code: <?= h(implode(', ', $sacs)) ?></td><td></td></tr><?php endif; ?>
    <?php foreach ($taxRows as [$label, $val]): ?><tr><td class="r"><?= h($label) ?></td><td class="r"><?= amt((float)$val) ?></td></tr><?php endforeach; ?>
    <?php if ((float)($inv['round_off'] ?? 0) != 0): ?><tr><td class="r">Round off</td><td class="r"><?= amt((float)$inv['round_off']) ?></td></tr><?php endif; ?>
    <tr><td class="r">Total</td><td class="r"><b><?= amt((float)$inv['total']) ?></b></td></tr>
    </tbody>
  </table></div>
  <div class="words">In words: <b><?= h(invoice_words((float)$inv['total'])) ?></b></div>

  <?php if ($isQuote): ?><div class="bank qterms">
    <?php if ($inv['about'] !== ''): ?><p>For: <b><?= h($inv['about']) ?></b></p><?php endif; ?>
    <?php if ($inv['valid_until']): ?><p>Valid until: <b><?= h(long_date($inv['valid_until'])) ?></b></p><?php endif; ?>
    <?php if (trim($inv['terms']) !== ''): ?><div class="bh">TERMS:</div><ul><?php foreach ($lines($inv['terms']) as $x) echo '<li>' . h($x) . '</li>'; ?></ul><?php endif; ?>
  </div><?php elseif (!$isNote || $inv['show_bank']): ?><div class="bank"><?= $E($set, 'Edit bank details') ?>
    <div class="bh">BANK DETAILS:</div>
    <dl>
    <?php if (setting('bank_account_name')): ?><dt>Account Name:</dt><dd><?= h(setting('bank_account_name')) ?></dd><?php endif; ?>
    <?php if (setting('bank_account_no')): ?><dt>Account No:</dt><dd><?= h(setting('bank_account_no')) ?><?= setting('bank_account_type') ? ' (' . h(setting('bank_account_type')) . ')' : '' ?></dd><?php endif; ?>
    <?php if (setting('bank_ifsc')): ?><dt>IFSC:</dt><dd><?= h(setting('bank_ifsc')) ?></dd><?php endif; ?>
    <?php if (setting('bank_address')): ?><dt>Address:</dt><dd><?= h(setting('bank_address')) ?></dd><?php endif; ?>
    <?php if (setting('bank_upi')): ?><dt>UPI:</dt><dd><?= h(setting('bank_upi')) ?></dd><?php endif; ?>
    </dl>
  </div><?php else: ?><div class="bank"></div><?php endif; ?>

  <div class="sign"><?= $E($set, 'Edit signature') ?>
    <?php if (is_file(CIRCULR_PRIVATE . '/signature.img')): ?><img src="<?= h(url('signature', ['v' => (string)filemtime(CIRCULR_PRIVATE . '/signature.img')])) ?>" alt="Signature"><?php else: ?><div class="sigspace"></div><?php endif; ?>
    <div>Authorized Signatory</div>
  </div>

  <footer class="foot"><?= $E($set, 'Edit footer') ?><?php foreach ($footer as $f) echo '<div>' . h($f) . '</div>'; ?></footer>
</article>
<?php
    return (string)ob_get_clean();
}
