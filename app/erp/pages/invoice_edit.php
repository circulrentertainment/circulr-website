<?php
$id = get_int('id');
$inv = $id ? invoice($id) : null;
$kind = $inv ? $inv['kind'] : ((($_GET['kind'] ?? '') === 'purchase') ? 'purchase' : 'sale');
$isSale = $kind === 'sale';
if ($inv && ($inv['status'] === 'cancelled' || ($isSale && $inv['status'] !== 'draft'))) {
    flash($isSale ? 'An issued invoice can’t be changed. Cancel it and make a new one if something is wrong.' : 'A cancelled bill can’t be changed.', 'warn');
    redirect('invoice', ['id' => $id]);
}
$home = setting('biz_state', '18');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try { import_roster(); } catch (Throwable $e) { error_log('erp roster sync: ' . $e->getMessage()); }
}
$prodById = [];
foreach (products(false) as $p) $prodById[(int)$p['id']] = $p;
$np = array_merge(PARTY_BLANK, ['kind' => $isSale ? 'client' : 'vendor']);
$GST_RATES = ['0', '5', '12', '18', '28'];
$TDS_RATES = ['0' => 'No TDS', '1' => '1% (194C, individual)', '2' => '2% (194C, firm)', '10' => '10% (194J)'];
$err = '';

