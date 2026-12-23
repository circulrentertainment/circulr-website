<?php
// Saving invoices and bills made before the ERP. The browser reads each file and fills a form,
// the owner checks it, and this saves one invoice at a time with its client or vendor and the file.

const IMPORT_GST_RATES = ['0', '5', '12', '18', '28'];
const IMPORT_TDS_RATES = ['0', '1', '2', '10'];

function invoice_file_dir(): string
{
    $d = CIRCULR_PRIVATE . '/invoice-files';
    if (!is_dir($d)) mkdir($d, 0700, true);
    return $d;
}

/** Full path of the file an invoice was read from, or '' if it has none. */
function invoice_file_path(array $inv): string
{
    $f = (string)($inv['source_file'] ?? '');
    return preg_match('/^inv-\d+\.(pdf|jpg|png)$/', $f) && is_file(invoice_file_dir() . '/' . $f) ? invoice_file_dir() . '/' . $f : '';
}

function name_key(string $s): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s)) ?? '';
}

/** The saved client or vendor these details belong to: by GSTIN, else by name when the GSTINs don't disagree. */
function party_match(array $v): ?array
{
    if ($v['gstin'] !== '') {
        $r = q('SELECT * FROM erp_parties WHERE gstin = ? LIMIT 1', [$v['gstin']])->fetch();
        if ($r) return $r;
    }
    $key = name_key($v['name']);
    if ($key === '') return null;
    foreach (parties() as $r) {
        if (name_key($r['name']) !== $key) continue;
        if ($v['gstin'] !== '' && $r['gstin'] !== '') continue; // same name, another registration
        return $r;
    }
    return null;
}

/** "Artist - Corporate Show - City" back into its parts, when the artist or service is one you have. */
function split_description(string $d): array
{
    $bits = array_values(array_filter(array_map('trim', preg_split('/\s+[-–—]\s+/u', $d) ?: []), 'strlen'));
    if (!$bits) return [null, $d, ''];
    $p = q('SELECT id FROM erp_products WHERE LOWER(name) = LOWER(?) LIMIT 1', [$bits[0]])->fetchColumn();
    if (!$p) return [null, $d, ''];
    array_shift($bits);
    $city = count($bits) > 1 ? array_pop($bits) : '';
    if (mb_strlen($city) > 80) { $bits[] = $city; $city = ''; }
    return [(int)$p, implode(' - ', $bits), $city];
}

