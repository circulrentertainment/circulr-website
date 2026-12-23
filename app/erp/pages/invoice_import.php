<?php
// Upload invoices and bills made before the ERP: read in the browser, checked by you, then saved.
$kind = in_array($_GET['kind'] ?? '', ['purchase', 'expense'], true) ? $_GET['kind'] : 'sale';
$isExp = $kind === 'expense';
$isSale = $kind === 'sale';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($isExp ? import_expense() : import_invoice($kind), JSON_UNESCAPED_UNICODE);
    exit;
}
$who = $isSale ? 'client' : 'vendor';
$doc = $isSale ? 'invoice' : ($isExp ? 'expense' : 'bill');
$title = $isSale ? 'Upload past sales invoices' : ($isExp ? 'Upload expense bills' : 'Upload purchase bills');
$back = $isSale ? 'invoices' : ($isExp ? 'expenses' : 'bills');
page_start($title, $back);
echo head_row($isSale ? 'SALES' : ($isExp ? 'BUSINESS EXPENSES' : 'PURCHASES'), $title, btn(url($back), 'Back to ' . $back));
?>
<p class="lead"><?= $isSale
    ? 'Choose the invoices you made before the ERP. Each one is read and filled in below. Check it, change anything, then save. New clients are saved too.'
    : ($isExp ? 'Choose bills and receipts for your running costs, such as travel, hotels, rent or software. Each one is read and filled in below. Check it, pick the category, then save. Bills from artists go under Purchase bills instead.'
    : 'Choose bills from your artists and suppliers, in any layout. Each one is read and filled in below. Check it, change anything, then save. New vendors are saved too.') ?></p>
<section class="card stack" data-import data-kind="<?= h($kind) ?>" data-format="<?= h(setting('number_format', 'CE/{FY}/TI/{N}')) ?>" data-home="<?= h(setting('biz_state', '18')) ?>" data-own-gstin="<?= h(strtoupper(setting('biz_gstin'))) ?>"
  data-own-pan="<?= h(strtoupper(setting('biz_pan'))) ?>" data-own-name="<?= h(setting('biz_name', 'Circulr Entertainment')) ?>" data-own-email="<?= h(setting('biz_email')) ?>" data-own-phone="<?= h(setting('biz_phone')) ?>" data-sac="<?= h($isSale ? setting('default_sac', '999629') : '') ?>">
  <label class="drop" data-drop><span class="btn pri">Choose files</span><span>or drop them here. PDF, JPG or PNG, up to 8 MB each.</span>
    <input type="file" class="sr" multiple accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-files></label>
  <div class="imp-bar" data-bar hidden>
    <span role="status" data-status></span>
    <?php if (!$isExp): ?><label class="check"><input type="checkbox" data-allpaid> All of these are fully paid</label><?php endif; ?>
    <button type="button" class="btn pri" data-saveall>Save all</button>
  </div>
</section>
<div class="stack" data-cards></div>

<template data-card>
<section class="card imp">
  <div class="imp-head"><h2 data-title></h2><span class="chip" data-chip>Waiting</span></div>
  <p class="hint" data-msg></p>
  <div class="imp-body" hidden>
    <div class="imp-doc" data-doc tabindex="0" role="region" aria-label="The uploaded file"></div>
    <form class="fields" novalidate>
      <?= csrf_field() ?>
      <ul class="imp-warn span2" data-warn hidden></ul>
      <?php if ($isExp): echo expense_fields(EXPENSE_BLANK); else: ?>
      <label><?= $isSale ? 'Invoice number' : 'Their bill no.' ?><input name="number" maxlength="40" class="mono"></label>
      <label><?= $isSale ? 'Invoice date' : 'Bill date' ?><input type="date" name="inv_date"></label>
      <label class="span2"><?= ucfirst($who) ?>’s name<input name="name" maxlength="200"></label>
      <label>GSTIN<input name="gstin" maxlength="15" class="mono up" placeholder="Leave empty if not registered"></label>
      <label>PAN<input name="pan" maxlength="10" class="mono up"></label>
      <label class="span2">Address<textarea name="address" rows="3"></textarea></label>
      <label>City<input name="city" maxlength="80"></label>
      <label>State<select name="state_code" data-f="state"><option value="">Choose…</option><?= state_options('') ?></select></label>
      <label>Email<input name="email" maxlength="190"></label>
      <label>Phone<input name="phone" maxlength="40"></label>
      <div class="span2 imp-lines" data-lines>
        <div class="imp-line" data-line>
          <label class="d">Description<input name="l[desc][]" maxlength="255"></label>
          <label class="s">HSN/SAC<input name="l[sac][]" maxlength="10" inputmode="numeric"></label>
          <label class="q">Qty<input name="l[qty][]" value="1" inputmode="decimal"></label>
          <label class="r">Rate (₹)<input name="l[rate][]" inputmode="decimal"></label>
          <label class="g">GST<select name="l[gst_rate][]"><?php foreach (IMPORT_GST_RATES as $g) echo '<option value="' . $g . '">' . $g . '%</option>'; ?></select></label>
          <button type="button" class="x" data-del aria-label="Remove this line">×</button>
        </div>
      </div>
      <div class="span2"><button type="button" class="linkbtn" data-addline>+ Add a line</button></div>
      <label>GST charged as<select name="tax_type"><option value="">Automatic, from the state</option><option value="intra">CGST + SGST</option><option value="inter">IGST</option></select></label>
      <label>Round off (₹)<input name="round_off" inputmode="decimal" placeholder="0.00"></label>
      <?php if (!$isSale): ?><label>TDS deducted<select name="tds_rate"><option value="0">No TDS</option><option value="1">1% (194C, individual)</option><option value="2">2% (194C, firm)</option><option value="10">10% (194J)</option></select></label><?php endif; ?>
      <label>Payment due<input type="date" name="due_date"></label>
      <?php if (!$isSale): ?><div class="span2"><?= commission_fields([]) ?></div><?php endif; ?>
      <label><?= $isSale ? 'Money received' : 'Paid so far' ?><select name="paid"><option value="">Nothing yet</option><option value="part">Part of it</option><option value="full">All of it</option></select></label>
      <label data-paidamt hidden><?= $isSale ? 'Amount received (₹)' : 'Amount paid (₹)' ?><input name="paid_amount" inputmode="decimal"></label>
      <label data-paidon hidden><?= $isSale ? 'Received on' : 'Paid on' ?><input type="date" name="paid_on"></label>
      <label data-paidmode hidden>Mode<select name="paid_mode"><option value="">Not sure</option><option>Bank transfer</option><option>UPI</option><option>Cheque</option><option>Cash</option><option>Card</option></select></label>
      <?php endif; ?>
      <p class="span2 imp-total" data-total></p>
      <div class="span2 actions"><button type="submit" class="btn pri">Save this <?= $doc ?></button><button type="button" class="linkbtn" data-skip>Leave this one out</button></div>
    </form>
  </div>
</section>
</template>
<?php
page_end('import.js');
