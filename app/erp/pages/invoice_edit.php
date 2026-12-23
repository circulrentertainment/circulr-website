<?php
$id = get_int('id');
$inv = $id ? invoice($id) : null;
$kind = $inv ? $inv['kind'] : ((($_GET['kind'] ?? '') === 'purchase') ? 'purchase' : 'sale');
$isSale = $kind === 'sale';
$uploaded = $inv && !empty($inv['uploaded']); // made before the ERP and uploaded: always editable
$ownNumber = $isSale && $uploaded;
if ($inv && ($inv['status'] === 'cancelled' || ($isSale && $inv['status'] !== 'draft' && !$uploaded))) {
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
    'notes' => $inv['notes'] ?? '', 'number' => $isSale && !$uploaded ? '' : ($inv['number'] ?? ''),
    'tax_type' => $inv && (bool)$inv['intra'] !== ($inv['pos'] === $home) ? ($inv['intra'] ? 'intra' : 'inter') : '',
    'round_off' => (float)($inv['round_off'] ?? 0), 'linked_id' => $inv['linked_id'] ?? 0,
    'want_number' => $inv['want_number'] ?? '',
    'bill_name' => $inv['bill_name'] ?? '', 'bill_address' => (string)($inv['bill_address'] ?? ''), 'bill_gstin' => $inv['bill_gstin'] ?? '', 'bill_pan' => $inv['bill_pan'] ?? '',
    'update_client' => '1',
    'tds_rate' => isset($inv['tds_rate']) ? rtrim(rtrim((string)$inv['tds_rate'], '0'), '.') : '0', 'booking_id' => $inv['booking_id'] ?? 0,
];
if ($inv && $v['bill_name'] === '' && $inv['party']) {
    $v['bill_name'] = $inv['party']['name']; $v['bill_address'] = (string)$inv['party']['address'];
    $v['bill_gstin'] = $inv['party']['gstin']; $v['bill_pan'] = $inv['party']['pan'];
}
$lines = [];
foreach ($inv['lines'] ?? [] as $l) {
    $pr = $prodById[(int)$l['product_id']] ?? null;
    [$l['work'], $l['city']] = line_parts($l, $pr);
    $lines[] = $l;
}
if (!$inv && ($b = get_int('booking')) && can('bookings')) {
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
if (!$lines) $lines[] = ['product_id' => null, 'new_artist' => null, 'work' => '', 'city' => '', 'sac' => setting('default_sac', '999629'), 'qty' => 1, 'rate' => 0, 'gst_rate' => 18];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['inv_date', 'due_date', 'pos'] as $k) $v[$k] = post($k, 10);
    $newParty = ($_POST['party_id'] ?? '') === 'new';
    $v['party_id'] = $newParty ? 'new' : (int)($_POST['party_id'] ?? 0);
    if ($newParty) $np = party_from_post('np_', $isSale ? 'client' : 'vendor');
    $v['event_ref'] = post('event_ref', 200);
    $v['notes'] = post('notes', 2000);
    $v['number'] = post('number', 40);
    $v['tax_type'] = in_array($_POST['tax_type'] ?? '', ['intra', 'inter'], true) ? $_POST['tax_type'] : '';
    $v['round_off'] = round_off_value($_POST['round_off'] ?? 0);
    $v['want_number'] = $isSale && !$ownNumber ? post('want_number', 40) : '';
    foreach (['bill_name' => 200, 'bill_gstin' => 20, 'bill_pan' => 12] as $k => $mx) $v[$k] = post($k, $mx);
    $v['bill_gstin'] = strtoupper(str_replace(' ', '', $v['bill_gstin']));
    $v['bill_pan'] = strtoupper(str_replace(' ', '', $v['bill_pan']));
    $v['bill_address'] = post('bill_address', 1000);
    $v['update_client'] = isset($_POST['update_client']) ? '1' : '';
    $v['linked_id'] = (int)($_POST['linked_id'] ?? 0);
    $v['tds_rate'] = isset($TDS_RATES[$_POST['tds_rate'] ?? '']) ? (string)$_POST['tds_rate'] : '0';
    $v['booking_id'] = (int)($_POST['booking_id'] ?? 0);
    $L = $_POST['l'] ?? [];
    $lines = [];
    foreach ((array)($L['work'] ?? []) as $i => $w) {
        $isNewArtist = ($L['product_id'][$i] ?? '') === 'new';
        $pid = (int)($L['product_id'][$i] ?? 0);
        $pr = $isNewArtist ? null : ($prodById[$pid] ?? null);
        $newArtist = $isNewArtist ? clean_text($L['new_artist'][$i] ?? '', 200) : '';
        if ($isNewArtist && $newArtist !== '') $pr = ['name' => $newArtist];
        $row = [
            'product_id' => ($pr && !$isNewArtist) ? $pid : null,
            'new_artist' => $isNewArtist ? $newArtist : null,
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
    if ($newParty && !can('parties', 'add')) $err = 'You don’t have access to add a ' . ($isSale ? 'client' : 'vendor') . '. Ask the owner to add them first.';
    elseif ($newParty) $err = party_error($np) ?: party_cert_error('np_cert');
    elseif (!$party) $err = $isSale ? 'Choose who the invoice is for, or upload their GST certificate.' : 'Choose who the bill is from.';
    if (!$err && $ownNumber) $err = number_error($v['number'], (int)$id);
    if (!$err && $isSale && $v['want_number'] !== '') $err = number_error($v['want_number'], (int)$id);
    if (!$err && array_filter($lines, function ($l) { return $l['new_artist'] === ''; })) $err = 'Type the name of the new artist or service, or pick one from the list.';
    if (!$err && !can('products', 'add')) foreach ($lines as $l) {
        if ((string)$l['new_artist'] !== '' && !q('SELECT COUNT(*) FROM erp_products WHERE LOWER(name) = LOWER(?)', [$l['new_artist']])->fetchColumn()) $err = 'You don’t have access to add an artist or service. Choose one from the list, or type it under “What”.';
    }
    if (!$err && !$newParty && $party) {
        if ($v['bill_name'] === '') $v['bill_name'] = $party['name'];
        if ($v['bill_gstin'] !== '' && !gstin_valid($v['bill_gstin'])) $err = 'The client’s GSTIN doesn’t look right: it should be 15 characters, like 27AAAAA0000A1Z5.';
        elseif ($v['bill_pan'] !== '' && !pan_valid($v['bill_pan'])) $err = 'The client’s PAN doesn’t look right: it should be like AAAAA0000A.';
    }
    if ($err) {}
    elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['inv_date'])) $err = 'Add the date.';
    elseif (!$lines) $err = 'Add at least one line.';
    elseif (array_filter($lines, function ($l) { return $l['description'] === ''; })) $err = 'Every line needs an artist or a description.';
    elseif (array_sum(array_map(function ($l) { return $l['qty'] * $l['rate']; }, $lines)) <= 0) $err = 'Type the rate for at least one line.';
    if ($v['pos'] === '' || !isset(GST_STATES[$v['pos']])) $v['pos'] = $party['state_code'] ?? $home;
    if (!$isSale) {
        $pre = gst_totals($lines, true, (float)$v['tds_rate']); // the split doesn't matter here, only the amounts
        $comm = commission_from_post((float)$pre['taxable']);
        if (!$err) $err = commission_error($comm, (float)$pre['taxable'], round($pre['total'] + $v['round_off'] - $pre['tds'] + (float)($inv['adj'] ?? 0), 2));
        $v = ['commission_rate' => $comm[0], 'commission' => $comm[1], 'commission_mode' => $comm[2], 'commission_got' => $comm[3]] + $v;
    }
    if (!$err) {
        foreach ($lines as &$ln) {
            if ($ln['new_artist'] === null) continue;
            $found = q('SELECT id FROM erp_products WHERE LOWER(name) = LOWER(?) LIMIT 1', [$ln['new_artist']])->fetchColumn();
            if (!$found) {
                q("INSERT INTO erp_products (code, name, category, city, sac, gst_rate, active, source, created_at) VALUES (?, ?, 'Added in ERP', ?, ?, ?, 1, 'erp', NOW())",
                  [next_product_code(), $ln['new_artist'], $ln['city'], $ln['sac'], $ln['gst_rate']]);
                $found = db()->lastInsertId();
                erp_log('artist_added', $ln['new_artist']);
            }
            $ln['product_id'] = (int)$found;
        }
        unset($ln);
        if ($newParty) {
            foreach (['name', 'address', 'gstin', 'pan'] as $k) $v['bill_' . $k] = $np[$k];
            $v['party_id'] = party_save($np);
            party_cert_store((int)$v['party_id'], 'np_cert');
            erp_log('party_added', $np['name']);
        } else {
            if (empty($party['cert_file']) && can('parties', 'edit')) party_cert_store((int)$v['party_id'], 'np_cert');
            if ($v['update_client'] && can('parties', 'edit')) {
                $st = $v['bill_gstin'] !== '' ? substr($v['bill_gstin'], 0, 2) : $party['state_code'];
                q('UPDATE erp_parties SET name = ?, address = ?, gstin = ?, pan = ?, state_code = ? WHERE id = ?',
                  [$v['bill_name'], $v['bill_address'], $v['bill_gstin'], $v['bill_pan'] ?: ($v['bill_gstin'] !== '' ? substr($v['bill_gstin'], 2, 10) : ''), isset(GST_STATES[$st]) ? $st : $party['state_code'], $v['party_id']]);
            }
        }
        if ($v['bill_pan'] === '' && $v['bill_gstin'] !== '') $v['bill_pan'] = substr($v['bill_gstin'], 2, 10);
        if (!$isSale && !$newParty) foreach (['name', 'address', 'gstin', 'pan'] as $k) $v['bill_' . $k] = (string)$party[$k];
        $intra = $v['tax_type'] !== '' ? $v['tax_type'] === 'intra' : $v['pos'] === $home;
        $t = gst_totals($lines, $intra, (float)$v['tds_rate']);
        $t['total'] = round($t['total'] + $v['round_off'], 2);
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['due_date']) ? $v['due_date'] : null;
        $linked = $v['linked_id'] ?: null;
        $pdo = db();
        $pdo->beginTransaction();
        if ($inv) {
            q('UPDATE erp_invoices SET number = ?, party_id = ?, inv_date = ?, due_date = ?, pos = ?, intra = ?, event_ref = ?, notes = ?, linked_id = ?,
               taxable = ?, cgst = ?, sgst = ?, igst = ?, total = ?, tds_rate = ?, tds = ?, updated_at = NOW() WHERE id = ?',
              [$isSale && !$ownNumber ? $inv['number'] : $v['number'], $v['party_id'], $v['inv_date'], $due, $v['pos'], $intra ? 1 : 0, $v['event_ref'], $v['notes'], $linked,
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
        q('UPDATE erp_invoices SET round_off = ?, want_number = ?, bill_name = ?, bill_address = ?, bill_gstin = ?, bill_pan = ? WHERE id = ?',
          [$v['round_off'], $v['want_number'], $v['bill_name'], $v['bill_address'], $v['bill_gstin'], $v['bill_pan'], $id]);
        foreach ($t['lines'] as $n => $l) {
            q('INSERT INTO erp_invoice_lines (invoice_id, pos_no, product_id, description, work, city, sac, qty, rate, gst_rate, amount, tax) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
              [$id, $n + 1, $l['product_id'], $l['description'], $l['work'], $l['city'], $l['sac'], $l['qty'], $l['rate'], $l['gst_rate'], $l['amount'], $l['tax']]);
        }
        if (!$isSale) commission_store((int)$id, $comm);
        if ($ownNumber) {
            $fy = fy_of($v['inv_date']);
            q('UPDATE erp_invoices SET fy = ?, seq = ? WHERE id = ?', [$fy, free_seq(seq_from_number($v['number'], $fy), $fy, $id), $id]);
        } elseif (!$isSale) {
            q('UPDATE erp_invoices SET fy = ? WHERE id = ?', [fy_of($v['inv_date']), $id]);
        }
        $pdo->commit();
        if ($inv) payment_status_refresh($id); // a changed total can change paid / unpaid
        if ($isSale && !$ownNumber && ($_POST['act'] ?? '') === 'issue') {
            $no = assign_number($id);
            erp_log('invoice_issued', $no);
            flash('Invoice ' . $no . ' issued.');
        } else {
            flash($ownNumber ? 'Invoice ' . $v['number'] . ' saved.' : ($isSale ? 'Draft saved.' : 'Bill saved.'));
        }
        redirect('invoice', ['id' => $id]);
    }
}

$plist = parties($isSale ? 'client' : 'vendor');
$groups = [];
foreach (products() as $p) $groups[$p['category'] ?: 'Other'][] = $p;
ksort($groups);
if (isset($groups['Services'])) $groups = ['Services' => $groups['Services']] + $groups; // services first, then artists
$works = ['Corporate Show', 'Brand Work', 'College Fest', 'Wedding', 'Private Party', 'Club Gig', 'Concert', 'Content Collaboration', 'Hosting', 'Travel & Stay'];
foreach (q("SELECT DISTINCT work FROM erp_invoice_lines WHERE work <> '' ORDER BY work LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $w) if (!in_array($w, $works, true)) $works[] = $w;
$showNew = $v['party_id'] === 'new';
$sales = $isSale || !can('invoices') ? [] : q("SELECT i.id, i.number, p.name FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE i.kind = 'sale' AND i.status <> 'draft' ORDER BY i.inv_date DESC LIMIT 200")->fetchAll();
$title = $inv ? ($ownNumber ? 'Edit uploaded invoice' : ($isSale ? 'Edit draft invoice' : 'Edit purchase bill')) : ($isSale ? 'New sales invoice' : 'New purchase bill');
page_start($title, $isSale ? 'invoices' : 'bills');
echo head_row($isSale ? 'SALES' : 'PURCHASES', $title, $inv && invoice_file_path($inv) !== '' ? '<a class="btn" target="_blank" rel="noopener" href="' . h(url('invoicefile', ['id' => $inv['id']])) . '">Open uploaded file</a>' : '');
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" enctype="multipart/form-data" class="inv-form" data-home="<?= h($home) ?>" data-kind="<?= h($kind) ?>">
<?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int)$v['booking_id'] ?>">
<div class="grid-main">
<div class="stack">
  <section class="card fields" data-party-form id="sec-client">
    <?php if ($inv && !party((int)$inv['party_id'])): ?><p class="flash warn span2" role="status">The <?= $isSale ? 'client' : 'vendor' ?> on this <?= $isSale ? 'draft' : 'bill' ?> (<?= h($inv['party']['name']) ?>) was deleted. Choose another, or add them again as new.</p><?php endif; ?>
    <label class="span2"><?= $isSale ? 'Bill to (client)' : 'Vendor (who you pay)' ?>
      <select name="party_id" required data-party>
        <option value="">Choose…</option>
        <?php if (can('parties', 'add')): ?><option value="new"<?= $showNew ? ' selected' : '' ?>>+ New <?= $isSale ? 'client' : 'vendor' ?> (type in or upload their GST certificate)</option><?php endif; ?>
        <?php foreach ($plist as $p): ?><option value="<?= (int)$p['id'] ?>" data-state="<?= h($p['state_code']) ?>" data-gstin="<?= h($p['gstin']) ?>" data-pname="<?= h($p['name']) ?>" data-pan="<?= h($p['pan']) ?>" data-address="<?= h($p['address']) ?>"<?= !$showNew && (int)$p['id'] === (int)$v['party_id'] ? ' selected' : '' ?>><?= h($p['name']) ?><?= $p['gstin'] ? ' · ' . h($p['gstin']) : '' ?></option><?php endforeach; ?>
      </select>
    </label>
    <?= can('parties', 'add|edit') ? cert_reader('np_cert') : '' ?>
    <div class="span2 newparty fields" data-newparty<?= $showNew ? '' : ' hidden' ?>>
      <h3 class="span2">New <?= $isSale ? 'client' : 'vendor' ?></h3>
      <?= party_fields($np, 'np_') ?>
    </div>
    <?php if ($isSale): ?>
    <div class="span2 billbox fields" data-billbox<?= $showNew || !$v['party_id'] ? ' hidden' : '' ?>>
      <h3 class="span2">Bill to, as printed on this invoice</h3>
      <label class="span2">Name<input name="bill_name" value="<?= h($v['bill_name']) ?>" maxlength="200" data-b="name"></label>
      <label class="span2">Address (each line as it should print)<textarea name="bill_address" rows="3" data-b="address"><?= h($v['bill_address']) ?></textarea></label>
      <label>GSTIN<input name="bill_gstin" value="<?= h($v['bill_gstin']) ?>" maxlength="15" class="mono up" data-b="gstin"></label>
      <label>PAN<input name="bill_pan" value="<?= h($v['bill_pan']) ?>" maxlength="10" class="mono up" data-b="pan"></label>
      <?php if (can('parties', 'edit')): ?><label class="span2 check"><input type="checkbox" name="update_client" value="1"<?= $v['update_client'] ? ' checked' : '' ?>> Save these changes to the client too, for future invoices</label><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (!$isSale): ?><label>Their bill no.<input name="number" value="<?= h($v['number']) ?>" maxlength="40"></label><?php endif; ?>
    <?php if ($ownNumber): ?><label class="span2" id="sec-details">Invoice number<input name="number" value="<?= h($v['number']) ?>" maxlength="40" class="mono" required></label><?php endif; ?>
    <?php if ($isSale && !$ownNumber): ?><label class="span2" id="sec-details">Invoice number<input name="want_number" value="<?= h($v['want_number']) ?>" maxlength="40" class="mono" placeholder="Automatic: <?= h(next_invoice_number_preview()) ?>">
      <span class="hint">Leave empty for the next number in order, or type your own. It is given when you issue the invoice.</span></label><?php endif; ?>
    <label><?= $isSale ? 'Invoice date' : 'Bill date' ?><input type="date" name="inv_date" value="<?= h($v['inv_date']) ?>" required></label>
    <label>Payment due<input type="date" name="due_date" value="<?= h((string)$v['due_date']) ?>"></label>
    <label class="span2">Place of supply (client’s state)
      <select name="pos" data-pos><option value="">Same as the <?= $isSale ? 'client' : 'vendor' ?>’s state</option><?= state_options((string)$v['pos']) ?></select>
    </label>
    <?php if (!$isSale): ?><div class="span2"><?= commission_fields(isset($v['commission']) ? $v : ($inv ?: [])) ?></div><?php endif; ?>
    <?php if (!$isSale || $uploaded): ?>
    <label>GST charged as<select name="tax_type" data-taxtype><?php foreach (['' => 'Automatic, from the state', 'intra' => 'CGST + SGST', 'inter' => 'IGST'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $v['tax_type'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
    <label>Round off (₹)<input name="round_off" value="<?= $v['round_off'] ? h(number_format((float)$v['round_off'], 2, '.', '')) : '' ?>" inputmode="decimal" placeholder="0.00" data-round></label>
    <?php endif; ?>
    <?php if ($isSale): ?>
    <label class="span2">Event / reference (for your records)<input name="event_ref" value="<?= h($v['event_ref']) ?>" maxlength="200" placeholder="e.g. Annual day, 10 Jan 2027, Mumbai"></label>
    <?php else: ?>
    <label class="span2">For sales invoice
      <select name="linked_id"><option value="0">Not linked</option><?php if ($v['linked_id'] && !can('invoices')) echo '<option value="' . (int)$v['linked_id'] . '" selected>Keep the invoice it is linked to</option>'; ?>
      <?php foreach ($sales as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)$s['id'] === (int)$v['linked_id'] ? ' selected' : '' ?>><?= h($s['number'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select>
    </label>
    <label>TDS to deduct<select name="tds_rate" data-tds><?php foreach ($TDS_RATES as $k => $l) echo '<option value="' . h($k) . '"' . ((string)$k === $v['tds_rate'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
    <?php endif; ?>
  </section>

  <section class="card flush" id="sec-lines">
    <div class="card-h"><h2>Lines</h2><span class="muted small">Pick the artist, say what it was, type the rate</span></div>
    <datalist id="works"><?php foreach ($works as $w) echo '<option value="' . h($w) . '">'; ?></datalist>
    <div class="lines" data-lines>
    <?php foreach ($lines as $l): ?>
      <div class="line">
        <div class="l-art"><label>Artist or service<select name="l[product_id][]" data-prod><option value="">— Neither (type it in “What”) —</option>
          <?php if (can('products', 'add')): ?><option value="new"<?= ($l['new_artist'] ?? null) !== null ? ' selected' : '' ?>>+ New artist or service (type the name)</option><?php endif; ?>
          <?php foreach ($groups as $cat => $ps): ?><optgroup label="<?= h($cat) ?>"><?php foreach ($ps as $p): ?><option value="<?= (int)$p['id'] ?>" data-name="<?= h($p['name']) ?>" data-sac="<?= h($p['sac']) ?>" data-gst="<?= h(rtrim(rtrim((string)$p['gst_rate'], '0'), '.')) ?>"<?= (int)$p['id'] === (int)($l['product_id'] ?? 0) ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></label>
          <input name="l[new_artist][]" value="<?= h((string)($l['new_artist'] ?? '')) ?>" maxlength="200" placeholder="Name of the artist or service" aria-label="New artist or service" data-newart<?= ($l['new_artist'] ?? null) !== null ? '' : ' hidden' ?>></div>
        <div class="l-work"><label>What<select data-worksel hidden><option value="">Choose…</option><?php foreach ($works as $w) echo '<option>' . h($w) . '</option>'; ?><option value="__other">+ Something else (type it)</option></select>
          <input name="l[work][]" value="<?= h($l['work'] ?? '') ?>" maxlength="200" list="works" placeholder="Corporate Show" aria-label="What it was" data-work></label></div>
        <label class="l-city">City<input name="l[city][]" value="<?= h($l['city'] ?? '') ?>" maxlength="80" placeholder="Mumbai" data-city></label>
        <label class="l-sac">HSN/SAC<input name="l[sac][]" value="<?= h($l['sac']) ?>" maxlength="10" inputmode="numeric"></label>
        <label class="l-qty">Qty<input name="l[qty][]" value="<?= h((float)$l['qty'] ? plain_num($l['qty']) : '1') ?>" inputmode="decimal" data-qty></label>
        <label class="l-rate">Rate (₹)<input name="l[rate][]" value="<?= (float)$l['rate'] ? h(plain_num($l['rate'])) : '' ?>" inputmode="decimal" class="rate" data-rate></label>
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
  <?php if (!$isSale || $uploaded): ?><div class="row"><span>Round off</span><b data-o="round">—</b></div><?php endif; ?>
  <hr>
  <div class="row total"><span>Total</span><b data-o="total">—</b></div>
  <?php if (!$isSale): ?><div class="row"><span>TDS deducted</span><b data-o="tds">—</b></div><div class="row"><span>You pay the vendor</span><b data-o="net">—</b></div><?php endif; ?>
  <p class="why" data-why></p>
  <?php if ($ownNumber): ?>
    <button class="btn pri" type="submit" name="act" value="save">Save changes</button>
  <?php elseif ($isSale): ?>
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
