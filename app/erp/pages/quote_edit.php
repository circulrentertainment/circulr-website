<?php
$id = get_int('id');
$r = $id ? quote($id) : null;
if ($id && !$r) { flash('That quote isn’t in the ERP.', 'warn'); redirect('quotes'); }
if ($r && $r['invoice_id']) { flash('This quote is already an invoice. Make a new quote for a new price.', 'warn'); redirect('quote', ['id' => $id]); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try { import_roster(); } catch (Throwable $e) { error_log('erp roster sync: ' . $e->getMessage()); }
}
$prodById = [];
foreach (products(false) as $p) $prodById[(int)$p['id']] = $p;
$home = setting('biz_state', '18');
$v = $r ?: ['quote_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d', strtotime('+14 days')), 'terms' => setting('quote_terms', QUOTE_TERMS)] + QUOTE_BLANK;
$lines = $r['lines'] ?? [];
$copy = !$r && ($c = get_int('copy')) ? quote($c) : null;
if ($copy) { $lines = $copy['lines']; foreach (['deal_id', 'party_id', 'bill_name', 'bill_address', 'bill_gstin', 'bill_pan', 'email', 'phone', 'pos', 'event_ref', 'terms'] as $k) $v[$k] = $copy[$k]; }
$dl = !$r && !$copy && can('deals') && ($x = get_int('deal')) ? deal($x) : null;
if ($dl) {
    $v['deal_id'] = (int)$dl['id'];
    $v['bill_name'] = $dl['client'];
    $v['email'] = $dl['email'];
    $v['phone'] = $dl['phone'];
    $v['event_ref'] = mb_substr(implode(', ', array_filter([$dl['title'], $dl['event_date'] ? deal_dates($dl) : '', $dl['venue'], $dl['city']], 'strlen')), 0, 200);
    if ($dl['party_id'] && ($p = party((int)$dl['party_id']))) { $v['party_id'] = (int)$p['id']; foreach (['name', 'address', 'gstin', 'pan'] as $k) $v['bill_' . $k] = (string)$p[$k]; $v['pos'] = $p['state_code']; $v['email'] = $p['email'] ?: $v['email']; $v['phone'] = $p['phone'] ?: $v['phone']; }
    foreach ($dl['artists'] as $a) { $pr = $prodById[(int)$a['product_id']] ?? null; $lines[] = ['product_id' => $pr ? (int)$pr['id'] : null, 'work' => $pr ? ($a['work'] !== '' ? $a['work'] : ($dl['type'] === 'brand' ? 'Brand Work' : '')) : $a['name'] . ($a['work'] !== '' ? ' - ' . $a['work'] : ''), 'city' => mb_substr($dl['city'], 0, 80), 'sac' => $pr['sac'] ?? setting('default_sac', '999629'), 'qty' => 1, 'rate' => (float)$a['client_fee'], 'gst_rate' => $pr['gst_rate'] ?? 18]; }
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['party_id' => (int)post('party_id', 10) ?: null, 'bill_name' => post('bill_name', 200), 'bill_address' => post('bill_address', 1000), 'bill_gstin' => strtoupper(str_replace(' ', '', post('bill_gstin', 20))), 'bill_pan' => strtoupper(str_replace(' ', '', post('bill_pan', 12))),
        'email' => post('email', 190), 'phone' => post('phone', 40), 'pos' => post('pos', 2), 'quote_date' => post('quote_date', 10), 'valid_until' => real_date(post('valid_until', 10)) ? post('valid_until', 10) : null, 'event_ref' => post('event_ref', 200), 'terms' => post('terms', 3000),
        'deal_id' => !can('deals') ? $v['deal_id'] : (($x = (int)post('deal_id', 10)) && q('SELECT COUNT(*) FROM erp_deals WHERE id = ?', [$x])->fetchColumn() ? $x : null)] + $v;
    $party = $v['party_id'] ? party($v['party_id']) : null;
    if (!$party) $v['party_id'] = null;
    if ($party && $v['bill_name'] === '') $v['bill_name'] = $party['name'];
    if (!isset(GST_STATES[$v['pos']])) $v['pos'] = $v['bill_gstin'] !== '' && isset(GST_STATES[substr($v['bill_gstin'], 0, 2)]) ? substr($v['bill_gstin'], 0, 2) : ($party['state_code'] ?? $home);
    $lines = lines_from_post($prodById);
    $err = quote_error($v, $lines);
    if (!$err && !can('products', 'add')) foreach ($lines as $l) if ((string)$l['new_artist'] !== '') $err = 'You don’t have access to add an artist or service. Choose one from the list, or type it under “What”.';
    if (!$err) {
        $lines = lines_new_artists($lines);
        $pdo = db();
        $pdo->beginTransaction();
        $id = quote_save($v, $lines, $id);
        $pdo->commit();
        if (!empty($_POST['keep_terms']) && !erp_user()) set_setting('quote_terms', $v['terms']);
        erp_log('quote_saved', quote($id)['number'] ?? (string)$id);
        flash('Quote saved. Check it below, then send it.');
        redirect('quote', ['id' => $id]);
    }
}
if (!$lines) $lines[] = ['product_id' => null, 'new_artist' => null, 'work' => '', 'city' => '', 'sac' => setting('default_sac', '999629'), 'qty' => 1, 'rate' => 0, 'gst_rate' => 18];
page_start($r ? 'Edit quote' : 'New quote', 'quotes');
echo head_row('QUOTE', $r ? 'Edit ' . $r['number'] : 'New quote');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<form method="post" class="inv-form" data-home="<?= h($home) ?>" data-kind="quote"><?= csrf_field() ?>
<div class="grid-main"><div class="stack">
  <section class="card fields">
    <label class="span2">Who is it for?<select name="party_id" data-party><option value="">Someone new: type below</option><?php foreach (parties('client') as $p): ?><option value="<?= (int)$p['id'] ?>" data-state="<?= h($p['state_code']) ?>" data-gstin="<?= h($p['gstin']) ?>" data-pname="<?= h($p['name']) ?>" data-pan="<?= h($p['pan']) ?>" data-address="<?= h($p['address']) ?>" data-email="<?= h($p['email']) ?>" data-phone="<?= h($p['phone']) ?>"<?= (int)$p['id'] === (int)$v['party_id'] ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></select></label>
    <div class="span2 billbox fields" data-billbox data-always><label class="span2">Name<input name="bill_name" value="<?= h($v['bill_name']) ?>" maxlength="200" data-b="name"></label>
      <label class="span2">Address (optional)<textarea name="bill_address" rows="2" data-b="address"><?= h($v['bill_address']) ?></textarea></label>
      <label>GSTIN (optional)<input name="bill_gstin" value="<?= h($v['bill_gstin']) ?>" maxlength="15" class="mono up" data-b="gstin"></label><label>PAN (optional)<input name="bill_pan" value="<?= h($v['bill_pan']) ?>" maxlength="10" class="mono up" data-b="pan"></label>
      <label>Phone / WhatsApp<input name="phone" value="<?= h($v['phone']) ?>" maxlength="40" inputmode="tel" data-b="phone"></label><label>Email<input type="email" name="email" value="<?= h($v['email']) ?>" maxlength="190" data-b="email"></label></div>
    <label class="span2">Client’s state (for GST)<select name="pos" data-pos><option value="">Same as the client’s state, or yours</option><?= state_options((string)$v['pos']) ?></select></label>
    <label>Date<input type="date" name="quote_date" value="<?= h($v['quote_date']) ?>" required></label><label>Valid until<input type="date" name="valid_until" value="<?= h((string)$v['valid_until']) ?>"></label>
    <label class="span2">Event (printed on the quote)<input name="event_ref" value="<?= h($v['event_ref']) ?>" maxlength="200" placeholder="Annual day, 10 Jan 2027, Mumbai"></label>
    <?php if (can('deals')): ?><label class="span2">Deal (optional)<select name="deal_id"><?= deal_options((int)$v['deal_id']) ?></select></label><?php endif; ?></section>
  <section class="card flush" id="sec-lines"><div class="card-h"><h2>Lines</h2><span class="muted small">Choose the artist and the work, and the price fills in</span></div><?= lines_fields($lines, 'client_fee') ?><div class="card-f"><button type="button" class="linkbtn" data-add>+ Add a line</button></div></section>
  <section class="card fields"><label class="span2">Terms (one on each line)<textarea name="terms" rows="4" maxlength="3000"><?= h($v['terms']) ?></textarea></label><?php if (!erp_user()): ?><label class="check span2"><input type="checkbox" name="keep_terms" value="1"> Use these terms on new quotes too</label><?php endif; ?></section>
</div>
<aside class="card dark stack sticky"><div class="eyebrow">WORKED OUT FOR YOU</div><div class="row"><span>Before GST</span><b data-o="taxable">—</b></div><div class="row" data-intra><span>CGST</span><b data-o="cgst">—</b></div><div class="row" data-intra><span>SGST</span><b data-o="sgst">—</b></div><div class="row" data-inter><span>IGST</span><b data-o="igst">—</b></div><hr><div class="row total"><span>Total</span><b data-o="total">—</b></div><p class="why" data-why></p>
<button class="btn pri" type="submit">Save quote</button><a class="small center" href="<?= h($r ? url('quote', ['id' => $id]) : url('quotes')) ?>">Cancel</a></aside></div></form>
<?php
page_end('fees.js');
