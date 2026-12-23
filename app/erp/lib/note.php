<?php
/*
 * Credit and debit notes against a sales invoice or a purchase bill. Each one lowers or raises what
 * is owed on it: 'adj' is the note's total with its sign, so balance = total - TDS + adj - paid.
 */

// key => [credit or debit, who issued it, sign, label, what it does]
const NOTE_KINDS = [
    'sale' => [
        'credit_us' => ['credit', 'us', -1, 'Credit note you gave the client', 'the client owes less'],
        'debit_us' => ['debit', 'us', 1, 'Debit note you gave the client', 'the client owes more'],
        'debit_them' => ['debit', 'them', -1, 'Debit note from the client', 'the client owes less'],
    ],
    'purchase' => [
        'credit_them' => ['credit', 'them', -1, 'Credit note from the vendor', 'you owe less'],
        'debit_us' => ['debit', 'us', -1, 'Debit note you gave the vendor', 'you owe less'],
        'debit_them' => ['debit', 'them', 1, 'Debit note from the vendor', 'you owe more'],
    ],
];

function note_kind(string $invKind, array $n): array
{
    return NOTE_KINDS[$invKind][$n['type'] . '_' . $n['issued_by']] ?? ['credit', 'us', -1, 'Note', ''];
}

function note(int $id): ?array
{
    return q('SELECT * FROM erp_notes WHERE id = ?', [$id])->fetch() ?: null;
}

function notes_for(int $invoiceId): array
{
    return q('SELECT * FROM erp_notes WHERE invoice_id = ? ORDER BY note_date, id', [$invoiceId])->fetchAll();
}

function note_label(array $n): string
{
    return $n['number'] !== '' ? $n['number'] : ucfirst($n['type']) . ' note #' . $n['id'];
}

