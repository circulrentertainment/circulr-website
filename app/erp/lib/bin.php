<?php
/*
 * The Bin: everything deleted in the ERP lands here first, with its files, and can be
 * restored for BIN_DAYS days. After that, or when the bin is emptied, it is gone for good.
 * Each entry keeps the deleted rows as JSON, so restoring puts back exactly what was there.
 */

const BIN_DAYS = 30;
const BIN_KINDS = ['draft' => 'Draft', 'invoice' => 'Invoice', 'bill' => 'Bill', 'client' => 'Client', 'vendor' => 'Vendor', 'payment' => 'Payment', 'expense' => 'Expense', 'user' => 'User', 'note' => 'Note', 'voucher' => 'Voucher', 'event' => 'Event', 'cash' => 'Cash item', 'bank' => 'Bank line', 'deal' => 'Deal', 'quote' => 'Quote', 'contract' => 'Contract', 'block' => 'Blocked date', 'tdscert' => 'TDS certificate', 'or_brand' => 'Outreach brand', 'or_artist' => 'Outreach artist', 'or_contact' => 'Outreach email', 'or_sheet' => 'Quote sheet'];

/** "Invoice CE/…/004", "Client Name", but "Draft #9" rather than "Draft Draft #9". */
function bin_name(array $e): string
{
    $k = BIN_KINDS[$e['kind']] ?? '';
    return stripos($e['label'], $k) === 0 ? $e['label'] : trim($k . ' ' . $e['label']);
}

function bin_dir(): string
{
    $d = CIRCULR_PRIVATE . '/bin';
    if (!is_dir($d)) mkdir($d, 0700, true);
    return $d;
}

/** Puts deleted rows (and files, moved out of the way) in the bin. Call inside the delete's transaction. */
function bin_put(string $kind, string $label, string $detail, array $data, array $files = []): int
{
    q('INSERT INTO erp_bin (kind, label, detail, data, files, deleted_at) VALUES (?, ?, ?, ?, ?, NOW())',
      [$kind, mb_substr($label, 0, 250), mb_substr($detail, 0, 250), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), '[]']);
    $id = (int)db()->lastInsertId();
    $kept = [];
    foreach ($files as $name => $path) {
        if (!is_file($path)) continue;
        $dest = bin_dir() . '/' . $id . '-' . basename($path);
        if (@rename($path, $dest)) $kept[$name] = basename($dest);
    }
    if ($kept) q('UPDATE erp_bin SET files = ? WHERE id = ?', [json_encode($kept), $id]);
    return $id;
}

function bin_entry(int $id): ?array
{
    $r = q('SELECT * FROM erp_bin WHERE id = ?', [$id])->fetch();
    if (!$r) return null;
    $r['data'] = json_decode((string)$r['data'], true) ?: [];
    $r['files'] = json_decode((string)$r['files'], true) ?: [];
    return $r;
}

function bin_list(string $kind = ''): array
{
    return $kind !== ''
        ? q('SELECT id, kind, label, detail, deleted_at FROM erp_bin WHERE kind = ? ORDER BY deleted_at DESC, id DESC', [$kind])->fetchAll()
        : q('SELECT id, kind, label, detail, deleted_at FROM erp_bin ORDER BY deleted_at DESC, id DESC')->fetchAll();
}

/** Deletes bin entries for good: one, all, or (by default) those older than BIN_DAYS. Returns how many. */
function bin_purge(?int $id = null, bool $all = false): int
{
    if ($id !== null) $rows = q('SELECT id, files FROM erp_bin WHERE id = ?', [$id])->fetchAll();
    elseif ($all) $rows = q('SELECT id, files FROM erp_bin')->fetchAll();
    else $rows = q('SELECT id, files FROM erp_bin WHERE deleted_at < NOW() - INTERVAL ' . BIN_DAYS . ' DAY')->fetchAll();
    foreach ($rows as $r) {
        foreach (json_decode((string)$r['files'], true) ?: [] as $f) {
            $f = basename((string)$f);
            if ($f !== '' && is_file(bin_dir() . '/' . $f)) @unlink(bin_dir() . '/' . $f);
        }
        q('DELETE FROM erp_bin WHERE id = ?', [$r['id']]);
    }
    return count($rows);
}

/** Days left before an entry is deleted for good. */
function bin_days_left(string $deletedAt): int
{
    return max(0, BIN_DAYS - (int)floor((time() - strtotime($deletedAt)) / 86400));
}