// Starting values
$v = [
    'party_id' => $inv['party_id'] ?? 0, 'inv_date' => $inv['inv_date'] ?? date('Y-m-d'),
    'due_date' => $inv['due_date'] ?? '', 'pos' => $inv['pos'] ?? '', 'event_ref' => $inv['event_ref'] ?? '',
    'notes' => $inv['notes'] ?? '', 'number' => $isSale ? '' : ($inv['number'] ?? ''), 'linked_id' => $inv['linked_id'] ?? 0,
    'tds_rate' => isset($inv['tds_rate']) ? rtrim(rtrim((string)$inv['tds_rate'], '0'), '.') : '0', 'booking_id' => $inv['booking_id'] ?? 0,
];
$lines = [];
foreach ($inv['lines'] ?? [] as $l) {
    $pr = $prodById[(int)$l['product_id']] ?? null;
    [$l['work'], $l['city']] = line_parts($l, $pr);
    $lines[] = $l;
}
if (!$inv && ($b = get_int('booking'))) {
    $bk = q('SELECT * FROM bookings WHERE id = ?', [$b])->fetch();
    if ($bk) {
        $v['booking_id'] = $b;
        $v['event_ref'] = trim($bk['request'] . ($bk['event_date'] ? ', ' . $bk['event_date'] : '') . ($bk['city'] ? ', ' . $bk['city'] : ''));
        $prod = $bk['artist'] ? q('SELECT * FROM erp_products WHERE name = ?', [$bk['artist']])->fetch() : null;
        $lines[] = ['product_id' => $prod['id'] ?? null, 'work' => $prod ? '' : (string)$bk['artist'], 'city' => (string)$bk['city'],
            'sac' => $prod['sac'] ?? setting('default_sac', '999629'), 'qty' => 1, 'rate' => 0, 'gst_rate' => $prod['gst_rate'] ?? 18];
        $pm = $bk['email'] ? q('SELECT id FROM erp_parties WHERE email = ? LIMIT 1', [$bk['email']])->fetchColumn() : false;
        if ($pm) $v['party_id'] = (int)$pm;
    }
}
if (!$lines) $lines[] = ['product_id' => null, 'work' => '', 'city' => '', 'sac' => setting('default_sac', '999629'), 'qty' => 1, 'rate' => 0, 'gst_rate' => 18];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['inv_date', 'due_date', 'pos'] as $k) $v[$k] = post($k, 10);
    $newParty = ($_POST['party_id'] ?? '') === 'new';
    $v['party_id'] = $newParty ? 'new' : (int)($_POST['party_id'] ?? 0);
    if ($newParty) $np = party_from_post('np_', $isSale ? 'client' : 'vendor');
    $v['event_ref'] = post('event_ref', 200);
    $v['notes'] = post('notes', 2000);
    $v['number'] = post('number', 40);
    $v['linked_id'] = (int)($_POST['linked_id'] ?? 0);
    $v['tds_rate'] = isset($TDS_RATES[$_POST['tds_rate'] ?? '']) ? (string)$_POST['tds_rate'] : '0';
    $v['booking_id'] = (int)($_POST['booking_id'] ?? 0);
    $L = $_POST['l'] ?? [];
    $lines = [];
    foreach ((array)($L['work'] ?? []) as $i => $w) {
        $pid = (int)($L['product_id'][$i] ?? 0);
        $pr = $prodById[$pid] ?? null;
        $row = [
            'product_id' => $pr ? $pid : null,
            'work' => clean_text($w, 200),
            'city' => clean_text($L['city'][$i] ?? '', 80),
            'sac' => preg_replace('/[^0-9]/', '', clean_text($L['sac'][$i] ?? '', 10)),
            'qty' => to_num($L['qty'][$i] ?? 1) ?: 1,
            'rate' => to_num($L['rate'][$i] ?? 0),
            'gst_rate' => in_array((string)($L['gst_rate'][$i] ?? '18'), $GST_RATES, true) ? (float)$L['gst_rate'][$i] : 18.0,
        ];
        $row['description'] = line_description($pr, $row['work'], $row['city']);
        if ($row['description'] === '' && $row['rate'] == 0) continue;
        $lines[] = $row;
    }
    $party = $newParty ? $np : party((int)$v['party_id']);
    if ($newParty) $err = party_error($np) ?: party_cert_error('np_cert');
    elseif (!$party) $err = $isSale ? 'Choose who the invoice is for, or upload their GST certificate.' : 'Choose who the bill is from.';
    if ($err) {}
    elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['inv_date'])) $err = 'Add the date.';
    elseif (!$lines) $err = 'Add at least one line.';
    elseif (array_filter($lines, function ($l) { return $l['description'] === ''; })) $err = 'Every line needs an artist or a description.';
    elseif (array_sum(array_map(function ($l) { return $l['qty'] * $l['rate']; }, $lines)) <= 0) $err = 'Type the rate for at least one line.';
    if ($v['pos'] === '' || !isset(GST_STATES[$v['pos']])) $v['pos'] = $party['state_code'] ?? $home;
    if (!$err) {
        if ($newParty) {
            $v['party_id'] = party_save($np);
            party_cert_store((int)$v['party_id'], 'np_cert');
            erp_log('party_added', $np['name']);
        } elseif (empty($party['cert_file'])) {
            party_cert_store((int)$v['party_id'], 'np_cert');
        }
        $intra = $v['pos'] === $home;
        $t = gst_totals($lines, $intra, (float)$v['tds_rate']);
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['due_date']) ? $v['due_date'] : null;
        $linked = $v['linked_id'] ?: null;
        $pdo = db();
        $pdo->beginTransaction();
        if ($inv) {
            q('UPDATE erp_invoices SET number = ?, party_id = ?, inv_date = ?, due_date = ?, pos = ?, intra = ?, event_ref = ?, notes = ?, linked_id = ?,
               taxable = ?, cgst = ?, sgst = ?, igst = ?, total = ?, tds_rate = ?, tds = ?, updated_at = NOW() WHERE id = ?',
              [$isSale ? $inv['number'] : $v['number'], $v['party_id'], $v['inv_date'], $due, $v['pos'], $intra ? 1 : 0, $v['event_ref'], $v['notes'], $linked,
               $t['taxable'], $t['cgst'], $t['sgst'], $t['igst'], $t['total'], (float)$v['tds_rate'], $t['tds'], $id]);
            q('DELETE FROM erp_invoice_lines WHERE invoice_id = ?', [$id]);
        } else {
            q("INSERT INTO erp_invoices (kind, number, party_id, inv_date, due_date, pos, intra, status, event_ref, notes, linked_id, booking_id,
               taxable, cgst, sgst, igst, total, tds_rate, tds, created_at, updated_at, fy)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), ?)",
              [$kind, $isSale ? '' : $v['number'], $v['party_id'], $v['inv_date'], $due, $v['pos'], $intra ? 1 : 0, $isSale ? 'draft' : 'issued',
               $v['event_ref'], $v['notes'], $linked, $v['booking_id'] ?: null, $t['taxable'], $t['cgst'], $t['sgst'], $t['igst'], $t['total'],
               (float)$v['tds_rate'], $t['tds'], fy_of($v['inv_date'])]);
            $id = (int)$pdo->lastInsertId();
        }
        foreach ($t['lines'] as $n => $l) {
            q('INSERT INTO erp_invoice_lines (invoice_id, pos_no, product_id, description, work, city, sac, qty, rate, gst_rate, amount, tax) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
              [$id, $n + 1, $l['product_id'], $l['description'], $l['work'], $l['city'], $l['sac'], $l['qty'], $l['rate'], $l['gst_rate'], $l['amount'], $l['tax']]);
        }
        $pdo->commit();
        if ($isSale && ($_POST['act'] ?? '') === 'issue') {
            $no = assign_number($id);
            erp_log('invoice_issued', $no);
            flash('Invoice ' . $no . ' issued.');
        } else {
            flash($isSale ? 'Draft saved.' : 'Bill saved.');
        }
        redirect('invoice', ['id' => $id]);
    }
}

