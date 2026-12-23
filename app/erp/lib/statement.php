<?php
// One client's or vendor's account: every invoice, bill, note, TDS and payment in date order, with a running balance.

/**
 * Rows of [date, what, detail, charge, credit] up to a date. A charge is what they owe you; a credit is what you owe them or they paid.
 * Money still to pay a vendor comes out negative.
 */
function statement_rows(int $partyId, string $to = '9999-12-31'): array
{
    $rows = [];
    $add = function (string $on, int $order, string $what, string $detail, float $amt, string $link = '') use (&$rows, $to) { if ($on <= $to && abs($amt) > 0.005) $rows[] = ['on' => $on, 'o' => $order, 'what' => $what, 'detail' => $detail, 'amt' => round($amt, 2), 'link' => $link]; };
    foreach (['sale' => 1, 'purchase' => -1] as $kind => $s) {
        if (!can($kind === 'sale' ? 'invoices' : 'bills')) continue;
        foreach (q("SELECT * FROM erp_invoices WHERE party_id = ? AND kind = ? AND status IN ('issued','paid') ORDER BY inv_date, id", [$partyId, $kind])->fetchAll() as $i) {
            $l = ($kind === 'sale' ? 'Invoice ' : 'Bill ') . invoice_label($i);
            $u = url('invoice', ['id' => $i['id']]);
            $add($i['inv_date'], 1, $l, (string)$i['event_ref'], $s * (float)$i['total'], $u);
            foreach (notes_for((int)$i['id']) as $n) $add($n['note_date'], 2, ucfirst($n['type']) . ' note ' . $n['number'], 'On ' . $l, $s * (float)$n['adj'], $u);
            $add($kind === 'sale' ? ($i['tds_on'] ?: $i['inv_date']) : $i['inv_date'], 3, 'TDS deducted', 'On ' . $l, -$s * (float)$i['tds'], $u);
            $add($i['inv_date'], 3, 'Commission kept back', 'On ' . $l, -$s * commission_held($i), $u);
            foreach (q('SELECT * FROM erp_payments WHERE invoice_id = ? ORDER BY paid_on, id', [$i['id']])->fetchAll() as $p) $add($p['paid_on'], 4, (float)$p['amount'] < 0 ? 'Refund' : ($kind === 'sale' ? 'Payment received' : 'Payment made'), implode(' · ', array_filter(['For ' . invoice_label($i), $p['mode'], $p['reference']], 'strlen')), -$s * (float)$p['amount'], $u);
        }
    }
    usort($rows, function ($a, $b) { return strcmp($a['on'], $b['on']) ?: $a['o'] <=> $b['o']; });
    return $rows;
}

/** "They owe you ₹x", "You owe them ₹x" or "All settled". */
function balance_words(float $b, string $them = 'They'): string
{
    if (abs($b) <= 0.005) return 'All settled';
    return $b > 0 ? $them . ' owe' . ($them === 'They' ? '' : 's') . ' ' . money($b) : 'You owe ' . ($them === 'They' ? 'them' : $them) . ' ' . money(-$b);
}
