<?php
// Payment reminders: who owes what, and a message ready for each. Nothing is sent from here: the person checks it and sends it themselves.

const REMIND_TEXT = [
    'soon' => "Hi {client},\n\nHope you’re doing well. This is a friendly reminder that {amount} for invoice {invoice} is due on {due}.\n\n{bank}\n\nIf you’ve already paid, please share the payment reference. Thank you!\n\nRegards,\n{business}",
    'late' => "Hi {client},\n\n{amount} for invoice {invoice} was due on {due} and is still open on our side. Could you please arrange the payment, or tell us when to expect it?\n\n{bank}\n\nIf you’ve already paid, please share the payment reference. Thank you!\n\nRegards,\n{business}",
    'open' => "Hi {client},\n\nThis is a reminder that {amount} for invoice {invoice}, dated {date}, is still to be paid. Could you please arrange it, or tell us when to expect it?\n\n{bank}\n\nIf you’ve already paid, please share the payment reference. Thank you!\n\nRegards,\n{business}",
];

/** Every issued sales invoice with money still due, latest first, with how late it is and when it was last chased. */
function remind_rows(int $id = 0): array
{
    $last = [];
    foreach (q('SELECT invoice_id, MAX(sent_at) at, COUNT(*) n FROM erp_reminders GROUP BY invoice_id')->fetchAll() as $r) $last[(int)$r['invoice_id']] = $r;
    $out = [];
    $today = date('Y-m-d');
    foreach (invoice_rows('sale', "i.status IN ('issued','paid')" . ($id ? ' AND i.id = ' . $id : ''), [], 5000) as $r) {
        if ($r['balance'] <= 0.005) continue;
        $p = party((int)$r['party_id']);
        $d = $r['deal_id'] ? q('SELECT email, phone, contact FROM erp_deals WHERE id = ?', [$r['deal_id']])->fetch() : null;
        $r['email'] = (string)($p['email'] ?? '') !== '' ? $p['email'] : (string)($d['email'] ?? '');
        $r['phone'] = (string)($p['phone'] ?? '') !== '' ? $p['phone'] : (string)($d['phone'] ?? '');
        $r['late'] = $r['due_date'] ? (int)round((strtotime($today) - strtotime($r['due_date'])) / 86400) : null;
        $r['when'] = $r['late'] === null ? 'open' : ($r['late'] > 0 ? 'late' : 'soon');
        $r['asked'] = $last[(int)$r['id']] ?? null;
        $out[] = $r;
    }
    usort($out, function ($a, $b) { return ($b['late'] ?? -9999) <=> ($a['late'] ?? -9999) ?: strcmp($a['inv_date'], $b['inv_date']); });
    return $out;
}

/** [subject, message] for one unpaid invoice. */
function remind_message(array $r): array
{
    $bank = array_filter(['Account name' => setting('bank_account_name'), 'Account no' => setting('bank_account_no'), 'IFSC' => setting('bank_ifsc'), 'UPI' => setting('bank_upi')], 'strlen');
    $x = [];
    foreach ($bank as $k => $v) $x[] = $k . ': ' . $v;
    $fill = ['{client}' => $r['party_name'], '{amount}' => money((float)$r['balance']), '{invoice}' => $r['number'], '{date}' => nice_date($r['inv_date']), '{due}' => nice_date($r['due_date']), '{days}' => (string)max(0, (int)$r['late']),
        '{bank}' => $x ? "Bank details:\n" . implode("\n", $x) : '', '{business}' => setting('biz_name', 'Circulr Entertainment')];
    $text = strtr(setting('remind_' . $r['when'], REMIND_TEXT[$r['when']]), $fill);
    return [($r['when'] === 'late' ? 'Payment overdue: ' : 'Payment reminder: ') . $r['number'], trim(preg_replace('/\n{3,}/', "\n\n", $text) ?? $text)];
}

function remind_when(array $r): string
{
    if ($r['late'] === null) return 'No due date';
    if ($r['late'] > 0) return $r['late'] . ' day' . ($r['late'] === 1 ? '' : 's') . ' late';
    return $r['late'] === 0 ? 'Due today' : 'Due in ' . -$r['late'] . ' day' . ($r['late'] === -1 ? '' : 's');
}