/** Saves one checked invoice from the upload page. Returns ['ok' => bool, ...] for the browser. */
function import_invoice(string $kind): array
{
    $isSale = $kind === 'sale';
    $fail = function (string $m): array { return ['ok' => false, 'error' => $m]; };
    $isDate = function (string $d): bool { return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };

    // The file
    if ($e = doc_upload_error('doc', true)) return $fail($e);
    $f = $_FILES['doc'];
    $ext = cert_type($f['tmp_name']);

    // The details
    $number = preg_replace('/\s+/', ' ', post('number', 40));
    $date = post('inv_date', 10);
    $due = post('due_date', 10);
    if ($isSale && ($e = number_error($number))) return $fail($e);
    if (!$isDate($date)) return $fail('Add the date on the ' . ($isSale ? 'invoice.' : 'bill.'));
    $v = party_from_post('', $isSale ? 'client' : 'vendor');
    $v['kind'] = $isSale ? 'client' : 'vendor';
    if ($v['name'] === '') return $fail('Add the ' . $v['kind'] . '’s name.');
    if ($v['gstin'] !== '' && $v['gstin'] === strtoupper(setting('biz_gstin'))) return $fail('That GSTIN is your own. Type the ' . $v['kind'] . '’s GSTIN, or leave it empty.');
    $have = party_match($v);
    if ($e = party_error($v, $have ? (int)$have['id'] : 0)) return $fail($e);
    if (!$have && !can('parties', 'add')) return $fail('“' . $v['name'] . '” isn’t saved as a ' . $v['kind'] . ' yet, and you don’t have access to add one. Ask the owner to add them first.');
    if (!$isSale && $number !== '' && $have
        && q("SELECT COUNT(*) FROM erp_invoices WHERE kind = 'purchase' AND party_id = ? AND number = ? AND status <> 'cancelled'", [$have['id'], $number])->fetchColumn()) {
        return $fail('Bill ' . $number . ' from ' . $have['name'] . ' is already saved.');
    }
    if (!$isSale && $number !== '') {
        foreach (q('SELECT payee, gstin FROM erp_expenses WHERE bill_no = ?', [$number])->fetchAll() as $r) {
            if (($v['gstin'] !== '' && $r['gstin'] === $v['gstin']) || name_key($r['payee']) === name_key($v['name'])) return $fail('Bill ' . $number . ' is already saved under Expenses. Adding it here too would count it twice.');
        }
    }

    $lines = [];
    $L = is_array($_POST['l'] ?? null) ? $_POST['l'] : [];
    foreach ((array)($L['desc'] ?? []) as $i => $d) {
        $d = clean_text($d, 255);
        $rate = to_num($L['rate'][$i] ?? 0);
        if ($d === '' && $rate == 0) continue;
        if ($d === '') return $fail('Every line needs a description.');
        [$pid, $work, $city] = split_description($d);
        $g = (string)($L['gst_rate'][$i] ?? '0');
        $lines[] = ['product_id' => $pid, 'description' => $d, 'work' => mb_substr($work, 0, 200), 'city' => $city,
            'sac' => substr(preg_replace('/\D/', '', clean_text($L['sac'][$i] ?? '', 12)), 0, 10),
            'qty' => to_num($L['qty'][$i] ?? 1) ?: 1, 'rate' => $rate, 'gst_rate' => in_array($g, IMPORT_GST_RATES, true) ? (float)$g : 0.0];
    }
    if (!$lines) return $fail('Add at least one line with its amount.');
    $home = setting('biz_state', '18');
    $mode = $_POST['tax_type'] ?? '';
    $intra = $mode === 'intra' || ($mode !== 'inter' && $v['state_code'] === $home);
    $tdsRate = !$isSale && in_array((string)($_POST['tds_rate'] ?? '0'), IMPORT_TDS_RATES, true) ? (float)$_POST['tds_rate'] : 0.0;
    $t = gst_totals($lines, $intra, $tdsRate);
    if ($t['taxable'] <= 0) return $fail('Type the amount for at least one line.');
    $round = round_off_value($_POST['round_off'] ?? 0);
    $total = round($t['total'] + $round, 2);
    $payable = round($total - $t['tds'], 2);
    $comm = $isSale ? [0.0, 0.0, '', null] : commission_from_post((float)$t['taxable']);
    if (!$isSale && ($e = commission_error($comm, (float)$t['taxable'], $payable))) return $fail($e);
    if ($comm[2] === 'deduct') $payable = round($payable - $comm[1], 2);
    $paidMode = $_POST['paid'] ?? '';
    $paidAmt = $paidMode === 'full' ? $payable : ($paidMode === 'part' ? round(to_num($_POST['paid_amount'] ?? 0), 2) : 0.0);
    $paidOn = post('paid_on', 10);
    if (!$isDate($paidOn)) $paidOn = $date;
    if ($paidMode === 'part' && ($e = payment_error($paidAmt, $paidOn, $payable))) return $fail($e);
    $paid = $paidAmt >= $payable - 0.005;

    $pdo = db();
    $pdo->beginTransaction();
    $dest = '';
    try {
        if ($have) {
            // Fill what was missing, never replace what is already saved.
            $partyId = (int)$have['id'];
            $row = $have;
            foreach (['gstin', 'pan', 'address', 'city', 'state_code', 'email', 'phone'] as $k) if ((string)$row[$k] === '') $row[$k] = $v[$k];
            if ($have['gstin'] === '' && $v['gstin'] !== '') $row['state_code'] = substr($v['gstin'], 0, 2);
            if ($have['kind'] !== $v['kind']) $row['kind'] = 'both';
            if (can('parties', 'edit')) party_save($row, $partyId);
        } else {
            $partyId = party_save($v);
            erp_log('party_added', $v['name']);
        }
        $fy = fy_of($date);
        $seq = $isSale ? free_seq(seq_from_number($number, $fy), $fy, 0) : null;
        q("INSERT INTO erp_invoices (kind, number, fy, seq, party_id, inv_date, due_date, pos, intra, status, event_ref, notes, taxable, cgst, sgst, igst, total, round_off,
             tds_rate, tds, bill_name, bill_address, bill_gstin, bill_pan, uploaded, created_at, updated_at, issued_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW(), ?)",
          [$kind, $number, $fy, $seq, $partyId, $date, $isDate($due) ? $due : null, $v['state_code'], $intra ? 1 : 0, $paid ? 'paid' : 'issued',
           $t['taxable'], $t['cgst'], $t['sgst'], $t['igst'], $total, $round, $tdsRate, $t['tds'], $v['name'], $v['address'], $v['gstin'], $v['pan'], $date . ' 00:00:00']);
        $id = (int)$pdo->lastInsertId();
        foreach ($t['lines'] as $n => $l) {
            q('INSERT INTO erp_invoice_lines (invoice_id, pos_no, product_id, description, work, city, sac, qty, rate, gst_rate, amount, tax) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
              [$id, $n + 1, $l['product_id'], $l['description'], $l['work'], $l['city'], $l['sac'], $l['qty'], $l['rate'], $l['gst_rate'], $l['amount'], $l['tax']]);
        }
        if (!$isSale) commission_store($id, $comm);
        if ($paidAmt > 0) {
            q('INSERT INTO erp_payments (invoice_id, paid_on, amount, mode, reference, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
              [$id, $paidOn, $paidAmt, in_array($_POST['paid_mode'] ?? '', ['Bank transfer', 'UPI', 'Cheque', 'Cash', 'Card'], true) ? $_POST['paid_mode'] : '', $paid ? 'Marked paid when uploaded' : 'Part payment added when uploaded']);
        }
        $name = 'inv-' . $id . '.' . $ext;
        $dest = invoice_file_dir() . '/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('could not store the uploaded invoice');
        @chmod($dest, 0600);
        q('UPDATE erp_invoices SET source_file = ? WHERE id = ?', [$name, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('erp import: ' . $e->getMessage());
        return $fail('This one couldn’t be saved. Nothing was stored for it; try again.');
    }
    erp_log($isSale ? 'invoice_uploaded' : 'bill_uploaded', ($number !== '' ? $number : 'Bill #' . $id) . ' ' . $v['name'] . ' ' . $total);
    return ['ok' => true, 'id' => $id, 'url' => url('invoice', ['id' => $id]), 'edit' => url('invoice_edit', ['id' => $id]), 'party' => $have ? $have['name'] : $v['name'], 'party_new' => !$have, 'total' => $total];
}

/** Rounding on a bill, e.g. 0.40 or -0.25. Anything of 100 or more is not rounding. */
function round_off_value($v): float
{
    $n = round(to_num($v), 2);
    return abs($n) < 100 ? $n : 0.0;
}
