<?php
/*
 * Bank statements. Uploaded lines wait here with a suggestion each. Nothing reaches the books until you
 * approve the line: it is then tied to something already recorded, or makes the payment, expense, cash
 * entry or voucher itself. 'link' names that record: p payment, x expense, c cash entry, v voucher,
 * s set of vouchers, e event (a lump sum of its vouchers), m commission on a bill.
 */

const BANK_IN = ['inv' => 'Payment for an invoice', 'have' => 'Already recorded in the ERP', 'tickets' => 'Ticket money, vouchers already made', 'voucher' => 'Ticket sale: make the voucher',
    'comm' => 'Commission you earned', 'cash' => 'Cash you deposited', 'income' => 'Other income', 'own' => 'Not income: own money, loan, transfer', 'skip' => 'Ignore this line'];
const BANK_OUT = ['inv' => 'Payment for a bill', 'have' => 'Already recorded in the ERP', 'expense' => 'New expense', 'cash' => 'Cash you withdrew',
    'tax' => 'GST, TDS or income tax paid', 'own' => 'Not an expense: own money, loan, transfer', 'skip' => 'Ignore this line'];
const BANK_INCOME = ['Bank interest', 'Refund or cashback', 'Other income'];
const BANK_OWN = ['Own money', 'Transfer between accounts', 'Loan', 'Security deposit', 'Refund for a cancelled voucher'];
const BANK_PAGE = 60;
// Words in a bank's description that say nothing about who it was
const BANK_STOP = ['UPI', 'NEFT', 'IMPS', 'RTGS', 'TRF', 'TRANSFER', 'TFR', 'BY', 'TO', 'FROM', 'INB', 'INF', 'MB', 'NET', 'BANK', 'BANKING', 'PAYMENT', 'PAY', 'CR', 'DR', 'POS', 'ACH', 'NACH', 'ECS',
    'ECOM', 'PUR', 'REF', 'NO', 'TXN', 'TPT', 'FT', 'CHQ', 'CLG', 'PAID', 'THE', 'AND', 'SENT', 'USING', 'VIA', 'MMT', 'BIL', 'ONL', 'IB', 'CARD', 'DEBIT', 'CREDIT', 'MR', 'MRS', 'MS', 'COLLECT', 'P2A', 'P2M', 'UTR'];

/** The choices for a line, less those that reach into a section this person has no access to. */
function bank_kinds(bool $in): array
{
    $k = $in ? BANK_IN : BANK_OUT;
    if (!can('invoices|bills', 'edit')) unset($k['inv']);
    if (!can('bills', 'edit')) unset($k['comm']);
    if (!can('expenses', 'add')) unset($k['expense']);
    if (!can('cash', 'add')) unset($k['cash']);
    if (!can('vouchers', 'add')) unset($k['voucher']);
    if (!can('vouchers')) unset($k['tickets']);
    if (!can('invoices|bills|expenses|cash|vouchers')) unset($k['have']);
    return $k;
}

function bank_line(int $id): ?array
{
    return q('SELECT * FROM erp_bank WHERE id = ?', [$id])->fetch() ?: null;
}

