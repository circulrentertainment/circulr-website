<?php
/*
 * The cash book: every rupee of cash that came in or went out, from vouchers, invoices, bills and
 * expenses marked Cash, plus entries typed here (bank deposits, withdrawals…). It starts from the
 * opening cash you set, on that day.
 */

// key => [label, sign]
const CASH_KINDS = [
    'to_bank' => ['Cash deposited in the bank', -1], 'from_bank' => ['Cash withdrawn from the bank', 1],
    'owner_in' => ['Cash you put into the business', 1], 'owner_out' => ['Cash you took out', -1],
    'other_in' => ['Other cash received', 1], 'other_out' => ['Other cash paid', -1],
    'extra' => ['Counted more than shown', 1], 'short' => ['Counted less than shown', -1],
];

function cash_open(): array
{
    $d = setting('cash_open_date');
    return ['set' => $d !== '', 'date' => $d !== '' ? $d : '1970-01-01', 'amount' => $d !== '' ? (float)setting('cash_open_amount', '0') : 0.0];
}

/** Cash movements between two dates, oldest first: date, what, ref, link, amount (+ in, − out). */
function cash_moves(string $a, string $b): array
{
    $a = max($a, cash_open()['date']);
    $out = [];
    // An event's vouchers for one day are one line.
    foreach (q("SELECT v.vdate, e.id, e.name, COUNT(*) n, SUM(v.pay_cash) amt FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id
                WHERE v.cancelled = 0 AND v.pay_cash > 0 AND v.vdate BETWEEN ? AND ? GROUP BY v.vdate, e.id, e.name", [$a, $b])->fetchAll() as $r) {
        $out[] = ['date' => $r['vdate'], 'what' => 'Event vouchers', 'ref' => $r['name'] . ' · ' . $r['n'] . ' voucher' . ($r['n'] == 1 ? '' : 's'), 'amount' => (float)$r['amt'],
            'href' => url('vouchers', ['event' => $r['id'], 'm' => 'cash', 'per' => 'custom', 'from' => $r['vdate'], 'to' => $r['vdate']]), 'id' => 0];
    }
    foreach (q("SELECT p.paid_on, p.amount, i.id, i.kind, i.number, COALESCE(NULLIF(i.bill_name, ''), c.name) party FROM erp_payments p JOIN erp_invoices i ON i.id = p.invoice_id
                LEFT JOIN erp_parties c ON c.id = i.party_id WHERE p.mode = 'Cash' AND p.paid_on BETWEEN ? AND ? ORDER BY p.id", [$a, $b])->fetchAll() as $r) {
        $sale = $r['kind'] === 'sale';
        $back = (float)$r['amount'] < 0;
        $out[] = ['date' => $r['paid_on'], 'what' => $sale ? ($back ? 'Refund to client' : 'Received from client') : ($back ? 'Refund from vendor' : 'Paid to vendor'),
            'ref' => invoice_label($r) . ' · ' . $r['party'], 'amount' => ($sale ? 1 : -1) * (float)$r['amount'], 'href' => url('invoice', ['id' => $r['id']]), 'id' => 0];
    }
    foreach (q("SELECT * FROM erp_expenses WHERE pay_mode = 'Cash' AND exp_date BETWEEN ? AND ? ORDER BY id", [$a, $b])->fetchAll() as $r) {
        $out[] = ['date' => $r['exp_date'], 'what' => 'Expense', 'ref' => expense_label($r) . ' · ' . $r['category'], 'amount' => -(float)$r['total'], 'href' => url('expense_edit', ['id' => $r['id']]), 'id' => 0];
    }
    foreach (q('SELECT * FROM erp_cash WHERE cdate BETWEEN ? AND ? ORDER BY id', [$a, $b])->fetchAll() as $r) {
        $out[] = ['date' => $r['cdate'], 'what' => CASH_KINDS[$r['kind']][0] ?? 'Cash entry', 'ref' => $r['note'], 'amount' => (float)$r['amount'], 'href' => url('cash', ['id' => $r['id']]) . '#entry', 'id' => (int)$r['id']];
    }
    usort($out, function ($x, $y) { return [$x['date'], $x['amount'] < 0 ? 1 : 0] <=> [$y['date'], $y['amount'] < 0 ? 1 : 0]; });
    return $out;
}

/** Cash in hand at the end of a day. */
function cash_balance(string $on): float
{
    $o = cash_open();
    if ($on < $o['date']) return 0.0;
    return round($o['amount'] + array_sum(array_map(function ($m) { return $m['amount']; }, cash_moves($o['date'], $on))), 2);
}

/** Payments and expenses with no payment mode: any that were cash are missing from the cash book. */
function cash_unknown(): int
{
    $d = cash_open()['date'];
    return (int)q("SELECT COUNT(*) FROM erp_payments WHERE mode = '' AND paid_on >= ?", [$d])->fetchColumn()
        + (int)q("SELECT COUNT(*) FROM erp_expenses WHERE pay_mode = '' AND exp_date >= ?", [$d])->fetchColumn();
}

function delete_cash(int $id): void
{
    $r = q('SELECT * FROM erp_cash WHERE id = ?', [$id])->fetch();
    if (!$r) return;
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('cash', (CASH_KINDS[$r['kind']][0] ?? 'Entry') . ' ' . money(abs((float)$r['amount'])), nice_date($r['cdate']) . ($r['note'] !== '' ? ' · ' . $r['note'] : ''), ['cash' => $r]);
    q('DELETE FROM erp_cash WHERE id = ?', [$id]);
    $pdo->commit();
}
