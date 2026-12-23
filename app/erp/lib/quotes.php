<?php
// Quotes: a branded price offer, printed like your invoices, that becomes a draft invoice in one click.

const QUOTE_BLANK = ['id' => 0, 'number' => '', 'deal_id' => null, 'party_id' => null, 'bill_name' => '', 'bill_address' => '', 'bill_gstin' => '', 'bill_pan' => '', 'email' => '', 'phone' => '', 'pos' => '',
    'quote_date' => '', 'valid_until' => null, 'event_ref' => '', 'terms' => '', 'status' => 'draft'];
const QUOTE_TERMS = "This is a quotation, not a tax invoice. The artist’s date is held only after written confirmation.\n100% advance payment to be made before the show.\nTravel, stay, food, sound and lights are extra unless listed above.";

function quote(int $id): ?array
{
    $r = q('SELECT q.* FROM erp_quotes q LEFT JOIN erp_deals d ON d.id = q.deal_id WHERE q.id = ?' . (erp_user() ? ' AND COALESCE(d.owner_only, 0) = 0' : ''), [$id])->fetch();
    if (!$r) return null;
    $r['lines'] = json_decode((string)$r['lines_json'], true) ?: [];
    $r['shown'] = quote_status($r);
    return $r;
}

function quote_rows(string $where = '1 = 1', array $args = []): array
{
    $rows = q('SELECT q.* FROM erp_quotes q LEFT JOIN erp_deals d ON d.id = q.deal_id WHERE ' . $where . (erp_user() ? ' AND COALESCE(d.owner_only, 0) = 0' : '') . ' ORDER BY q.quote_date DESC, q.id DESC LIMIT 2000', $args)->fetchAll();
    foreach ($rows as &$r) $r['shown'] = quote_status($r);
    return $rows;
}

function quote_status(array $r): string
{
    return in_array($r['status'], ['draft', 'sent'], true) && $r['valid_until'] && $r['valid_until'] < date('Y-m-d') ? 'expired' : $r['status'];
}

const QUOTE_STATUSES = ['draft' => 'Not sent', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired'];

function quote_chip(string $s): string
{
    return '<span class="chip s-' . (['draft' => 'draft', 'sent' => 'issued', 'accepted' => 'paid', 'declined' => 'cancelled', 'expired' => 'overdue'][$s] ?? 'draft') . '">' . h(QUOTE_STATUSES[$s] ?? $s) . '</span>';
}

/** The next quote number of a financial year: QT/202627/001. Returns [number, seq]. */
function quote_next(string $fy): array
{
    $seq = (int)q('SELECT COALESCE(MAX(seq), 0) FROM erp_quotes WHERE fy = ?', [$fy])->fetchColumn();
    do {
        $seq++;
        $n = 'QT/20' . substr($fy, 0, 2) . substr($fy, 3, 2) . '/' . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
    } while (q('SELECT COUNT(*) FROM erp_quotes WHERE number = ?', [$n])->fetchColumn());
    return [$n, $seq];
}

function quote_error(array $v, array $lines): string
{
    if ($v['bill_name'] === '') return 'Add who the quote is for.';
    if ($v['bill_gstin'] !== '' && !gstin_valid($v['bill_gstin'])) return 'The GSTIN doesn’t look right: it should be 15 characters, like 27AAAAA0000A1Z5.';
    if ($v['bill_pan'] !== '' && !pan_valid($v['bill_pan'])) return 'The PAN doesn’t look right: it should be like AAAAA0000A.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return 'That email doesn’t look right.';
    if (!real_date($v['quote_date'])) return 'Add the date.';
    if ($v['valid_until'] && $v['valid_until'] < $v['quote_date']) return 'The quote ends before its own date.';
    if (!$lines) return 'Add at least one line.';
    foreach ($lines as $l) {
        if ($l['new_artist'] === '') return 'Type the name of the new artist or service, or pick one from the list.';
        if ($l['description'] === '') return 'Every line needs an artist or a description.';
    }
    if (array_sum(array_map(function ($l) { return $l['qty'] * $l['rate']; }, $lines)) <= 0) return 'Type the rate for at least one line.';
    return '';
}

/** Saves a quote and works out its totals. A new one gets its number here. */
function quote_save(array $v, array $lines, int $id): int
{
    $intra = $v['pos'] === setting('biz_state', '18');
    $t = gst_totals($lines, $intra);
    foreach ($t['lines'] as &$l) unset($l['new_artist']);
    unset($l);
    $cols = array_intersect_key($v, array_flip(['deal_id', 'party_id', 'bill_name', 'bill_address', 'bill_gstin', 'bill_pan', 'email', 'phone', 'pos', 'quote_date', 'valid_until', 'event_ref', 'terms']))
        + ['intra' => $intra ? 1 : 0, 'lines_json' => json_encode($t['lines'], JSON_UNESCAPED_UNICODE), 'taxable' => $t['taxable'], 'cgst' => $t['cgst'], 'sgst' => $t['sgst'], 'igst' => $t['igst'], 'total' => $t['total']];
    if ($id) {
        q('UPDATE erp_quotes SET ' . implode(' = ?, ', array_keys($cols)) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($cols), [$id]));
        return $id;
    }
    $fy = fy_of($v['quote_date']);
    [$cols['number'], $cols['seq']] = quote_next($fy);
    $cols['fy'] = $fy;
    q('INSERT INTO erp_quotes (' . implode(', ', array_keys($cols)) . ', created_at, updated_at) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', NOW(), NOW())', array_values($cols));
    return (int)db()->lastInsertId();
}

