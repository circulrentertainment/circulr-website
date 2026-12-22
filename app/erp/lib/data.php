<?php
declare(strict_types=1);

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function party(int $id): ?array
{
    $r = q('SELECT * FROM erp_parties WHERE id = ?', [$id])->fetch();
    return $r ?: null;
}

function parties(string $kind = ''): array
{
    if ($kind === 'client') return q("SELECT * FROM erp_parties WHERE kind IN ('client','both') ORDER BY name")->fetchAll();
    if ($kind === 'vendor') return q("SELECT * FROM erp_parties WHERE kind IN ('vendor','both') ORDER BY name")->fetchAll();
    return q('SELECT * FROM erp_parties ORDER BY name')->fetchAll();
}

function products(bool $activeOnly = true): array
{
    return q('SELECT * FROM erp_products' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name')->fetchAll();
}

function invoice(int $id): ?array
{
    $inv = q('SELECT * FROM erp_invoices WHERE id = ?', [$id])->fetch();
    if (!$inv) return null;
    $inv['lines'] = q('SELECT * FROM erp_invoice_lines WHERE invoice_id = ? ORDER BY pos_no', [$id])->fetchAll();
    $inv['payments'] = q('SELECT * FROM erp_payments WHERE invoice_id = ? ORDER BY paid_on, id', [$id])->fetchAll();
    $inv['paid'] = array_sum(array_map(function ($p) { return (float)$p['amount']; }, $inv['payments']));
    // A deleted client or vendor: use the details kept on the invoice.
    $inv['party'] = party((int)$inv['party_id']) ?: ['name' => ($inv['bill_name'] ?? '') !== '' ? $inv['bill_name'] : '(deleted)', 'gstin' => $inv['bill_gstin'] ?? '',
        'address' => (string)($inv['bill_address'] ?? ''), 'city' => '', 'email' => '', 'phone' => '', 'pan' => $inv['bill_pan'] ?? '', 'cert_file' => '',
        'state_code' => ($inv['bill_gstin'] ?? '') !== '' ? substr($inv['bill_gstin'], 0, 2) : (string)$inv['pos']];
    $inv['payable'] = (float)$inv['total'] - (float)$inv['tds'];
    $inv['balance'] = round($inv['payable'] - $inv['paid'], 2);
    $inv['shown_status'] = shown_status($inv);
    return $inv;
}

/** Status as people think of it: draft, unpaid, part paid, paid, overdue, cancelled. */
function shown_status(array $inv): string
{
    if (in_array($inv['status'], ['draft', 'cancelled'], true)) return $inv['status'];
    $paid = $inv['paid'] ?? 0;
    $payable = (float)$inv['total'] - (float)$inv['tds'];
    if ($paid >= $payable - 0.005) return 'paid';
    if (!empty($inv['due_date']) && $inv['due_date'] < date('Y-m-d')) return 'overdue';
    return $paid > 0 ? 'part' : 'issued';
}

/** Invoice list rows with amount paid. */
function invoice_rows(string $kind, string $where = '', array $args = [], int $limit = 500): array
{
    $sql = 'SELECT i.*, COALESCE(NULLIF(i.bill_name, \'\'), p.name) AS party_name, COALESCE((SELECT SUM(amount) FROM erp_payments WHERE invoice_id = i.id), 0) AS paid
            FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE i.kind = ?' . ($where !== '' ? ' AND ' . $where : '')
         . ' ORDER BY i.inv_date DESC, i.id DESC LIMIT ' . (int)$limit;
    $rows = q($sql, array_merge([$kind], $args))->fetchAll();
    foreach ($rows as &$r) {
        $r['paid'] = (float)$r['paid'];
        $r['shown_status'] = shown_status($r);
        $r['balance'] = round((float)$r['total'] - (float)$r['tds'] - $r['paid'], 2);
    }
    return $rows;
}

function invoice_label(array $inv): string
{
    if ($inv['kind'] === 'sale') return $inv['number'] !== '' ? $inv['number'] : 'Draft #' . $inv['id'];
    return $inv['number'] !== '' ? $inv['number'] : 'Bill #' . $inv['id'];
}

/** Gives a draft sales invoice its number: the one you chose for it, or the next in its financial year. */
function assign_number(int $id): string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $inv = q('SELECT * FROM erp_invoices WHERE id = ? FOR UPDATE', [$id])->fetch();
        if (!$inv || $inv['kind'] !== 'sale' || $inv['status'] !== 'draft') { $pdo->rollBack(); return ''; }
        $fy = fy_of($inv['inv_date']);
        $want = trim((string)($inv['want_number'] ?? ''));
        if ($want !== '' && number_error($want, $id) === '') {
            $number = $want;
            $seq = free_seq(seq_from_number($want, $fy), $fy, $id);
        } else {
            $seq = next_free_seq($fy, true);
            $number = format_invoice_number($fy, $seq);
        }
        q("UPDATE erp_invoices SET fy = ?, seq = ?, number = ?, want_number = '', status = 'issued', issued_at = NOW(), updated_at = NOW() WHERE id = ?", [$fy, $seq, $number, $id]);
        $pdo->commit();
        return $number;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** '' if this sales invoice number can be used, otherwise why not. */
function number_error(string $n, int $exceptId = 0): string
{
    if ($n === '') return 'Type the invoice number.';
    if (mb_strlen($n) > 40 || !preg_match('~^[A-Za-z0-9][A-Za-z0-9/_. -]*$~', $n)) return 'Invoice numbers can use letters, numbers, / - _ and dots, up to 40 characters.';
    $dupe = q("SELECT id FROM erp_invoices WHERE kind = 'sale' AND id <> ? AND (number = ? OR (status = 'draft' AND want_number = ?)) LIMIT 1", [$exceptId, $n, $n])->fetchColumn();
    return $dupe ? $n . ' is already used by another invoice.' : '';
}

/** CE/202627/TI/007 → 7, when the number follows your format. Keeps automatic numbering after it. */
function seq_from_number(string $n, string $fy): ?int
{
    $pattern = setting('number_format', 'CE/{FY}/TI/{N}');
    if (strpos($pattern, '{N}') === false) $pattern .= '/{N}';
    $fyLong = '20' . substr($fy, 0, 2) . substr($fy, 3, 2);
    $re = '~^' . str_replace(['\\{FY\\}', '\\{N\\}'], [preg_quote($fyLong, '~'), '(\\d+)'], preg_quote($pattern, '~')) . '$~i';
    return preg_match($re, $n, $m) ? (int)$m[1] : null;
}

function free_seq(?int $seq, string $fy, int $id): ?int
{
    if ($seq === null) return null;
    $taken = q("SELECT id FROM erp_invoices WHERE kind = 'sale' AND fy = ? AND seq = ? AND id <> ?", [$fy, $seq, $id])->fetchColumn();
    return $taken ? null : $seq;
}

/** Removes an invoice or bill for good, with its lines and payments. */
function delete_invoice(int $id): void
{
    $pdo = db();
    $pdo->beginTransaction();
    q('DELETE FROM erp_payments WHERE invoice_id = ?', [$id]);
    q('DELETE FROM erp_invoice_lines WHERE invoice_id = ?', [$id]);
    q('UPDATE erp_invoices SET linked_id = NULL WHERE linked_id = ?', [$id]);
    q('DELETE FROM erp_invoices WHERE id = ?', [$id]);
    $pdo->commit();
}

/** "CE/{FY}/TI/{N}" → CE/202627/TI/004. {FY} is the year pair 202627, {N} the 3-digit number. */
function format_invoice_number(string $fy, int $seq): string
{
    $pattern = setting('number_format', 'CE/{FY}/TI/{N}');
    if (strpos($pattern, '{N}') === false) $pattern .= '/{N}';
    $fyLong = '20' . substr($fy, 0, 2) . substr($fy, 3, 2);
    $out = str_replace(['{FY}', '{N}'], [$fyLong, str_pad((string)$seq, 3, '0', STR_PAD_LEFT)], $pattern);
    return mb_substr(preg_replace('/[^A-Za-z0-9\/-]/', '', $out) ?? '', 0, 16);
}

function next_invoice_number_preview(): string
{
    $fy = fy_of(date('Y-m-d'));
    return format_invoice_number($fy, next_free_seq($fy));
}

/** The lowest number from this year's starting number that no invoice uses (numbers you typed in are skipped). */
function next_free_seq(string $fy, bool $lock = false): int
{
    $used = q("SELECT seq FROM erp_invoices WHERE kind = 'sale' AND fy = ? AND seq IS NOT NULL" . ($lock ? ' FOR UPDATE' : ''), [$fy])->fetchAll(PDO::FETCH_COLUMN);
    $used = array_flip(array_map('intval', $used));
    $taken = [];
    foreach (q("SELECT number FROM erp_invoices WHERE kind = 'sale' AND number <> ''")->fetchAll(PDO::FETCH_COLUMN) as $n) $taken[$n] = 1;
    $seq = max(1, (int)setting('seq_start_' . $fy, '1'));
    while (isset($used[$seq]) || isset($taken[format_invoice_number($fy, $seq)])) $seq++;
    return $seq;
}

function next_product_code(): string
{
    $n = (int)q("SELECT COALESCE(MAX(CAST(SUBSTRING(code, 5) AS UNSIGNED)), 0) FROM erp_products WHERE code LIKE 'ART-%'")->fetchColumn();
    return 'ART-' . str_pad((string)($n + 1), 3, '0', STR_PAD_LEFT);
}

/** Reads the artist roster the website uses (public_html/site/artists.js). */
function roster_from_site(): array
{
    $file = dirname(CIRCULR_APP) . '/public_html/site/artists.js';
    if (!is_file($file)) $file = dirname(CIRCULR_APP) . '/site/artists.js';
    if (!is_file($file)) return [];
    $js = (string)file_get_contents($file);
    $js = explode('window.CIRCULR_IG', $js)[0];
    $cats = ['comedians' => 'Stand-up comedian', 'musicians' => 'Musician', 'creators' => 'Content creator', 'others' => 'Act'];
    $out = [];
    $cat = '';
    foreach (preg_split('/\R/', $js) as $line) {
        if (preg_match('/^\s*"(\w+)":\s*\[/', $line, $m)) { $cat = $m[1]; continue; }
        if ($cat !== '' && preg_match('/^\s*\["([^"]+)",\s*"([^"]*)"(?:,\s*"([^"]*)")?\]/', $line, $m)) {
            $out[] = ['name' => $m[1], 'city' => $m[2], 'category' => ($m[3] ?? '') !== '' ? $m[3] : ($cats[$cat] ?? 'Artist')];
        }
    }
    return $out;
}

function import_roster(): int
{
    $added = 0;
    $sac = setting('default_sac', '999629');
    $have = array_flip(array_map('mb_strtolower', q('SELECT name FROM erp_products')->fetchAll(PDO::FETCH_COLUMN)));
    foreach (roster_from_site() as $a) {
        if (isset($have[mb_strtolower($a['name'])])) continue;
        $have[mb_strtolower($a['name'])] = 1;
        q("INSERT INTO erp_products (code, name, category, city, sac, gst_rate, active, source, created_at) VALUES (?, ?, ?, ?, ?, 18, 1, 'roster', NOW())",
            [next_product_code(), $a['name'], $a['category'], $a['city'], $sac]);
        $added++;
    }
    return $added;
}

function csv_cell($v): string
{
    $v = (string)$v;
    if ($v !== '' && strpos('=+-@', $v[0]) !== false && !is_numeric($v)) $v = "'" . $v;
    return '"' . str_replace('"', '""', $v) . '"';
}

/** "Artist Name - Corporate Show - City": artist, then what it was, then the city. */
function line_description(?array $product, string $work, string $city): string
{
    return implode(' - ', array_filter([$product['name'] ?? '', $work, $city], 'strlen'));
}

/** For lines saved before artist / work / city were kept apart. */
function line_parts(array $l, ?array $product): array
{
    if (($l['work'] ?? '') !== '' || ($l['city'] ?? '') !== '') return [$l['work'], $l['city']];
    $d = (string)($l['description'] ?? '');
    if ($product && stripos($d, $product['name'] . ' - ') === 0) $d = substr($d, strlen($product['name']) + 3);
    elseif ($product && strcasecmp($d, $product['name']) === 0) $d = '';
    return [$d, ''];
}

/** How many invoices and bills name this client or vendor. */
function party_use_count(int $id): int
{
    return (int)q('SELECT COUNT(*) FROM erp_invoices WHERE party_id = ?', [$id])->fetchColumn();
}

/**
 * Deletes a client or vendor and their GST certificate. Their invoices and bills stay,
 * each keeping the name, address, GSTIN and PAN it was made with.
 */
function delete_party(int $id): void
{
    $p = party($id);
    if (!$p) return;
    $pdo = db();
    $pdo->beginTransaction();
    q("UPDATE erp_invoices SET bill_name = ?, bill_address = ?, bill_gstin = ?, bill_pan = ? WHERE party_id = ? AND bill_name = ''",
      [$p['name'], (string)$p['address'], (string)$p['gstin'], (string)$p['pan'], $id]);
    q('DELETE FROM erp_parties WHERE id = ?', [$id]);
    $pdo->commit();
    $f = (string)($p['cert_file'] ?? '');
    if ($f !== '' && preg_match('/^party-\d+\.(pdf|jpg|png)$/', $f) && is_file(CIRCULR_PRIVATE . '/gst-certs/' . $f)) unlink(CIRCULR_PRIVATE . '/gst-certs/' . $f);
}
