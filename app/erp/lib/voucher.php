<?php
/*
 * Event vouchers: a receipt for each ticket sold at an event (watch parties, trivia nights…), with no invoice.
 * Every voucher is its own row with its own number. Vouchers made together share a set_id.
 * Each one counts as a sale, with its GST, on its own date.
 */

const VOUCHER_GST_RATES = ['0', '5', '12', '18', '28', '40'];
const VOUCHER_MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'cash_bank' => 'Split: cash + bank', 'cash_upi' => 'Split: cash + UPI'];
const VOUCHER_TO = ['Cash Customer', 'Customer', 'Walk-in Guest', 'Online Customer'];
const VOUCHER_MAX = 500;
const VOUCHER_BLANK = ['id' => 0, 'set_id' => 0, 'number' => '', 'event_id' => 0, 'vdate' => '', 'issued_to' => 'Cash Customer', 'phone' => '', 'ticket' => 'Entry ticket', 'sac' => '',
    'price' => 0, 'gst_incl' => 1, 'gst_rate' => 5, 'pay_mode' => 'cash', 'cash_part' => 0, 'reference' => '', 'notes' => '', 'cancelled' => 0];
const EVENT_BLANK = ['id' => 0, 'name' => '', 'event_date' => '', 'venue' => '', 'state_code' => '', 'notes' => ''];

function real_date(string $d): bool
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

// ---------- events ----------

function event_get(int $id): ?array
{
    return q('SELECT * FROM erp_events WHERE id = ?', [$id])->fetch() ?: null;
}

function event_label(array $e): string
{
    return $e['name'] . ($e['venue'] !== '' ? ', ' . $e['venue'] : '') . ' (' . nice_date($e['event_date']) . ')';
}

function event_from_post(string $pre = ''): array
{
    return ['name' => post($pre . 'name', 160), 'event_date' => post($pre . 'event_date', 10), 'venue' => post($pre . 'venue', 160),
        'state_code' => post($pre . 'state_code', 2), 'notes' => post($pre . 'notes', 500)];
}

function event_error(array $e): string
{
    if ($e['name'] === '') return 'Type the event’s name.';
    if (!real_date($e['event_date'])) return 'Add the event’s date.';
    if (!isset(GST_STATES[$e['state_code']])) return 'Choose the state the event is in.';
    return '';
}

function event_save(array $e, int $id): int
{
    if (!$id) {
        q('INSERT INTO erp_events (' . implode(', ', array_keys($e)) . ', created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', array_values($e));
        return (int)db()->lastInsertId();
    }
    $old = event_get($id);
    q('UPDATE erp_events SET ' . implode(' = ?, ', array_keys($e)) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($e), [$id]));
    // The state decides CGST + SGST or IGST, so the event's vouchers follow it.
    if ($old && $old['state_code'] !== $e['state_code']) {
        foreach (q('SELECT * FROM erp_vouchers WHERE event_id = ?', [$id])->fetchAll() as $v) voucher_update((int)$v['id'], voucher_calc($v));
    }
    return $id;
}

