<?php
/*
 * TDS both ways. 'in': what clients deducted from you (recorded on the sales invoice, and taken off its balance).
 * 'out': what you deducted from artists and vendors (on their bills). Certificates are kept for each person and quarter.
 */

/** 2026-12-05 → "2026-Q3" (the third quarter of the financial year that starts in 2026). */
function tds_quarter(string $date): string
{
    $m = (int)substr($date, 5, 2);
    $y = (int)substr($date, 0, 4) - ($m < 4 ? 1 : 0);
    return $y . '-Q' . ($m < 4 ? 4 : intdiv($m - 1, 3));
}

function tds_quarter_name(string $q): string
{
    $y = (int)substr($q, 0, 4);
    return ['1' => 'Apr to Jun ' . $y, '2' => 'Jul to Sep ' . $y, '3' => 'Oct to Dec ' . $y, '4' => 'Jan to Mar ' . ($y + 1)][substr($q, 6, 1)] ?? $q;
}

function tds_quarter_ok($q): bool
{
    return is_string($q) && (bool)preg_match('/^20\d\d-Q[1-4]$/', $q);
}

/** TDS on live invoices ('in') or bills ('out') dated in a period. */
function tds_rows(string $side, string $a, string $b): array
{
    $date = $side === 'in' ? 'COALESCE(i.tds_on, i.inv_date)' : 'i.inv_date';
    $rows = q("SELECT i.id, i.kind, i.number, i.party_id, i.inv_date, i.taxable, i.tds, i.tds_rate, i.tds_paid_on, i.tds_challan, $date tds_date, COALESCE(NULLIF(i.bill_name, ''), p.name) party_name, p.pan
        FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE i.kind = ? AND i.status IN ('issued','paid') AND i.tds > 0 AND $date BETWEEN ? AND ? ORDER BY tds_date DESC, i.id DESC", [$side === 'in' ? 'sale' : 'purchase', $a, $b])->fetchAll();
    foreach ($rows as &$r) $r['quarter'] = tds_quarter($r['tds_date']);
    return $rows;
}

/** One entry for each person and quarter, with the certificate if there is one. */
function tds_groups(array $rows, string $side): array
{
    $certs = [];
    foreach (q('SELECT * FROM erp_tds_certs WHERE side = ?', [$side])->fetchAll() as $c) $certs[$c['party_id'] . '|' . $c['quarter']] = $c;
    $g = [];
    foreach ($rows as $r) {
        $k = $r['party_id'] . '|' . $r['quarter'];
        if (!isset($g[$k])) $g[$k] = ['party_id' => (int)$r['party_id'], 'name' => $r['party_name'], 'quarter' => $r['quarter'], 'tds' => 0.0, 'docs' => [], 'cert' => $certs[$k] ?? null];
        $g[$k]['tds'] += (float)$r['tds'];
        $g[$k]['docs'][] = $r;
    }
    uasort($g, function ($a, $b) { return strcmp($b['quarter'], $a['quarter']) ?: strcasecmp($a['name'], $b['name']); });
    return $g;
}

/** When TDS on a bill of this date is due: the 7th of the next month, or 30 April for March. */
function tds_due(string $date): string
{
    $m = (int)substr($date, 5, 2);
    $y = (int)substr($date, 0, 4);
    return $m === 3 ? $y . '-04-30' : date('Y-m-d', mktime(0, 0, 0, $m + 1, 7, $y));
}

function tds_cert_file(array $c): string
{
    $f = (string)$c['file'];
    return preg_match('/^tds-\d+\.(pdf|jpg|png)$/', $f) && is_file(doc_dir('tds') . '/' . $f) ? doc_dir('tds') . '/' . $f : '';
}

/** Records what a client deducted. Returns why not, or ''. */
function tds_client_set(array $inv, float $rate, float $amount, string $on): string
{
    if ($amount < 0 || $rate < 0 || $rate > 100) return 'Type an amount above zero.';
    if ($amount > (float)$inv['balance'] + (float)$inv['tds'] + 0.005) return 'That is more than what is still due on this invoice (' . money((float)$inv['balance'] + (float)$inv['tds']) . ').';
    if ($amount > 0 && !real_date($on)) return 'Add the date it was deducted.';
    q('UPDATE erp_invoices SET tds_rate = ?, tds = ?, tds_on = ?, updated_at = NOW() WHERE id = ?', [$amount > 0 ? $rate : 0, $amount, $amount > 0 ? $on : null, $inv['id']]);
    payment_status_refresh((int)$inv['id']);
    return '';
}