function table_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) $cache[$table] = array_flip(q('SHOW COLUMNS FROM ' . $table)->fetchAll(PDO::FETCH_COLUMN));
    return $cache[$table];
}

/** Inserts a saved row back, keeping its old id when it is still free. Returns the id it got. */
function bin_insert(string $table, array $row): int
{
    $row = array_intersect_key($row, table_columns($table));
    if (isset($row['id']) && q('SELECT COUNT(*) FROM ' . $table . ' WHERE id = ?', [$row['id']])->fetchColumn()) unset($row['id']);
    $cols = array_keys($row);
    q('INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($row));
    return isset($row['id']) ? (int)$row['id'] : (int)db()->lastInsertId();
}

// ---------- what goes in ----------

/** Moves an invoice or bill, with its lines and payments, to the bin. */
function delete_invoice(int $id): void
{
    $inv = q('SELECT * FROM erp_invoices WHERE id = ?', [$id])->fetch();
    if (!$inv) return;
    $full = invoice($id);
    $kind = $inv['kind'] === 'sale' ? ($inv['status'] === 'draft' ? 'draft' : 'invoice') : 'bill';
    $data = [
        'invoice' => $inv,
        'lines' => q('SELECT * FROM erp_invoice_lines WHERE invoice_id = ?', [$id])->fetchAll(),
        'payments' => q('SELECT * FROM erp_payments WHERE invoice_id = ?', [$id])->fetchAll(),
        'notes' => notes_for($id),
        'linked_from' => q('SELECT id FROM erp_invoices WHERE linked_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN),
        'contracts' => invoice_contracts($id),
    ];
    $files = ($src = invoice_file_path($inv)) !== '' ? ['doc' => $src] : [];
    foreach ($data['notes'] as $n) if (($nf = note_file_path($n)) !== '') $files['note-' . $n['id']] = $nf;
    foreach ($data['contracts'] as $c) if (($cf = contract_file($c)) !== '') $files['contract-' . $c['id']] = $cf;
    $pdo = db();
    $pdo->beginTransaction();
    bin_put($kind, invoice_label($inv), ($full ? $full['party']['name'] . ' · ' : '') . money((float)$inv['total']), $data, $files);
    q('DELETE FROM erp_payments WHERE invoice_id = ?', [$id]);
    q('DELETE FROM erp_notes WHERE invoice_id = ?', [$id]);
    q('DELETE FROM erp_invoice_lines WHERE invoice_id = ?', [$id]);
    q('DELETE FROM erp_contracts WHERE invoice_id = ?', [$id]);
    q('UPDATE erp_invoices SET linked_id = NULL WHERE linked_id = ?', [$id]);
    q('DELETE FROM erp_invoices WHERE id = ?', [$id]);
    $pdo->commit();
}

/**
 * Moves a client or vendor, and their GST certificate, to the bin. Their invoices and bills
 * stay, each keeping the name, address, GSTIN and PAN it was made with.
 */
function delete_party(int $id): void
{
    $p = q('SELECT * FROM erp_parties WHERE id = ?', [$id])->fetch();
    if (!$p) return;
    $filled = q("SELECT id FROM erp_invoices WHERE party_id = ? AND bill_name = ''", [$id])->fetchAll(PDO::FETCH_COLUMN);
    $files = [];
    $f = (string)($p['cert_file'] ?? '');
    if ($f !== '' && preg_match('/^party-\d+\.(pdf|jpg|png)$/', $f)) $files['cert'] = CIRCULR_PRIVATE . '/gst-certs/' . $f;
    $pdo = db();
    $pdo->beginTransaction();
    q("UPDATE erp_invoices SET bill_name = ?, bill_address = ?, bill_gstin = ?, bill_pan = ? WHERE party_id = ? AND bill_name = ''",
      [$p['name'], (string)$p['address'], (string)$p['gstin'], (string)$p['pan'], $id]);
    q('DELETE FROM erp_parties WHERE id = ?', [$id]);
    bin_put($p['kind'] === 'vendor' ? 'vendor' : 'client', $p['name'], trim(($p['gstin'] ?: 'No GSTIN') . ($files ? ' · with GST certificate' : '')),
            ['party' => $p, 'filled' => $filled], $files);
    $pdo->commit();
}

/** Moves one payment to the bin and updates the invoice's paid status. */
function delete_payment(int $invoiceId, int $paymentId): void
{
    $pay = q('SELECT * FROM erp_payments WHERE id = ? AND invoice_id = ?', [$paymentId, $invoiceId])->fetch();
    $inv = q('SELECT * FROM erp_invoices WHERE id = ?', [$invoiceId])->fetch();
    if (!$pay || !$inv) return;
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('payment', money((float)$pay['amount']) . ' on ' . invoice_label($inv), nice_date($pay['paid_on']) . ($pay['mode'] ? ' · ' . $pay['mode'] : ''), ['payment' => $pay]);
    q('DELETE FROM erp_payments WHERE id = ?', [$paymentId]);
    $pdo->commit();
    payment_status_refresh($invoiceId);
}

function payment_status_refresh(int $invoiceId): void
{
    $fresh = invoice($invoiceId);
    if ($fresh && !in_array($fresh['status'], ['cancelled', 'draft'], true)) {
        q('UPDATE erp_invoices SET status = ? WHERE id = ?', [$fresh['balance'] <= 0.005 ? 'paid' : 'issued', $invoiceId]);
    }
}

// ---------- what comes back ----------

/** Restores a bin entry. Returns '' when done, or why it can't be restored yet. */
function bin_restore(int $binId): string
{
    $e = bin_entry($binId);
    if (!$e) return 'That item is no longer in the bin.';
    $d = $e['data'];
    $pdo = db();
    if (in_array($e['kind'], ['draft', 'invoice', 'bill'], true)) {
        $inv = $d['invoice'];
        if ($inv['kind'] === 'sale' && $inv['number'] !== '' && number_error($inv['number'], 0) !== '') {
            return 'Its number ' . $inv['number'] . ' is now used by another invoice. Change that invoice’s number first, then restore this one.';
        }
        if (($inv['want_number'] ?? '') !== '' && number_error($inv['want_number'], 0) !== '') $inv['want_number'] = '';
        if (!empty($inv['linked_id']) && !q('SELECT COUNT(*) FROM erp_invoices WHERE id = ?', [$inv['linked_id']])->fetchColumn()) $inv['linked_id'] = null;
        $pdo->beginTransaction();
        $newId = bin_insert('erp_invoices', $inv);
        foreach ($d['lines'] ?? [] as $l) { $l['invoice_id'] = $newId; bin_insert('erp_invoice_lines', $l); }
        foreach ($d['payments'] ?? [] as $pm) { $pm['invoice_id'] = $newId; bin_insert('erp_payments', $pm); }
        $noteFiles = [];
        foreach ($d['notes'] ?? [] as $nt) {
            $old = (int)$nt['id'];
            $nt['invoice_id'] = $newId;
            $nt['source_file'] = '';
            $noteFiles[bin_insert('erp_notes', $nt)] = $e['files']['note-' . $old] ?? '';
        }
        foreach ($d['contracts'] ?? [] as $c) { $c['invoice_id'] = $newId; contract_unbin($c, $e['files']['contract-' . $c['id']] ?? ''); }
        foreach ($d['linked_from'] ?? [] as $lid) q('UPDATE erp_invoices SET linked_id = ? WHERE id = ? AND linked_id IS NULL', [$newId, $lid]);
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        foreach ($noteFiles as $nid => $nf) note_file_restore($nf, $nid);
        // The uploaded file it was read from comes back too.
        if (!empty($e['files']['doc']) && is_file(bin_dir() . '/' . $e['files']['doc'])) {
            $name = 'inv-' . $newId . '.' . pathinfo($e['files']['doc'], PATHINFO_EXTENSION);
            if (@rename(bin_dir() . '/' . $e['files']['doc'], invoice_file_dir() . '/' . $name)) q('UPDATE erp_invoices SET source_file = ? WHERE id = ?', [$name, $newId]);
        }
        return '';
    }
    if ($e['kind'] === 'client' || $e['kind'] === 'vendor') {
        $p = $d['party'];
        if ($p['gstin'] !== '' && ($other = q('SELECT name FROM erp_parties WHERE gstin = ?', [$p['gstin']])->fetchColumn())) {
            return 'GSTIN ' . $p['gstin'] . ' is now saved as ' . $other . '. Delete or change that one first.';
        }
        $oldId = (int)$p['id'];
        $p['cert_file'] = '';
        $pdo->beginTransaction();
        $newId = bin_insert('erp_parties', $p);
        if ($newId !== $oldId) q('UPDATE erp_invoices SET party_id = ? WHERE party_id = ?', [$newId, $oldId]);
        // Invoices that only got a copy of the details because of the delete follow the client again.
        foreach ($d['filled'] ?? [] as $iid) {
            q("UPDATE erp_invoices SET bill_name = '', bill_address = NULL, bill_gstin = '', bill_pan = '' WHERE id = ? AND bill_name = ? AND bill_gstin = ?",
              [$iid, $p['name'], (string)$p['gstin']]);
        }
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        if (!empty($e['files']['cert']) && is_file(bin_dir() . '/' . $e['files']['cert'])) {
            $ext = pathinfo($e['files']['cert'], PATHINFO_EXTENSION);
            $dir = CIRCULR_PRIVATE . '/gst-certs';
            if (!is_dir($dir)) mkdir($dir, 0700, true);
            if (@rename(bin_dir() . '/' . $e['files']['cert'], $dir . '/party-' . $newId . '.' . $ext)) {
                q('UPDATE erp_parties SET cert_file = ? WHERE id = ?', ['party-' . $newId . '.' . $ext, $newId]);
            }
        }
        return '';
    }
    if ($e['kind'] === 'payment') {
        $pm = $d['payment'];
        if (!q('SELECT COUNT(*) FROM erp_invoices WHERE id = ?', [$pm['invoice_id']])->fetchColumn()) {
            return 'The invoice this payment was for is not in the ERP. Restore the invoice first.';
        }
        $pdo->beginTransaction();
        bin_insert('erp_payments', $pm);
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        payment_status_refresh((int)$pm['invoice_id']);
        return '';
    }
    if ($e['kind'] === 'expense') {
        $x = $d['expense'];
        $x['source_file'] = '';
        $pdo->beginTransaction();
        $newId = bin_insert('erp_expenses', $x);
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        if (!empty($e['files']['doc']) && is_file(bin_dir() . '/' . $e['files']['doc'])) {
            $name = 'exp-' . $newId . '.' . pathinfo($e['files']['doc'], PATHINFO_EXTENSION);
            if (@rename(bin_dir() . '/' . $e['files']['doc'], invoice_file_dir() . '/' . $name)) q('UPDATE erp_expenses SET source_file = ? WHERE id = ?', [$name, $newId]);
        }
        return '';
    }
    if ($e['kind'] === 'note') {
        $n = $d['note'];
        $inv = invoice((int)$n['invoice_id']);
        if (!$inv) return 'The invoice or bill this note was against is not in the ERP. Restore that first.';
        if ($why = note_error($n, $inv)) return $why;
        $n['source_file'] = '';
        $pdo->beginTransaction();
        $newId = bin_insert('erp_notes', $n);
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        note_file_restore($e['files']['doc'] ?? '', $newId);
        payment_status_refresh((int)$n['invoice_id']);
        return '';
    }
    if (in_array($e['kind'], ['voucher', 'event', 'cash', 'bank', 'or_brand', 'or_artist', 'or_contact', 'or_sheet'], true)) {
        $pdo->beginTransaction();
        $why = '';
        if ($e['kind'] === 'voucher') $why = voucher_restore($d);
        elseif ($e['kind'] === 'or_sheet') bin_insert('outreach_sheets', $d['sheet']);
        elseif (strpos($e['kind'], 'or_') === 0) $why = or_unbin($e['kind'], $d);
        elseif ($e['kind'] === 'event') bin_insert('erp_events', $d['event']);
        elseif ($e['kind'] === 'cash') bin_insert('erp_cash', $d['cash']);
        else foreach ($d['bank'] as $r) {
            if (q('SELECT COUNT(*) FROM erp_bank WHERE hash = ?', [$r['hash']])->fetchColumn()) $why = 'These lines were uploaded again since.';
            else bin_insert('erp_bank', $r);
        }
        if ($why) { $pdo->rollBack(); return $why; }
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        return '';
    }
    if (in_array($e['kind'], ['deal', 'quote', 'contract', 'block', 'tdscert'], true)) {
        $pdo->beginTransaction();
        if ($why = deal_unbin($e['kind'], $d, $e['files'])) { $pdo->rollBack(); return $why; }
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        return '';
    }
    if ($e['kind'] === 'user') {
        if (q('SELECT COUNT(*) FROM erp_users WHERE username = ?', [$d['user']['username']])->fetchColumn()) return 'That username is in use again. Change that user’s username first.';
        $pdo->beginTransaction();
        bin_insert('erp_users', $d['user']);
        q('DELETE FROM erp_bin WHERE id = ?', [$binId]);
        $pdo->commit();
        return '';
    }
    return 'This item can’t be restored.';
}