/** Stores the lines read from a statement. A line already stored, even from another file, is left out. */
function bank_store(string $account, array $lines): array
{
    $seen = [];
    $new = 0; $dupe = 0;
    $pdo = db();
    $pdo->beginTransaction();
    $st = $pdo->prepare('INSERT IGNORE INTO erp_bank (account, bdate, narration, ref, amount, balance, hash, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
    foreach ($lines as $l) {
        $amt = number_format((float)$l['a'], 2, '.', '');
        $bal = $l['b'] === null ? null : number_format((float)$l['b'], 2, '.', '');
        $key = mb_strtolower($account) . '|' . $l['d'] . '|' . $amt . '|' . ($bal ?? name_key($l['n'] . $l['r']));
        $seen[$key] = ($seen[$key] ?? 0) + 1;
        $st->execute([$account, $l['d'], $l['n'], $l['r'], $amt, $bal, sha1($key . '|' . $seen[$key])]);
        if ($st->rowCount()) $new++; else $dupe++;
    }
    $pdo->commit();
    return [$new, $dupe];
}

/** Checks lines sent by the browser. Returns them cleaned, or a message. */
function bank_lines_from_json(string $json)
{
    $in = json_decode($json, true);
    if (!is_array($in) || !$in) return 'No transactions were found in the file.';
    if (count($in) > 5000) return 'That is more than 5,000 lines. Upload it in parts.';
    $out = [];
    foreach ($in as $l) {
        if (!is_array($l)) return 'The file couldn’t be read properly.';
        $d = clean_text($l['d'] ?? '', 10);
        $a = round((float)(is_numeric($l['a'] ?? null) ? $l['a'] : 0), 2);
        if (!real_date($d) || $a == 0.0 || abs($a) > 9999999999) return 'A line has no date or amount, so nothing was stored.';
        $out[] = ['d' => $d, 'a' => $a, 'b' => is_numeric($l['b'] ?? null) ? round((float)$l['b'], 2) : null,
            'n' => preg_replace('/\s+/', ' ', clean_text($l['n'] ?? '', 500)), 'r' => clean_text($l['r'] ?? '', 80)];
    }
    return $out;
}

/** Lines whose payment, expense or voucher was deleted go back to be checked again. */
function bank_heal(): void
{
    foreach (['p' => 'erp_payments', 'x' => 'erp_expenses', 'c' => 'erp_cash', 'v' => 'erp_vouchers', 'e' => 'erp_events', 'm' => 'erp_invoices'] as $k => $t) {
        q("UPDATE erp_bank b LEFT JOIN $t t ON t.id = CAST(SUBSTRING(b.link, 3) AS UNSIGNED) SET b.kind = '', b.link = '', b.made = 0, b.booked_at = NULL WHERE b.link LIKE '$k:%' AND t.id IS NULL");
    }
    q("UPDATE erp_bank b SET b.kind = '', b.link = '', b.made = 0, b.booked_at = NULL WHERE b.link LIKE 's:%' AND NOT EXISTS (SELECT 1 FROM erp_vouchers v WHERE v.set_id = CAST(SUBSTRING(b.link, 3) AS UNSIGNED))");
}

/** How the money moved, from the bank's words. */
function bank_mode(string $n): string
{
    if (preg_match('/\bUPI\b|@[a-z]{2,}/i', $n)) return 'UPI';
    if (preg_match('/\b(CHQ|CHEQUE|CLG|CTS)\b/i', $n)) return 'Cheque';
    if (preg_match('/\b(POS|ECOM|VISA|RUPAY|MASTERCARD|DEBIT CARD)\b/i', $n)) return 'Card';
    return 'Bank transfer';
}

/** The words that identify who it was, without numbers and bank codes. */
function bank_words(string $s): array
{
    $w = [];
    foreach (preg_split('/[^A-Z0-9&.\']+/', strtoupper($s)) as $x) {
        $x = trim($x, ".'&");
        if (strlen($x) < 2 || preg_match('/\d/', $x) || in_array($x, BANK_STOP, true)) continue;
        $w[] = $x;
    }
    return $w;
}

/** The person or firm in a bank description, or ''. */
function bank_who(string $n): string
{
    foreach (preg_split('~[-/:*|@]+~', $n) as $part) {
        $w = bank_words($part);
        if (strlen(implode('', $w)) >= 4) return mb_substr(ucwords(strtolower(implode(' ', $w))), 0, 60);
    }
    return '';
}

function bank_key(string $n): string
{
    return strtolower(bank_who($n));
}

/** Everything the suggestions and pickers need, read once for the page. */
function bank_context(): array
{
    $c = ['used' => [], 'learn' => []];
    foreach (q("SELECT narration, amount, kind, link, category, who FROM erp_bank WHERE kind <> '' ORDER BY booked_at, id")->fetchAll() as $r) {
        if ($r['link'] !== '' && $r['link'][0] !== 'e') $c['used'][$r['link']] = 1;
        $k = bank_key($r['narration']);
        if ($k !== '' && in_array($r['kind'], ['expense', 'income', 'own', 'tax'], true)) $c['learn'][((float)$r['amount'] > 0 ? '+' : '-') . $k] = $r;
    }
    $live = "i.status IN ('issued','paid')";
    $c['sale'] = array_values(array_filter(invoice_rows('sale', $live, [], 5000), function ($r) { return abs($r['balance']) > 0.005; }));
    $c['purchase'] = array_values(array_filter(invoice_rows('purchase', $live, [], 5000), function ($r) { return abs($r['balance']) > 0.005; }));
    $c['comm'] = invoice_rows('purchase', $live . " AND i.commission > 0 AND i.commission_mode = 'separate' AND i.commission_got IS NULL", [], 1000);
    // Recorded money that no line is tied to yet, by signed amount
    $rec = [];
    $add = function (string $link, float $amt, string $date, string $label) use (&$rec, $c) {
        if (!isset($c['used'][$link])) $rec[number_format($amt, 2, '.', '')][] = ['link' => $link, 'date' => $date, 'label' => $label . ' · ' . nice_date($date)];
    };
    foreach (q("SELECT p.id, p.paid_on, p.amount, i.id iid, i.kind, i.number, COALESCE(NULLIF(i.bill_name, ''), c.name) party FROM erp_payments p JOIN erp_invoices i ON i.id = p.invoice_id LEFT JOIN erp_parties c ON c.id = i.party_id WHERE p.mode <> 'Cash'")->fetchAll() as $r) {
        if (can($r['kind'] === 'sale' ? 'invoices' : 'bills')) $add('p:' . $r['id'], ($r['kind'] === 'sale' ? 1 : -1) * (float)$r['amount'], $r['paid_on'], 'Payment on ' . invoice_label(['id' => $r['iid']] + $r) . ', ' . $r['party']);
    }
    foreach (q("SELECT * FROM erp_expenses WHERE pay_mode <> 'Cash'")->fetchAll() as $r) if (can('expenses')) $add('x:' . $r['id'], -(float)$r['total'], $r['exp_date'], 'Expense, ' . expense_label($r));
    foreach (q("SELECT * FROM erp_cash WHERE kind IN ('to_bank', 'from_bank')")->fetchAll() as $r) if (can('cash')) $add('c:' . $r['id'], -(float)$r['amount'], $r['cdate'], CASH_KINDS[$r['kind']][0]);
    $full = []; // events whose UPI and bank money is all matched already
    $c['events'] = q("SELECT e.id, e.name, e.venue, e.event_date, COALESCE(SUM(v.pay_upi + v.pay_bank), 0) got,
        (SELECT COALESCE(SUM(b.amount), 0) FROM erp_bank b WHERE b.link = CONCAT('e:', e.id)) matched
        FROM erp_events e LEFT JOIN erp_vouchers v ON v.event_id = e.id AND v.cancelled = 0 GROUP BY e.id, e.name, e.venue, e.event_date ORDER BY e.event_date DESC, e.id DESC")->fetchAll();
    foreach ($c['events'] as $e) if ((float)$e['matched'] >= (float)$e['got'] - 0.005) $full[$e['id']] = 1;
    foreach (q('SELECT v.id, v.set_id, v.event_id, v.number, v.vdate, v.issued_to, v.pay_upi + v.pay_bank amt FROM erp_vouchers v WHERE v.cancelled = 0 AND v.pay_upi + v.pay_bank > 0')->fetchAll() as $r) if (!isset($full[$r['event_id']]) && !isset($c['used']['s:' . $r['set_id']])) $add('v:' . $r['id'], (float)$r['amt'], $r['vdate'], 'Voucher ' . $r['number'] . ', ' . $r['issued_to']);
    $c['rec'] = $rec;
    $c['days'] = [];
    foreach (q('SELECT event_id, vdate, SUM(pay_upi) upi, SUM(pay_bank) bank, SUM(pay_upi + pay_bank) both_ FROM erp_vouchers WHERE cancelled = 0 AND CONCAT(\'s:\', set_id) NOT IN (SELECT link FROM erp_bank WHERE link LIKE \'s:%\') GROUP BY event_id, vdate')->fetchAll() as $r) if (!isset($full[$r['event_id']])) {
        foreach (['upi', 'bank', 'both_'] as $k) if ((float)$r[$k] > 0) $c['days'][number_format((float)$r[$k], 2, '.', '')][] = $r;
    }
    // Only what this person has access to
    if (!can('invoices', 'edit')) $c['sale'] = [];
    if (!can('bills', 'edit')) $c['purchase'] = $c['comm'] = [];
    if (!can('vouchers')) {
        $c['events'] = $c['days'] = [];
        foreach ($c['rec'] as $k => $xs) $c['rec'][$k] = array_values(array_filter($xs, function ($x) { return $x['link'][0] !== 'v'; }));
    }
    return $c;
}

function bank_days_apart(string $a, string $b): int
{
    return (int)round(abs(strtotime($a) - strtotime($b)) / 86400);
}

/** Recorded money of the same amount, nearest date first, up to 45 days apart. */
function bank_matches(array $l, array $c): array
{
    $m = array_values(array_filter($c['rec'][number_format((float)$l['amount'], 2, '.', '')] ?? [], function ($r) use ($l) { return bank_days_apart($r['date'], $l['bdate']) <= 45; }));
    usort($m, function ($x, $y) use ($l) { return bank_days_apart($x['date'], $l['bdate']) <=> bank_days_apart($y['date'], $l['bdate']); });
    return $m;
}

const BANK_WORDS = [
    '/\b(AIRTEL|JIO|VODAFONE|BSNL|BROADBAND|RECHARGE)\b/' => 'Phone & internet',
    '/\b(INDIGO|INTERGLOBE|AIR ?INDIA|AKASA|SPICEJET|IRCTC|MAKEMYTRIP|GOIBIBO|CLEARTRIP|IXIGO|UBER|OLA|RAPIDO|FASTAG|PETROL|FUEL|IOCL|HPCL|BPCL)\b/' => 'Travel & transport',
    '/\b(OYO|HOTELS?|AIRBNB|AGODA|BOOKING ?COM|TREEBO)\b/' => 'Hotels & stay',
    '/\b(SWIGGY|ZOMATO|RESTAURANT|CAFE|BLINKIT|ZEPTO)\b/' => 'Food & hospitality',
    '/\b(FACEBOOK|META ?PLATFORMS|GOOGLE ?ADS|LINKEDIN)\b/' => 'Marketing & advertising',
    '/\b(ADOBE|CANVA|MICROSOFT|HOSTINGER|GODADDY|GOOGLE|ZOHO|OPENAI|ANTHROPIC|NOTION|SPOTIFY)\b/' => 'Software & subscriptions',
    '/\b(SALARY|WAGES)\b/' => 'Salaries & freelancers', '/\b(RENT|ELECTRICITY|APDCL)\b/' => 'Office rent & utilities', '/\bINSURANCE\b/' => 'Insurance',
];

/**
 * What a line looks like: kind, ref, category, who, why, and whether it is safe to tick already.
 * $c['used'] grows as records are suggested, so two lines never get the same one.
 */
function bank_suggest(array $l, array &$c): array
{
    $n = strtoupper($l['narration']);
    $in = (float)$l['amount'] > 0;
    $amt = abs((float)$l['amount']);
    $who = bank_who($l['narration']);
    $s = ['kind' => '', 'ref' => '', 'category' => '', 'who' => $who, 'why' => '', 'sure' => false];
    foreach (bank_matches($l, $c) as $m) {
        if (isset($c['used'][$m['link']])) continue;
        $gap = bank_days_apart($m['date'], $l['bdate']);
        if ($gap > 10) break;
        $c['used'][$m['link']] = 1;
        return ['kind' => 'have', 'ref' => $m['link'], 'why' => 'Same amount already recorded', 'sure' => $gap <= 3] + $s;
    }
    if (preg_match($in ? '/\b(CASH DEP\w*|BY CASH|CDM|CASH DEPOSIT)\b/' : '/\b(ATM|ATW|NWD|EAW|ATL|CASH W\w*|(?:CHQ|CHEQUE|CASH)\b.*\bSELF|SELF\b.*\b(?:CHQ|CHEQUE|CASH))\b/', $n) && !preg_match('/\b(UPI|IMPS|NEFT|RTGS)\b/', $n) && !preg_match('/\b(CHARGES?|CHRG|CHG|FEE)\b/', $n)) {
        return ['kind' => 'cash', 'why' => $in ? 'Looks like a cash deposit' : 'Looks like a cash withdrawal', 'sure' => true] + $s;
    }
    if ($in) foreach ($c['days'][number_format($amt, 2, '.', '')] ?? [] as $d) {
        $dk = 'd:' . $d['event_id'] . $d['vdate'];
        if (bank_days_apart($d['vdate'], $l['bdate']) > 5 || isset($c['used'][$dk])) continue;
        $c['used'][$dk] = 1;
        return ['kind' => 'tickets', 'ref' => 'e:' . $d['event_id'], 'why' => 'Matches a day’s ticket money'] + $s;
    }
    // Open invoices (money in) or bills (money out): by name, amount, or both
    $key = name_key($n);
    $best = null; $score = 0;
    foreach ($c[$in ? 'sale' : 'purchase'] as $r) {
        if ($r['balance'] <= 0.005 || isset($c['used']['i:' . $r['id']])) continue;
        $pk = name_key((string)$r['party_name']);
        $named = strlen($pk) >= 4 && strpos($key, substr($pk, 0, 12)) !== false;
        $exact = abs($r['balance'] - $amt) < 0.01;
        $short = false; // the client may have kept back TDS
        if ($in) foreach ([1, 2, 5, 10] as $t) if (abs($r['balance'] - round((float)$r['taxable'] * $t / 100, 2) - $amt) <= 1) $short = $t;
        $sc = ($named ? 4 : 0) + ($exact ? 3 : 0) + ($short && $named ? 2 : 0) + ($named && $amt < $r['balance'] ? 1 : 0);
        if ($r['inv_date'] > $l['bdate']) $sc -= 2;
        if ($sc > $score) { $score = $sc; $best = [$r, $named, $exact, $short]; }
    }
    if ($best && $score >= 3) {
        [$r, $named, $exact, $short] = $best;
        if ($exact) $c['used']['i:' . $r['id']] = 1;
        return ['kind' => 'inv', 'ref' => 'i:' . $r['id'], 'why' => $exact ? ($named ? 'Name and amount match' : 'Amount matches') : ($short && $named ? 'Short by ' . $short . '%: the client may have kept TDS' : 'Name matches, part payment'), 'sure' => $named && $exact] + $s;
    }
    if ($in) foreach ($c['comm'] as $r) if (abs((float)$r['commission'] - $amt) < 0.01 && !isset($c['used']['m:' . $r['id']])) {
        $c['used']['m:' . $r['id']] = 1;
        return ['kind' => 'comm', 'ref' => 'm:' . $r['id'], 'why' => 'Commission of the same amount is due'] + $s;
    }
    if (($k = bank_key($l['narration'])) !== '' && isset($c['learn'][($in ? '+' : '-') . $k])) {
        $p = $c['learn'][($in ? '+' : '-') . $k];
        return ['kind' => $p['kind'], 'category' => $p['category'], 'who' => $p['who'] ?: $who, 'why' => 'Same as last time', 'sure' => true] + $s;
    }
    if (!$in && preg_match('/\b(CHARGES?|CHRGS?|CHGS?|SMS ALERT\w*|AMC|ANNUAL FEE|MIN BAL\w*|COMMISSION ON)\b/', $n)) return ['kind' => 'expense', 'category' => 'Bank charges', 'who' => 'Bank', 'why' => 'Looks like a bank charge', 'sure' => true] + $s;
    if (!$in && preg_match('/\b(GST|GSTN|CBIC|CBDT|TDS|INCOME ?TAX|ADVANCE TAX|TIN ?NSDL)\b/', $n)) return ['kind' => 'tax', 'category' => preg_match('/\b(GST|GSTN|CBIC)\b/', $n) ? 'GST' : 'TDS or income tax', 'why' => 'Looks like a tax payment'] + $s;
    if ($in && preg_match('/\b(INTEREST|INT ?PD|CREDIT INT\w*|INT\.PD)\b/', $n)) return ['kind' => 'income', 'category' => 'Bank interest', 'who' => 'Bank', 'why' => 'Looks like interest', 'sure' => true] + $s;
    if ($in && preg_match('/\b(REFUND|REVERSAL|CASHBACK|REV)\b/', $n)) return ['kind' => 'income', 'category' => 'Refund or cashback', 'why' => 'Looks like a refund'] + $s;
    if (!$in) foreach (BANK_WORDS as $re => $cat) if (preg_match($re, $n)) return ['kind' => 'expense', 'category' => $cat, 'why' => 'From the name'] + $s;
    return $s;
}

/** The choices for each kind that needs one, for the page's pickers. */
function bank_refs(array $c): array
{
    $inv = function (array $rows, bool $due): array {
        $o = [];
        foreach ($rows as $r) if ($due ? $r['balance'] > 0.005 : $r['balance'] < -0.005) $o[] = ['i:' . $r['id'], invoice_label($r) . ' · ' . $r['party_name'] . ' · ' . money(abs($r['balance'])) . ($due ? ' due' : ' to refund')];
        return $o;
    };
    $ev = [];
    foreach ($c['events'] as $e) $ev[] = ['e:' . $e['id'], event_label($e)];
    $evGot = [];
    foreach ($c['events'] as $e) if ((float)$e['got'] > 0) $evGot[] = ['e:' . $e['id'], event_label($e) . ' · ' . money((float)$e['got']) . ' UPI and bank, ' . money((float)$e['matched']) . ' matched'];
    $m = [];
    foreach ($c['comm'] as $r) $m[] = ['m:' . $r['id'], invoice_label($r) . ' · ' . $r['party_name'] . ' · ' . money((float)$r['commission'])];
    return ['in' => ['inv' => array_merge($inv($c['sale'], true), $inv($c['purchase'], false)), 'tickets' => $evGot, 'voucher' => $ev, 'comm' => $m],
        'out' => ['inv' => array_merge($inv($c['purchase'], true), $inv($c['sale'], false))]];
}

/** What a recorded entry moved in the bank: + in, − out. 0 when it is gone or was cash. */
function bank_worth(string $t, int $id): float
{
    $sql = ['p' => "SELECT IF(i.kind = 'sale', 1, -1) * p.amount FROM erp_payments p JOIN erp_invoices i ON i.id = p.invoice_id WHERE p.id = ? AND p.mode <> 'Cash'",
        'x' => "SELECT -total FROM erp_expenses WHERE id = ? AND pay_mode <> 'Cash'", 'c' => "SELECT -amount FROM erp_cash WHERE id = ? AND kind IN ('to_bank', 'from_bank')",
        'v' => 'SELECT pay_upi + pay_bank FROM erp_vouchers WHERE id = ? AND cancelled = 0'][$t];
    return (float)q($sql, [$id])->fetchColumn();
}

/** Books one line. $f: kind, ref, cat, who, rate, qty, note. Returns '' when done, or what is wrong. */
function bank_book(int $id, array $f): string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $err = bank_book_inner($id, $f);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('erp bank: ' . $e->getMessage());
        return 'It couldn’t be saved. Try again.';
    }
    if ($err) $pdo->rollBack(); else $pdo->commit();
    return $err;
}