/** Notes dated in a period, against live invoices or bills. Amounts keep their sign: a credit note is negative. */
function notes_between(string $kind, string $a, string $b): array
{
    $rows = q("SELECT n.*, i.kind inv_kind, i.number inv_number, i.id inv_id, i.pos, i.status inv_status, COALESCE(NULLIF(i.bill_name, ''), p.name) party_name,
                 IF(i.bill_name <> '', i.bill_gstin, p.gstin) party_gstin
               FROM erp_notes n JOIN erp_invoices i ON i.id = n.invoice_id LEFT JOIN erp_parties p ON p.id = i.party_id
               WHERE i.kind = ? AND i.status IN ('issued','paid') AND n.note_date BETWEEN ? AND ? ORDER BY n.note_date DESC, n.id DESC", [$kind, $a, $b])->fetchAll();
    foreach ($rows as &$r) {
        $s = (float)$r['adj'] < 0 ? -1 : 1;
        foreach (['amount', 'cgst', 'sgst', 'igst'] as $k) $r['s_' . $k] = $s * (float)$r[$k];
        $r['inv_label'] = invoice_label(['kind' => $r['inv_kind'], 'number' => $r['inv_number'], 'id' => $r['inv_id']]);
    }
    return $rows;
}

/** Signed sums of a period's notes: amount (before GST), cgst, sgst, igst, tax and total. */
function notes_sum(array $rows): array
{
    $t = ['amount' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'total' => 0.0];
    foreach ($rows as $r) {
        foreach (['amount', 'cgst', 'sgst', 'igst'] as $k) $t[$k] += $r['s_' . $k];
        $t['total'] += (float)$r['adj'];
    }
    $t['tax'] = $t['cgst'] + $t['sgst'] + $t['igst'];
    return $t;
}

function note_file_path(array $n): string
{
    $f = (string)($n['source_file'] ?? '');
    return preg_match('/^note-\d+\.(pdf|jpg|png)$/', $f) && is_file(invoice_file_dir() . '/' . $f) ? invoice_file_dir() . '/' . $f : '';
}

/** The next number for a note you issue, e.g. CN/202627/001 or DN/202627/001. */
function note_next_number(string $type, string $date): string
{
    $fy = fy_of($date);
    $pre = ($type === 'credit' ? 'CN' : 'DN') . '/20' . substr($fy, 0, 2) . substr($fy, 3, 2) . '/';
    $max = 0;
    foreach (q("SELECT number FROM erp_notes WHERE issued_by = 'us' AND type = ? AND number LIKE ?", [$type, $pre . '%'])->fetchAll(PDO::FETCH_COLUMN) as $n) {
        if (preg_match('~/(\d+)$~', $n, $m)) $max = max($max, (int)$m[1]);
    }
    return $pre . sprintf('%03d', $max + 1);
}

/** Another note you issued with the same number, or ''. */
function note_number_error(array $v, int $id = 0): string
{
    if ($v['number'] === '') return $v['issued_by'] === 'us' ? 'Type the note’s number.' : '';
    if ($v['issued_by'] === 'us') {
        $n = q("SELECT COUNT(*) FROM erp_notes WHERE issued_by = 'us' AND type = ? AND number = ? AND id <> ?", [$v['type'], $v['number'], $id])->fetchColumn();
        return $n ? $v['number'] . ' is already used by another ' . $v['type'] . ' note.' : '';
    }
    $n = q("SELECT COUNT(*) FROM erp_notes WHERE issued_by = 'them' AND invoice_id = ? AND type = ? AND number = ? AND id <> ?", [$v['invoice_id'], $v['type'], $v['number'], $id])->fetchColumn();
    return $n ? $v['number'] . ' is already saved against this one.' : '';
}

function note_from_post(array $inv): array
{
    $key = (string)(is_scalar($_POST['nkind'] ?? '') ? $_POST['nkind'] ?? '' : '');
    $k = NOTE_KINDS[$inv['kind']][$key] ?? null;
    $rate = in_array((string)($_POST['gst_rate'] ?? '0'), IMPORT_GST_RATES, true) ? (float)$_POST['gst_rate'] : 0.0;
    $t = gst_totals([['qty' => 1, 'rate' => round(to_num($_POST['amount'] ?? 0), 2), 'gst_rate' => $rate]], (bool)$inv['intra']);
    return ['invoice_id' => (int)$inv['id'], 'type' => $k[0] ?? '', 'issued_by' => $k[1] ?? '', 'number' => preg_replace('/\s+/', ' ', post('number', 40)),
        'note_date' => post('note_date', 10), 'reason' => post('reason', 255), 'amount' => $t['taxable'], 'gst_rate' => $rate,
        'cgst' => $t['cgst'], 'sgst' => $t['sgst'], 'igst' => $t['igst'], 'total' => $t['total'], 'adj' => ($k[2] ?? 1) * $t['total']];
}

function note_error(array $v, array $inv, int $id = 0): string
{
    if ($v['type'] === '') return 'Choose what kind of note this is.';
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v['note_date'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return 'Add the note’s date.';
    if ($v['amount'] <= 0) return 'Type the amount before GST.';
    if ($v['reason'] === '') return 'Say what the note is for.';
    if ($e = note_number_error($v, $id)) return $e;
    // Notes can bring what is owed down to nothing, but not below.
    $value = (float)$inv['total'];
    foreach ($inv['notes'] as $n) if ((int)$n['id'] !== $id) $value += (float)$n['adj'];
    if ($v['adj'] < 0 && -$v['adj'] > $value + 0.005) return money($v['total']) . ' is more than the ' . money(max(0, $value)) . ' left on ' . invoice_label($inv) . ' after its other notes.';
    return '';
}

function note_save(array $v, int $id): int
{
    if ($id) {
        q('UPDATE erp_notes SET ' . implode(' = ?, ', array_keys($v)) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($v), [$id]));
    } else {
        q('INSERT INTO erp_notes (' . implode(', ', array_keys($v)) . ', created_at, updated_at) VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ', NOW(), NOW())', array_values($v));
        $id = (int)db()->lastInsertId();
    }
    $tmp = $_FILES['doc']['tmp_name'] ?? '';
    if ($tmp !== '' && is_uploaded_file($tmp) && ($ext = cert_type($tmp)) !== '') {
        $old = note_file_path((array)note($id));
        $name = 'note-' . $id . '.' . $ext;
        if (!move_uploaded_file($tmp, invoice_file_dir() . '/' . $name)) throw new RuntimeException('could not store the note');
        @chmod(invoice_file_dir() . '/' . $name, 0600);
        q('UPDATE erp_notes SET source_file = ? WHERE id = ?', [$name, $id]);
        if ($old !== '' && basename($old) !== $name) @unlink($old);
    }
    payment_status_refresh((int)$v['invoice_id']);
    return $id;
}

/** Moves a note, and its file, to the Bin. */
function delete_note(int $id): void
{
    $n = note($id);
    if (!$n) return;
    $inv = invoice((int)$n['invoice_id']);
    $src = note_file_path($n);
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('note', note_label($n), ($inv ? 'Against ' . invoice_label($inv) . ' · ' : '') . money((float)$n['total']), ['note' => $n], $src !== '' ? ['doc' => $src] : []);
    q('DELETE FROM erp_notes WHERE id = ?', [$id]);
    $pdo->commit();
    payment_status_refresh((int)$n['invoice_id']);
}

/** Puts a note's file back from the Bin under its (possibly new) number. */
function note_file_restore(string $binFile, int $noteId): void
{
    $binFile = basename($binFile);
    if ($binFile === '' || !is_file(bin_dir() . '/' . $binFile)) return;
    $name = 'note-' . $noteId . '.' . pathinfo($binFile, PATHINFO_EXTENSION);
    if (@rename(bin_dir() . '/' . $binFile, invoice_file_dir() . '/' . $name)) q('UPDATE erp_notes SET source_file = ? WHERE id = ?', [$name, $noteId]);
}

/** A note you issued, laid out like your invoices. */
function note_doc(array $n, array $inv): string
{
    $d = $inv;
    $d['status'] = 'issued';
    $d['doc_title'] = strtoupper($n['type']) . ' NOTE';
    $d['against'] = 'Against ' . ($inv['kind'] === 'sale' ? 'invoice ' : 'your bill ') . invoice_label($inv) . ' dated ' . long_date($inv['inv_date']);
    $d['show_bank'] = (float)$n['adj'] > 0;
    $d['number'] = note_label($n);
    $d['inv_date'] = $n['note_date'];
    $d['round_off'] = 0;
    $d['total'] = $n['total'];
    $d['lines'] = [['description' => $n['reason'], 'sac' => $inv['lines'][0]['sac'] ?? '', 'qty' => 1, 'rate' => $n['amount'], 'amount' => $n['amount'],
        'gst_rate' => $n['gst_rate'], 'tax' => (float)$n['cgst'] + (float)$n['sgst'] + (float)$n['igst']]];
    return invoice_doc($d);
}