/** Makes a draft sales invoice from a quote. A client who isn't saved yet is added first. Returns [invoice id, why not]. */
function quote_to_invoice(array $r): array
{
    if ($r['invoice_id'] && q('SELECT COUNT(*) FROM erp_invoices WHERE id = ?', [$r['invoice_id']])->fetchColumn()) return [(int)$r['invoice_id'], ''];
    $party = $r['party_id'] ? party((int)$r['party_id']) : null;
    if (!$party && $r['bill_gstin'] !== '') $party = q('SELECT * FROM erp_parties WHERE gstin = ? LIMIT 1', [$r['bill_gstin']])->fetch() ?: null;
    if (!$party) foreach (parties('client') as $p) if (name_key($p['name']) === name_key($r['bill_name']) && ($r['bill_gstin'] === '' || $p['gstin'] === '')) { $party = $p; break; }
    $pdo = db();
    if (!$party) {
        if (!can('parties', 'add')) return [0, 'This client isn’t saved yet, and you don’t have access to add one. Ask the owner.'];
        $np = ['name' => $r['bill_name'], 'gstin' => $r['bill_gstin'], 'pan' => $r['bill_pan'], 'address' => $r['bill_address'], 'email' => $r['email'], 'phone' => $r['phone'],
            'state_code' => $r['bill_gstin'] !== '' ? substr($r['bill_gstin'], 0, 2) : $r['pos']] + PARTY_BLANK;
        if ($why = party_error($np)) return [0, 'The client couldn’t be added: ' . $why . ' Correct it in the quote first.'];
    }
    $pdo->beginTransaction();
    if (!q('UPDATE erp_quotes SET status = ? WHERE id = ? AND (invoice_id IS NULL OR invoice_id = ?)', ['accepted', $r['id'], (int)$r['invoice_id']])->rowCount() && $r['status'] !== 'accepted') { $pdo->rollBack(); return [0, 'This quote was already turned into an invoice.']; }
    $pid = $party ? (int)$party['id'] : party_save($np);
    if ($party && $party['kind'] === 'vendor') q("UPDATE erp_parties SET kind = 'both' WHERE id = ?", [$pid]);
    $today = date('Y-m-d');
    q("INSERT INTO erp_invoices (kind, number, party_id, inv_date, pos, intra, status, event_ref, notes, booking_id, deal_id, taxable, cgst, sgst, igst, total, bill_name, bill_address, bill_gstin, bill_pan, created_at, updated_at, fy)
       VALUES ('sale', '', ?, ?, ?, ?, 'draft', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), ?)",
      [$pid, $today, $r['pos'], (int)$r['intra'], $r['event_ref'], 'From quote ' . $r['number'], $r['deal_id'] ? (q('SELECT booking_id FROM erp_deals WHERE id = ?', [$r['deal_id']])->fetchColumn() ?: null) : null, $r['deal_id'],
       $r['taxable'], $r['cgst'], $r['sgst'], $r['igst'], $r['total'], $r['bill_name'], $r['bill_address'], $r['bill_gstin'], $r['bill_pan'], fy_of($today)]);
    $iid = (int)$pdo->lastInsertId();
    foreach ($r['lines'] as $n => $l) {
        q('INSERT INTO erp_invoice_lines (invoice_id, pos_no, product_id, description, work, city, sac, qty, rate, gst_rate, amount, tax) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [$iid, $n + 1, $l['product_id'], $l['description'], $l['work'], $l['city'], $l['sac'], $l['qty'], $l['rate'], $l['gst_rate'], $l['amount'], $l['tax']]);
    }
    q('UPDATE erp_quotes SET invoice_id = ?, party_id = ?, updated_at = NOW() WHERE id = ?', [$iid, $pid, $r['id']]);
    if ($r['deal_id']) {
        q('UPDATE erp_deals SET party_id = COALESCE(party_id, ?) WHERE id = ?', [$pid, $r['deal_id']]);
        deal_stage((int)$r['deal_id'], 'Confirmed', true);
    }
    $pdo->commit();
    return [$iid, ''];
}