$plist = parties($isSale ? 'client' : 'vendor');
$groups = [];
foreach (products() as $p) $groups[$p['category'] ?: 'Other'][] = $p;
ksort($groups);
$works = ['Corporate Show', 'Brand Work', 'College Fest', 'Wedding', 'Private Party', 'Club Gig', 'Concert', 'Content Collaboration', 'Hosting', 'Travel & Stay'];
foreach (q("SELECT DISTINCT work FROM erp_invoice_lines WHERE work <> '' ORDER BY work LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $w) if (!in_array($w, $works, true)) $works[] = $w;
$showNew = $v['party_id'] === 'new';
$sales = $isSale ? [] : q("SELECT i.id, i.number, p.name FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE i.kind = 'sale' AND i.status <> 'draft' ORDER BY i.inv_date DESC LIMIT 200")->fetchAll();
$title = $inv ? ($isSale ? 'Edit draft invoice' : 'Edit purchase bill') : ($isSale ? 'New sales invoice' : 'New purchase bill');
page_start($title, $isSale ? 'invoices' : 'bills');
echo head_row($isSale ? 'SALES' : 'PURCHASES', $title);
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="inv-form" data-home="<?= h($home) ?>" data-kind="<?= h($kind) ?>">
<?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int)$v['booking_id'] ?>">
<div class="grid-main">
<div class="stack">
  <section class="card fields" data-party-form>
    <label class="span2"><?= $isSale ? 'Bill to (client)' : 'Vendor (who you pay)' ?>
      <select name="party_id" required data-party>
        <option value="">Choose…</option>
        <option value="new"<?= $showNew ? ' selected' : '' ?>>+ New <?= $isSale ? 'client' : 'vendor' ?> (type in or upload their GST certificate)</option>
        <?php foreach ($plist as $p): ?><option value="<?= (int)$p['id'] ?>" data-state="<?= h($p['state_code']) ?>" data-gstin="<?= h($p['gstin']) ?>"<?= !$showNew && (int)$p['id'] === (int)$v['party_id'] ? ' selected' : '' ?>><?= h($p['name']) ?><?= $p['gstin'] ? ' · ' . h($p['gstin']) : '' ?></option><?php endforeach; ?>
      </select>
    </label>
    <?= cert_reader('np_cert') ?>
    <div class="span2 newparty fields" data-newparty<?= $showNew ? '' : ' hidden' ?>>
      <h3 class="span2">New <?= $isSale ? 'client' : 'vendor' ?></h3>
      <?= party_fields($np, 'np_') ?>
    </div>
    <?php if (!$isSale): ?><label>Their bill no.<input name="number" value="<?= h($v['number']) ?>" maxlength="40"></label><?php endif; ?>
    <label><?= $isSale ? 'Invoice date' : 'Bill date' ?><input type="date" name="inv_date" value="<?= h($v['inv_date']) ?>" required></label>
    <label>Payment due<input type="date" name="due_date" value="<?= h((string)$v['due_date']) ?>"></label>
    <label class="span2">Place of supply (client’s state)
      <select name="pos" data-pos><option value="">Same as the <?= $isSale ? 'client' : 'vendor' ?>’s state</option><?= state_options((string)$v['pos']) ?></select>
    </label>
    <?php if ($isSale): ?>
    <label class="span2">Event / reference (for your records)<input name="event_ref" value="<?= h($v['event_ref']) ?>" maxlength="200" placeholder="e.g. Annual day, 10 Jan 2027, Mumbai"></label>
    <?php else: ?>
    <label class="span2">For sales invoice
      <select name="linked_id"><option value="0">Not linked</option>
      <?php foreach ($sales as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)$s['id'] === (int)$v['linked_id'] ? ' selected' : '' ?>><?= h($s['number'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select>
    </label>
    <label>TDS to deduct<select name="tds_rate" data-tds><?php foreach ($TDS_RATES as $k => $l) echo '<option value="' . h($k) . '"' . ((string)$k === $v['tds_rate'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
    <?php endif; ?>
  </section>

  <section class="card flush">
    <div class="card-h"><h2>Lines</h2><span class="muted small">Pick the artist, say what it was, type the rate</span></div>
    <datalist id="works"><?php foreach ($works as $w) echo '<option value="' . h($w) . '">'; ?></datalist>
    <div class="lines" data-lines>
    <?php foreach ($lines as $l): ?>
      <div class="line">
        <label class="l-art">Artist<select name="l[product_id][]" data-prod><option value="">— Not an artist (type in “What”) —</option>
          <?php foreach ($groups as $cat => $ps): ?><optgroup label="<?= h($cat) ?>"><?php foreach ($ps as $p): ?><option value="<?= (int)$p['id'] ?>" data-name="<?= h($p['name']) ?>" data-sac="<?= h($p['sac']) ?>" data-gst="<?= h(rtrim(rtrim((string)$p['gst_rate'], '0'), '.')) ?>"<?= (int)$p['id'] === (int)($l['product_id'] ?? 0) ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></label>
        <label class="l-work">What<input name="l[work][]" value="<?= h($l['work'] ?? '') ?>" maxlength="200" list="works" placeholder="Corporate Show" data-work></label>
        <label class="l-city">City<input name="l[city][]" value="<?= h($l['city'] ?? '') ?>" maxlength="80" placeholder="Mumbai" data-city></label>
        <label class="l-sac">HSN/SAC<input name="l[sac][]" value="<?= h($l['sac']) ?>" maxlength="10" inputmode="numeric"></label>
        <label class="l-qty">Qty<input name="l[qty][]" value="<?= h(rtrim(rtrim((string)$l['qty'], '0'), '.') ?: '1') ?>" inputmode="decimal" data-qty></label>
        <label class="l-rate">Rate (₹)<input name="l[rate][]" value="<?= (float)$l['rate'] ? h(rtrim(rtrim((string)$l['rate'], '0'), '.')) : '' ?>" inputmode="decimal" class="rate" data-rate></label>
        <label class="l-gst">GST<select name="l[gst_rate][]" data-gstsel><?php foreach ($GST_RATES as $g) echo '<option value="' . $g . '"' . ((float)$g === (float)$l['gst_rate'] ? ' selected' : '') . '>' . $g . '%</option>'; ?></select></label>
        <button type="button" class="x l-x" data-remove aria-label="Remove this line">×</button>
        <p class="l-prints">Prints as: <b data-prints>—</b></p>
      </div>
    <?php endforeach; ?>
    </div>
    <div class="card-f"><button type="button" class="linkbtn" data-add>+ Add a line</button></div>
  </section>
  <section class="card fields">
    <label class="span2">Private notes (not printed)<textarea name="notes" rows="2"><?= h($v['notes']) ?></textarea></label>
  </section>
</div>
<aside class="card dark stack sticky">
  <div class="eyebrow">WORKED OUT FOR YOU</div>
  <div class="row"><span>Taxable value</span><b data-o="taxable">—</b></div>
  <div class="row" data-intra><span>CGST</span><b data-o="cgst">—</b></div>
  <div class="row" data-intra><span>SGST</span><b data-o="sgst">—</b></div>
  <div class="row" data-inter><span>IGST</span><b data-o="igst">—</b></div>
  <hr>
  <div class="row total"><span>Total</span><b data-o="total">—</b></div>
  <?php if (!$isSale): ?><div class="row"><span>TDS deducted</span><b data-o="tds">—</b></div><div class="row"><span>You pay the vendor</span><b data-o="net">—</b></div><?php endif; ?>
  <p class="why" data-why></p>
  <?php if ($isSale): ?>
    <button class="btn" type="submit" name="act" value="draft">Save draft</button>
    <button class="btn pri" type="submit" name="act" value="issue" data-confirm="Issue this invoice? It gets the next invoice number and can’t be edited afterwards.">Save &amp; issue</button>
  <?php else: ?>
    <button class="btn pri" type="submit" name="act" value="save">Save bill</button>
  <?php endif; ?>
  <a class="small center" href="<?= h($inv ? url('invoice', ['id' => $inv['id']]) : url($isSale ? 'invoices' : 'bills')) ?>">Cancel</a>
</aside>
</div>
</form>
<?php
page_end();