function bank_book_inner(int $id, array $f): string
{
    $l = q('SELECT * FROM erp_bank WHERE id = ? FOR UPDATE', [$id])->fetch();
    if (!$l || $l['kind'] !== '') return 'This line is already done.';
    $in = (float)$l['amount'] > 0;
    $amt = abs((float)$l['amount']);
    $on = $l['bdate'];
    $k = $f['kind'];
    if (!isset(bank_kinds($in)[$k])) return 'Choose what this line is.';
    $mode = bank_mode($l['narration']);
    $ref = mb_substr($l['ref'] !== '' ? $l['ref'] : $l['narration'], 0, 120);
    [$t, $rid] = array_pad(explode(':', $f['ref'], 2), 2, '');
    $rid = (int)$rid;
    $link = ''; $made = 0;
    $cat = $f['cat'];
    if ($k === 'have') {
        if (!preg_match('/^[pxcv]:\d+$/', $f['ref'])) return 'Choose which recorded entry it is, or pick another kind.';
        $area = ['x' => 'expenses', 'c' => 'cash', 'v' => 'vouchers'][$t] ?? (access_doc((int)q('SELECT invoice_id FROM erp_payments WHERE id = ?', [$rid])->fetchColumn()) ?: 'invoices');
        if (!can($area)) return 'You don’t have access to that entry.';
        if (q("SELECT COUNT(*) FROM erp_bank WHERE link = ?", [$f['ref']])->fetchColumn()) return 'Another line is already tied to that entry.';
        if (abs(bank_worth($t, $rid) - (float)$l['amount']) > 0.005) return 'That entry no longer matches this line’s amount.';
        if ($t === 'p') q("UPDATE erp_payments SET mode = ? WHERE id = ? AND mode = ''", [$mode, $rid]);
        if ($t === 'x') q("UPDATE erp_expenses SET pay_mode = ? WHERE id = ? AND pay_mode = ''", [$mode, $rid]);
        $link = $f['ref'];
    } elseif ($k === 'inv') {
        $inv = $t === 'i' ? invoice($rid) : null;
        if (!$inv || !in_array($inv['status'], ['issued', 'paid'], true)) return $in ? 'Choose the invoice.' : 'Choose the bill.';
        if (!can($inv['kind'] === 'sale' ? 'invoices' : 'bills', 'edit')) return 'You don’t have access to record payments on that one.';
        $natural = ($inv['kind'] === 'sale') === $in; // otherwise it is a refund
        if (!$natural && $inv['balance'] >= -0.005) return invoice_label($inv) . ' has nothing to refund.';
        if ($natural && $inv['balance'] <= 0.005) return invoice_label($inv) . ' is already paid in full.';
        if ($amt > abs($inv['balance']) + 0.005) return money($amt) . ' is more than the ' . money(abs($inv['balance'])) . ' left on ' . invoice_label($inv) . '. Split the line if it covers more than one.';
        q('INSERT INTO erp_payments (invoice_id, paid_on, amount, mode, reference, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [$rid, $on, $natural ? $amt : -$amt, $mode, $ref]);
        $link = 'p:' . db()->lastInsertId(); $made = 1;
        payment_status_refresh($rid);
    } elseif ($k === 'expense') {
        $v = ['exp_date' => $on, 'category' => $cat, 'payee' => $f['who'], 'gstin' => '', 'bill_no' => '', 'description' => $f['note'], 'amount' => $amt, 'gst' => 0.0,
            'gst_intra' => 1, 'itc' => 0, 'total' => $amt, 'pay_mode' => $mode];
        if ($e = expense_error($v)) return $e;
        $link = 'x:' . expense_save($v, 0, '_none'); $made = 1;
    } elseif ($k === 'cash') {
        // Before the opening cash date it is already part of the opening amount.
        if ($on >= cash_open()['date']) {
            q('INSERT INTO erp_cash (cdate, kind, amount, note, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())', [$on, $in ? 'to_bank' : 'from_bank', $in ? -$amt : $amt, 'From the bank statement']);
            $link = 'c:' . db()->lastInsertId(); $made = 1;
        }
    } elseif ($k === 'tickets') {
        if ($t !== 'e' || !event_get($rid)) return 'Choose the event.';
        $link = 'e:' . $rid;
    } elseif ($k === 'voucher') {
        if ($t !== 'e' || !event_get($rid)) return 'Choose the event, or pick “+ Add a new event” in the list.';
        $n = max(1, min(VOUCHER_MAX, (int)$f['qty']));
        $price = round($amt / $n, 2);
        if (abs($price * $n - $amt) > 0.004) return money($amt) . ' doesn’t divide evenly into ' . $n . ' vouchers.';
        $v = voucher_calc(['event_id' => $rid, 'vdate' => $on, 'issued_to' => $f['who'] !== '' ? mb_substr($f['who'], 0, 160) : 'Online Customer', 'phone' => '', 'ticket' => 'Entry ticket', 'sac' => setting('voucher_sac'),
            'price' => $price, 'gst_incl' => 1, 'gst_rate' => round(to_num($f['rate']), 2), 'pay_mode' => $mode === 'UPI' ? 'upi' : 'bank', 'cash_part' => 0, 'reference' => $ref, 'notes' => mb_substr($f['note'], 0, 255)]);
        $nums = voucher_series(voucher_next($on), $n);
        if ($e = voucher_error($v) ?: voucher_number_error($nums)) return $e;
        $link = 's:' . voucher_create($v, $nums); $made = 1;
    } elseif ($k === 'comm') {
        $b = $t === 'm' ? invoice($rid) : null;
        if (!$b || $b['commission_mode'] !== 'separate' || $b['commission_got']) return 'Choose the bill the commission is for. Set the commission on the bill first, as “Paid to you separately”.';
        if (abs((float)$b['commission'] - $amt) > 0.005) return 'The commission on ' . invoice_label($b) . ' is ' . money((float)$b['commission']) . ', not ' . money($amt) . '. Change it on the bill, or split the line.';
        q('UPDATE erp_invoices SET commission_got = ? WHERE id = ?', [$on, $rid]);
        $link = 'm:' . $rid; $made = 1;
    } elseif (in_array($k, ['income', 'own', 'tax'], true) && $cat === '') {
        return 'Choose what kind it is.';
    }
    q('UPDATE erp_bank SET kind = ?, link = ?, made = ?, category = ?, who = ?, note = ?, booked_at = NOW() WHERE id = ?',
        [$k, $link, $made, in_array($k, ['expense', 'income', 'own', 'tax'], true) ? mb_substr($cat, 0, 60) : '', $f['who'], $f['note'], $id]);
    return '';
}

/** Puts a line back to be checked. Anything the line itself made goes to the Bin. */
function bank_undo(int $id): string
{
    $l = bank_line($id);
    if (!$l || $l['kind'] === '') return 'That line is not done yet.';
    $rid = (int)substr($l['link'], 2);
    if ($l['made']) { // what the line made goes to the Bin, so it needs the right to delete it
        $t = $l['link'][0];
        $area = ['x' => 'expenses', 'c' => 'cash', 's' => 'vouchers', 'm' => 'bills'][$t] ?? (access_doc((int)q('SELECT invoice_id FROM erp_payments WHERE id = ?', [$rid])->fetchColumn()) ?: 'invoices|bills');
        if (!can($area, $t === 'm' ? 'edit' : 'delete')) return 'Undoing this line would delete what it made, and you don’t have access to do that. Ask the owner.';
    }
    if ($l['made']) switch ($l['link'][0]) {
        case 'p':
            $inv = q('SELECT invoice_id FROM erp_payments WHERE id = ?', [$rid])->fetchColumn();
            if ($inv) delete_payment((int)$inv, $rid);
            break;
        case 'x': delete_expense($rid); break;
        case 'c': delete_cash($rid); break;
        case 's': delete_vouchers(q('SELECT id FROM erp_vouchers WHERE set_id = ?', [$rid])->fetchAll(PDO::FETCH_COLUMN)); break;
        case 'm': q('UPDATE erp_invoices SET commission_got = NULL WHERE id = ?', [$rid]); break;
    }
    q("UPDATE erp_bank SET kind = '', link = '', made = 0, booked_at = NULL WHERE id = ?", [$id]);
    return '';
}

/** Splits a line in two, for one payment that covers two things. */
function bank_split(int $id, float $first): string
{
    $l = bank_line($id);
    if (!$l || $l['kind'] !== '') return 'Undo this line before splitting it.';
    $amt = abs((float)$l['amount']);
    $first = round($first, 2);
    if ($first <= 0 || $first >= $amt) return 'Type an amount below ' . money($amt) . ' for the first part.';
    $sign = (float)$l['amount'] > 0 ? 1 : -1;
    $pdo = db();
    $pdo->beginTransaction();
    q('INSERT INTO erp_bank (account, bdate, narration, ref, amount, balance, hash, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
        [$l['account'], $l['bdate'], $l['narration'], $l['ref'], $sign * round($amt - $first, 2), $l['balance'], sha1($l['hash'] . '|split|' . microtime())]);
    q('UPDATE erp_bank SET amount = ? WHERE id = ?', [$sign * $first, $id]);
    $pdo->commit();
    return '';
}

/** What a done line was, in words, with a link to its record. */
function bank_done(array $l): array
{
    $label = ((float)$l['amount'] > 0 ? BANK_IN : BANK_OUT)[$l['kind']] ?? '';
    if ($l['kind'] === 'skip') $label = 'Ignored';
    $rid = (int)substr($l['link'], 2);
    $detail = $l['kind'] === 'cash' ? 'Before your opening cash date, so it isn’t in the cash book' : $l['category']; $href = '';
    switch ($l['link'] !== '' ? $l['link'][0] : '') {
        case 'p':
            $r = q("SELECT i.* FROM erp_payments p JOIN erp_invoices i ON i.id = p.invoice_id WHERE p.id = ?", [$rid])->fetch();
            if ($r) { $detail = invoice_label($r) . ', ' . $r['bill_name']; $href = url('invoice', ['id' => $r['id']]); }
            break;
        case 'x':
            $r = expense($rid);
            if ($r) { $detail = expense_label($r) . ', ' . $r['category']; $href = url('expense_edit', ['id' => $rid]); }
            break;
        case 'c': $detail = 'Cash book'; $href = url('cash', ['id' => $rid]) . '#entry'; break;
        case 'v': $r = voucher($rid); if ($r) { $detail = 'Voucher ' . $r['number']; $href = url('voucher_edit', ['id' => $rid]); } break;
        case 's':
            $r = q('SELECT COUNT(*) n, MIN(number) a, MIN(event_id) e FROM erp_vouchers WHERE set_id = ?', [$rid])->fetch();
            $detail = 'Voucher ' . $r['a'] . ($r['n'] > 1 ? ' and ' . ($r['n'] - 1) . ' more' : ''); $href = url('vouchers', ['event' => $r['e'], 'set' => $rid]);
            break;
        case 'e': $r = event_get($rid); if ($r) { $detail = event_label($r); $href = url('vouchers', ['event' => $rid]); } break;
        case 'm': $r = q('SELECT * FROM erp_invoices WHERE id = ?', [$rid])->fetch(); if ($r) { $detail = invoice_label($r); $href = url('invoice', ['id' => $rid]); } break;
    }
    return [$label, trim($detail, ', '), $href];
}

/** Interest and other income taken straight from the statement. */
function bank_income(string $a, string $b): float
{
    return (float)q("SELECT COALESCE(SUM(amount), 0) FROM erp_bank WHERE kind = 'income' AND bdate BETWEEN ? AND ?", [$a, $b])->fetchColumn();
}

/** The last balance printed on each account's statement. */
function bank_balances(): array
{
    $o = [];
    foreach (q('SELECT account, bdate, balance FROM erp_bank WHERE balance IS NOT NULL ORDER BY bdate, id')->fetchAll() as $r) $o[mb_strtolower($r['account'])] = $r;
    return array_values($o);
}