/** Events, newest first, with what their vouchers add up to. */
function event_rows(): array
{
    return q("SELECT e.*, COUNT(v.id) n, COALESCE(SUM(v.taxable),0) taxable, COALESCE(SUM(v.cgst+v.sgst+v.igst),0) tax, COALESCE(SUM(v.total),0) total,
                COALESCE(SUM(v.pay_cash),0) cash, COALESCE(SUM(v.pay_upi),0) upi, COALESCE(SUM(v.pay_bank),0) bank
              FROM erp_events e LEFT JOIN erp_vouchers v ON v.event_id = e.id AND v.cancelled = 0 GROUP BY e.id ORDER BY e.event_date DESC, e.id DESC")->fetchAll();
}

/** The event picker's options. Each carries its last voucher's price, GST and ticket, to fill the form in. */
function event_options(int $sel): string
{
    $last = [];
    foreach (q('SELECT v.* FROM erp_vouchers v JOIN (SELECT MAX(id) id FROM erp_vouchers GROUP BY event_id) x ON x.id = v.id')->fetchAll() as $v) $last[(int)$v['event_id']] = $v;
    $o = '<option value="">Choose…</option>' . (can('vouchers', 'add') ? '<option value="new"' . ($sel === -1 ? ' selected' : '') . '>+ New event…</option>' : '');
    foreach (q('SELECT * FROM erp_events ORDER BY event_date DESC, id DESC')->fetchAll() as $e) {
        $l = $last[(int)$e['id']] ?? null;
        $o .= '<option value="' . (int)$e['id'] . '"' . ((int)$e['id'] === $sel ? ' selected' : '')
            . ($l ? ' data-price="' . h(plain_num($l['price'])) . '" data-incl="' . (int)$l['gst_incl'] . '" data-rate="' . h(plain_num($l['gst_rate'])) . '" data-ticket="' . h($l['ticket']) . '" data-sac="' . h($l['sac']) . '"' : '')
            . '>' . h(event_label($e)) . '</option>';
    }
    return $o;
}

// ---------- vouchers ----------

function voucher(int $id): ?array
{
    return q('SELECT v.*, e.name event_name, e.event_date, e.venue, e.state_code FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id WHERE v.id = ?', [$id])->fetch() ?: null;
}

/** Works out the GST and how the money came in. Inside the state CGST and SGST are always equal. */
function voucher_calc(array $v): array
{
    $ev = event_get((int)$v['event_id']);
    $intra = !$ev || $ev['state_code'] === setting('biz_state', '18');
    $price = round((float)$v['price'], 2);
    $r = (float)$v['gst_rate'];
    $tax = $v['gst_incl'] ? $price * $r / (100 + $r) : $price * $r / 100;
    $v['cgst'] = $v['sgst'] = $intra ? round($tax / 2, 2) : 0.0;
    $v['igst'] = $intra ? 0.0 : round($tax, 2);
    $tax = round($v['cgst'] + $v['sgst'] + $v['igst'], 2);
    $v['taxable'] = $v['gst_incl'] ? round($price - $tax, 2) : $price;
    $v['total'] = $v['gst_incl'] ? $price : round($price + $tax, 2);
    $m = $v['pay_mode'];
    $split = $m === 'cash_bank' || $m === 'cash_upi';
    $v['cash_part'] = $split ? round((float)$v['cash_part'], 2) : 0.0;
    $v['pay_cash'] = $m === 'cash' ? $v['total'] : $v['cash_part'];
    $rest = round($v['total'] - $v['pay_cash'], 2);
    $v['pay_upi'] = $m === 'upi' || $m === 'cash_upi' ? $rest : 0.0;
    $v['pay_bank'] = $m === 'bank' || $m === 'cash_bank' ? $rest : 0.0;
    return $v;
}

function voucher_from_post(): array
{
    $rate = post('gst_rate', 10);
    $mode = post('pay_mode', 12);
    $incl = post('gst_kind', 5) !== 'excl';
    return ['event_id' => (int)post('event_id', 10), 'vdate' => post('vdate', 10), 'issued_to' => post('issued_to', 160) ?: 'Cash Customer', 'phone' => post('phone', 30),
        'ticket' => post('ticket', 160), 'sac' => preg_replace('/[^0-9]/', '', post('sac', 10)), 'price' => round(to_num(post('price', 20)), 2), 'gst_incl' => $incl ? 1 : 0,
        'gst_rate' => round(to_num($rate === 'other' ? post('gst_other', 10) : $rate), 2), 'pay_mode' => isset(VOUCHER_MODES[$mode]) ? $mode : 'cash',
        'cash_part' => round(to_num(post('cash_part', 20)), 2), 'reference' => post('reference', 120), 'notes' => post('notes', 255)];
}

/** Check a worked-out voucher. The event itself is checked separately. */
function voucher_error(array $v): string
{
    if (!real_date($v['vdate'])) return 'Add the voucher’s date.';
    if ($v['price'] <= 0) return 'Type the price of one voucher.';
    if ($v['gst_rate'] < 0 || $v['gst_rate'] > 100) return 'The GST rate must be between 0% and 100%.';
    if (in_array($v['pay_mode'], ['cash_bank', 'cash_upi'], true) && ($v['cash_part'] <= 0 || $v['cash_part'] >= $v['total'])) {
        return 'For a split, type how much of each voucher’s ' . money((float)$v['total']) . ' was cash: more than ₹0 and less than the full amount.';
    }
    return '';
}

function voucher_format(): string
{
    $f = trim(setting('voucher_format', 'RV/{FY}/{N}'));
    return strpos($f, '{N}') === false ? $f . '{N}' : $f;
}

/** The next free number in your own voucher sequence for that date's financial year. */
function voucher_next(string $date): string
{
    $fy = fy_of($date);
    [$a, $b] = explode('{N}', str_replace('{FY}', '20' . substr($fy, 0, 2) . substr($fy, 3, 2), voucher_format()), 2);
    $max = 0;
    $like = addcslashes($a, '%_\\') . '%' . addcslashes($b, '%_\\');
    foreach (q('SELECT number FROM erp_vouchers WHERE number LIKE ?', [$like])->fetchAll(PDO::FETCH_COLUMN) as $n) {
        $mid = substr($n, strlen($a), strlen($n) - strlen($a) - strlen($b));
        if (ctype_digit($mid) && strlen($mid) < 10) $max = max($max, (int)$mid);
    }
    return $a . sprintf('%04d', $max + 1) . $b;
}

/** $n numbers in a row from the first one: the last group of digits counts up. [] when it has no digits to count. */
function voucher_series(string $first, int $n): array
{
    if ($n === 1) return [$first];
    if (!preg_match('/^(.*?)(\d{1,9})(\D*)$/u', $first, $m)) return [];
    $out = [];
    for ($i = 0; $i < $n; $i++) $out[] = $m[1] . str_pad((string)((int)$m[2] + $i), strlen($m[2]), '0', STR_PAD_LEFT) . $m[3];
    return $out;
}

function voucher_number_error(array $numbers, int $except = 0): string
{
    if (!$numbers) return 'To make several, the first number must have digits in it, like RV/202627/0001.';
    foreach ($numbers as $x) if ($x === '' || mb_strlen($x) > 40) return 'Type the voucher number (up to 40 characters).';
    $used = q('SELECT number FROM erp_vouchers WHERE id <> ? AND number IN (' . implode(', ', array_fill(0, count($numbers), '?')) . ') ORDER BY id LIMIT 3', array_merge([$except], $numbers))->fetchAll(PDO::FETCH_COLUMN);
    return $used ? 'Already used: ' . implode(', ', $used) . '. Change the first number.' : '';
}

const VOUCHER_COLS = ['event_id', 'vdate', 'issued_to', 'phone', 'ticket', 'sac', 'price', 'gst_incl', 'gst_rate', 'taxable', 'cgst', 'sgst', 'igst', 'total',
    'pay_mode', 'cash_part', 'pay_cash', 'pay_upi', 'pay_bank', 'reference', 'notes'];

/** Makes one voucher for each number. Returns the set's id. Call inside a transaction. */
function voucher_create(array $v, array $numbers): int
{
    $vals = [];
    foreach (VOUCHER_COLS as $c) $vals[] = $v[$c];
    $st = db()->prepare('INSERT INTO erp_vouchers (number, set_id, ' . implode(', ', VOUCHER_COLS) . ', created_at, updated_at) VALUES (?, ?, ' . implode(', ', array_fill(0, count(VOUCHER_COLS), '?')) . ', NOW(), NOW())');
    $set = 0;
    foreach ($numbers as $x) {
        $st->execute(array_merge([$x, $set], $vals));
        if (!$set) {
            $set = (int)db()->lastInsertId();
            q('UPDATE erp_vouchers SET set_id = id WHERE id = ?', [$set]);
        }
    }
    return $set;
}

function voucher_update(int $id, array $v, ?string $number = null): void
{
    $vals = [];
    foreach (VOUCHER_COLS as $c) $vals[] = $v[$c];
    q('UPDATE erp_vouchers SET ' . implode(' = ?, ', VOUCHER_COLS) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge($vals, [$id]));
    if ($number !== null) q('UPDATE erp_vouchers SET number = ? WHERE id = ?', [$number, $id]);
}

/** Copies what changed on one voucher to the others in its set. Their own numbers and other details stay. */
function voucher_apply_to_set(array $old, array $new): int
{
    $money = ['price', 'gst_incl', 'gst_rate', 'pay_mode', 'cash_part'];
    $diff = [];
    foreach (['event_id', 'vdate', 'issued_to', 'phone', 'ticket', 'sac', 'reference', 'notes'] as $k) if ((string)$old[$k] !== (string)$new[$k]) $diff[$k] = $new[$k];
    foreach ($money as $k) {
        if (is_numeric($new[$k]) ? abs((float)$old[$k] - (float)$new[$k]) > 0.001 : $old[$k] !== $new[$k]) {
            foreach ($money as $x) $diff[$x] = $new[$x];
            break;
        }
    }
    if (!$diff) return 0;
    $rows = q('SELECT * FROM erp_vouchers WHERE set_id = ? AND id <> ? AND cancelled = 0', [$old['set_id'], $old['id']])->fetchAll();
    foreach ($rows as $r) voucher_update((int)$r['id'], voucher_calc($diff + $r));
    return count($rows);
}

/** Filter for the list, totals and downloads: [sql, values]. */
function voucher_where(string $a, string $b, int $event = 0, string $find = '', string $mode = ''): array
{
    $w = ['v.vdate BETWEEN ? AND ?']; $x = [$a, $b];
    if ($event) { $w[] = 'v.event_id = ?'; $x[] = $event; }
    if ($find !== '') {
        $w[] = '(v.number LIKE ? OR v.issued_to LIKE ? OR v.phone LIKE ? OR v.reference LIKE ?)';
        for ($i = 0; $i < 4; $i++) $x[] = '%' . addcslashes($find, '%_\\') . '%';
    }
    if (in_array($mode, ['cash', 'upi', 'bank'], true)) $w[] = 'v.pay_' . $mode . ' > 0 AND v.cancelled = 0';
    if ($mode === 'cancelled') $w[] = 'v.cancelled = 1';
    return [implode(' AND ', $w), $x];
}

/** Totals by date, event and GST rate, cancelled ones left out: the lines an accountant enters. */
function voucher_groups(array $where, bool $byDay = true): array
{
    $key = $byDay ? 'v.vdate, e.id, e.name, e.venue, e.state_code, v.gst_rate, v.sac' : 'e.state_code, v.gst_rate';
    return q("SELECT $key, COUNT(*) n, SUM(v.taxable) taxable, SUM(v.cgst) cgst, SUM(v.sgst) sgst, SUM(v.igst) igst, SUM(v.total) total,
                SUM(v.pay_cash) cash, SUM(v.pay_upi) upi, SUM(v.pay_bank) bank, MIN(v.id) first_id, MAX(v.id) last_id
              FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id WHERE {$where[0]} AND v.cancelled = 0 GROUP BY $key ORDER BY $key", $where[1])->fetchAll();
}

function voucher_sum(array $groups): array
{
    $t = ['n' => 0, 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'total' => 0.0, 'cash' => 0.0, 'upi' => 0.0, 'bank' => 0.0];
    foreach ($groups as $g) foreach ($t as $k => $_) $t[$k] += $k === 'n' ? (int)$g[$k] : (float)$g[$k];
    $t['tax'] = $t['cgst'] + $t['sgst'] + $t['igst'];
    return $t;
}

/** "Cash", or "Cash ₹500.00 + UPI ₹1,000.00" */
function voucher_paid(array $v): string
{
    if (!in_array($v['pay_mode'], ['cash_bank', 'cash_upi'], true)) return VOUCHER_MODES[$v['pay_mode']] ?? '';
    return 'Cash ' . money((float)$v['pay_cash']) . ' + ' . ($v['pay_mode'] === 'cash_upi' ? 'UPI ' . money((float)$v['pay_upi']) : 'Bank ' . money((float)$v['pay_bank']));
}

/** Moves vouchers to the Bin as one entry. */
function delete_vouchers(array $ids): int
{
    $rows = voucher_pick($ids);
    if (!$rows) return 0;
    $n = count($rows);
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('voucher', $n === 1 ? $rows[0]['number'] : $rows[0]['number'] . ' to ' . $rows[$n - 1]['number'] . ' (' . $n . ' vouchers)',
        $rows[0]['event_name'] . ' · ' . money(array_sum(array_map(function ($r) { return (float)$r['total']; }, $rows))), ['vouchers' => $rows]);
    foreach ($rows as $r) q('DELETE FROM erp_vouchers WHERE id = ?', [$r['id']]);
    $pdo->commit();
    return $n;
}

function voucher_pick(array $ids): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_scalar'))))), 0, 2000);
    if (!$ids) return [];
    return q('SELECT v.*, e.name event_name, e.event_date, e.venue, e.state_code FROM erp_vouchers v JOIN erp_events e ON e.id = v.event_id WHERE v.id IN (' . implode(',', $ids) . ') ORDER BY v.id')->fetchAll();
}

function voucher_restore(array $d): string
{
    $rows = $d['vouchers'] ?? [];
    foreach ($rows as $r) if (!event_get((int)$r['event_id'])) return 'The event “' . $r['event_name'] . '” is not in the ERP. Restore that first.';
    if ($e = voucher_number_error(array_map(function ($r) { return (string)$r['number']; }, $rows))) return $e;
    foreach ($rows as $r) bin_insert('erp_vouchers', $r);
    return '';
}

/** One printed voucher. */
function voucher_slip(array $v): string
{
    $row = function (string $l, float $n, bool $b = false): string { return '<div' . ($b ? ' class="tot"' : '') . '><span>' . h($l) . '</span><span>' . money($n) . '</span></div>'; };
    $r = (float)$v['gst_rate'];
    $sig = CIRCULR_PRIVATE . '/signature.img';
    return '<article class="slip' . ($v['cancelled'] ? ' off' : '') . '">' . ($v['cancelled'] ? '<div class="void" aria-hidden="true">CANCELLED</div>' : '')
        . '<header><div><b class="biz">' . h(mb_strtoupper(setting('biz_name', 'Circulr Entertainment'))) . '</b>' . (setting('biz_gstin') !== '' ? '<div>GSTIN: ' . h(setting('biz_gstin')) . '</div>' : '')
        . (setting('biz_phone') !== '' ? '<div>' . h(setting('biz_phone')) . '</div>' : '') . '</div><img src="/img/circulr-wordmark.png" alt="Circulr"></header>'
        . '<div class="bar"><span>Date: <b>' . h(nice_date($v['vdate'])) . '</b></span><b class="ti">' . h(mb_strtoupper(setting('voucher_title', 'Voucher receipt'))) . '</b><span>No: <b>' . h($v['number']) . '</b></span></div>'
        . '<div class="cols"><dl><dt>Received from</dt><dd>' . h($v['issued_to']) . ($v['phone'] !== '' ? ' · ' . h($v['phone']) : '') . '</dd>'
        . '<dt>For</dt><dd>' . h($v['ticket'] !== '' ? $v['ticket'] : 'Entry') . '</dd><dt>Event</dt><dd>' . h($v['event_name']) . '<br>' . h(trim($v['venue'] . ' · ' . nice_date($v['event_date']), ' ·')) . '</dd>'
        . '<dt>Paid by</dt><dd>' . h(voucher_paid($v)) . ($v['reference'] !== '' ? ' · ' . h($v['reference']) : '') . '</dd>'
        . ($v['sac'] !== '' ? '<dt>SAC</dt><dd>' . h($v['sac']) . '</dd>' : '') . ($v['notes'] !== '' ? '<dt>Note</dt><dd>' . h($v['notes']) . '</dd>' : '') . '</dl>'
        . '<div class="sums">' . ($r > 0 ? $row('Amount before GST', (float)$v['taxable'])
            . ((float)$v['igst'] > 0 ? $row('IGST @' . plain_num($r) . '%', (float)$v['igst']) : $row('CGST @' . plain_num($r / 2) . '%', (float)$v['cgst']) . $row('SGST @' . plain_num($r / 2) . '%', (float)$v['sgst'])) : '')
        . $row('Total received', (float)$v['total'], true) . '</div></div>'
        . '<div class="words">' . h(amount_in_words((float)$v['total'])) . '</div>'
        . '<footer><span>' . h(setting('voucher_footer', 'This is a computer generated receipt.')) . '</span>'
        . (is_file($sig) ? '<span class="sg"><img src="' . h(url('signature', ['v' => (string)filemtime($sig)])) . '" alt="Signature">Authorized Signatory</span>' : '') . '</footer></article>';
}