/** The quote as printed: the invoice's own layout, with a quote's words. */
function quote_doc(array $r): string
{
    return invoice_doc(['id' => 0, 'status' => 'issued', 'inv_date' => $r['quote_date'], 'number' => $r['number'], 'doc_title' => 'QUOTATION', 'quote' => true, 'valid_until' => $r['valid_until'], 'terms' => $r['terms'], 'about' => $r['event_ref'],
        'party' => null, 'bill_name' => $r['bill_name'], 'bill_address' => $r['bill_address'], 'bill_gstin' => $r['bill_gstin'], 'bill_pan' => $r['bill_pan'], 'pos' => $r['pos'], 'intra' => (int)$r['intra'],
        'lines' => $r['lines'], 'total' => $r['total'], 'round_off' => 0, 'show_bank' => false]);
}

function quote_message(array $r): array
{
    $what = implode(', ', array_unique(array_filter(array_column($r['lines'], 'description'), 'strlen')));
    $text = 'Hi ' . $r['bill_name'] . ",\n\nThank you for your enquiry. Here is our quote " . $r['number'] . ($what !== '' ? ' for ' . $what : '') . ".\n\nTotal: " . money((float)$r['total']) . ((float)$r['total'] > (float)$r['taxable'] ? ' including GST' : '')
        . ($r['valid_until'] ? "\nValid until: " . nice_date($r['valid_until']) : '') . "\n\nTell us if you would like to go ahead, or change anything.\n\nRegards,\n" . setting('biz_name', 'Circulr Entertainment');
    return ['Quote ' . $r['number'] . ' from ' . setting('biz_name', 'Circulr Entertainment'), $text];
}

function quote_bin(array $r): void
{
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('quote', $r['number'], $r['bill_name'] . ' · ' . money((float)$r['total']), ['quote' => q('SELECT * FROM erp_quotes WHERE id = ?', [$r['id']])->fetch()]);
    q('DELETE FROM erp_quotes WHERE id = ?', [$r['id']]);
    $pdo->commit();
}
