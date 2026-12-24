<?php
declare(strict_types=1);

// ---------- Seasons: April to March, written 2026/27 ----------
function season_of(string $d): string { $y = (int)substr($d, 0, 4) - ((int)substr($d, 5, 2) < 4 ? 1 : 0); return $y . '/' . str_pad((string)(($y + 1) % 100), 2, '0', STR_PAD_LEFT); }
function season(): string { $s = $_SESSION['season'] ?? ''; return in_array($s, season_list(), true) ? $s : season_of(date('Y-m-d')); }
function season_list(): array { $y = (int)substr(season_of(date('Y-m-d')), 0, 4); $o = []; for ($i = $y - 2; $i <= $y + 2; $i++) $o[] = season_of($i . '-06-01'); return $o; }
function season_days(string $s): array { $y = (int)substr($s, 0, 4); return [$y . '-04-01', ($y + 1) . '-03-31']; }
function season_events(?string $s = null): array { return rows('events', 'date BETWEEN ? AND ?', season_days($s ?? season()), 'date, time'); }

// ---------- Contracts, rights and their deliveries ----------
function signed_contracts(?string $s = null): array { return rows('contracts', "status = 'Signed' AND season = ?", [$s ?? season()]); }

/** Every delivery with its right, for a season. */
function season_deliveries(?string $s = null, string $more = '1', array $a = []): array
{
    [$x, $y] = season_days($s ?? season());
    return q("SELECT d.*, r.category, r.freq, r.asset_id, r.contract_id, r.clause, r.clause_text FROM {deliveries} d LEFT JOIN {rights} r ON r.id = d.right_id WHERE d.gone IS NULL AND d.due BETWEEN ? AND ? AND ($more) ORDER BY d.due, d.id", array_merge([$x, $y], $a))->fetchAll();
}
function is_late(array $d): bool { return $d['status'] !== 'Done' && $d['due'] < date('Y-m-d'); }
function delivery_state(array $d): string { return $d['status'] === 'Done' ? 'Done' : (is_late($d) ? 'Late' : ($d['approval'] === 'Waiting' ? 'Waiting for approval' : ($d['approval'] === 'Changes' ? 'Changes asked' : 'To do'))); }

/** Makes the scheduled deliveries for a right that has none yet. */
function schedule_right(int $id): int
{
    $r = one('rights', $id); $c = $r ? one('contracts', (int)$r['contract_id']) : null;
    if (!$c || (int)val('SELECT COUNT(*) FROM {deliveries} WHERE right_id = ?', [$id])) return 0;
    $asset = one('assets', (int)$r['asset_id']); $when = []; $max = (int)$r['times'];
    if ($r['freq'] === 'event') {
        foreach (rows('events', 'date BETWEEN ? AND ?', [$c['start_on'], $c['end_on']], 'date') as $e) if (!$asset || $asset['event_type'] === '' || $asset['event_type'] === $e['type']) $when[] = [$e['date'], (int)$e['id'], $e['name']];
    } elseif ($r['freq'] === 'month') {
        for ($t = strtotime(substr($c['start_on'], 0, 7) . '-01'); $t <= strtotime($c['end_on']); $t = strtotime('+1 month', $t)) if (($d = date('Y-m-20', $t)) >= $c['start_on'] && $d <= $c['end_on']) $when[] = [$d, null, date('F Y', $t)];
    } else $when[] = [min(date('Y-m-d', strtotime($c['start_on'] . ' +30 days')), $c['end_on']), null, ''];
    if ($max > 0) $when = array_slice($when, 0, $max);
    foreach ($when as [$due, $ev, $label]) put('deliveries', ['title' => $r['name'] . ($label !== '' ? ' · ' . $label : ''), 'due' => $due, 'qty' => max(1, (int)$r['qty']), 'owner_id' => $r['owner_id'], 'event_id' => $ev, 'right_id' => $id, 'partner_id' => $c['partner_id'], 'status' => 'To do', 'approval' => $r['approval'] ? 'Needed' : '', 'demo' => $r['demo']]);
    put('rights', ['times' => count($when)], $id);
    return count($when);
}

/** Signed: the season plan is made, the deal is won. */
function sign_contract(int $id, string $signer, string $title = '', string $img = '', string $log = ''): int
{
    $c = one('contracts', $id); $n = 0;
    if (!$c || $c['status'] === 'Signed') return 0;
    put('contracts', ['status' => 'Signed', 'signer' => $signer, 'signer_title' => $title, 'signed_at' => date('Y-m-d H:i:s'), 'sign_img' => $img, 'sign_log' => $log], $id);
    foreach (rows('rights', 'contract_id = ?', [$id]) as $r) $n += schedule_right((int)$r['id']);
    if ($c['deal_id']) put('deals', ['stage' => 'Won', 'stage_at' => date('Y-m-d')], (int)$c['deal_id']);
    $p = one('partners', (int)$c['partner_id']);
    if ($p && $p['status'] !== 'Active') put('partners', ['status' => 'Active'] + ($p['since'] ? [] : ['since' => date('Y-m-d')]) + ($p['tier'] === 'Prospect' ? ['tier' => 'Official'] : []), (int)$p['id']);
    note((int)$c['partner_id'], 'contract', 'Contract signed: ' . $c['title'], $signer);
    return $n;
}

/** What the season can hold of each asset, what is sold, held in open proposals, and free. */
function asset_stats(?string $s = null): array
{
    $s = $s ?? season(); $o = []; $ev = season_events($s);
    $sold = q("SELECT r.asset_id, SUM(d.qty) n FROM {deliveries} d JOIN {rights} r ON r.id = d.right_id JOIN {contracts} c ON c.id = r.contract_id WHERE d.gone IS NULL AND r.gone IS NULL AND c.gone IS NULL AND c.status = 'Signed' AND c.season = ? GROUP BY r.asset_id", [$s])->fetchAll(PDO::FETCH_KEY_PAIR);
    $worth = q("SELECT r.asset_id, SUM(r.value) n FROM {rights} r JOIN {contracts} c ON c.id = r.contract_id WHERE r.gone IS NULL AND c.gone IS NULL AND c.status = 'Signed' AND c.season = ? GROUP BY r.asset_id", [$s])->fetchAll(PDO::FETCH_KEY_PAIR);
    $held = q("SELECT l.asset_id, SUM(l.qty * l.times) n FROM {deal_lines} l JOIN {deals} d ON d.id = l.deal_id WHERE l.gone IS NULL AND d.gone IS NULL AND d.stage IN ('Proposal', 'Negotiation') AND d.season = ? GROUP BY l.asset_id", [$s])->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (rows('assets', '1', [], 'category, name') as $a) {
        $times = $a['unit'] === 'month' ? 12 : ($a['unit'] === 'season' ? 1 : count(array_filter($ev, function ($e) use ($a) { return $a['event_type'] === '' || $a['event_type'] === $e['type']; })));
        $cap = (int)$a['capacity'] * $times; $id = (int)$a['id']; $sd = (int)($sold[$id] ?? 0); $hd = (int)($held[$id] ?? 0);
        $o[$id] = $a + ['times' => $times, 'total' => $cap, 'sold' => $sd, 'held' => $hd, 'free' => $cap - $sd - $hd, 'worth' => (float)($worth[$id] ?? 0), 'left_worth' => max(0, $cap - $sd) * (float)$a['price']];
    }
    return $o;
}
/** Sold per event (or month) for one asset, to show where it is oversold. */
function asset_days(array $a, ?string $s = null): array
{
    $s = $s ?? season(); $o = [];
    if ($a['unit'] === 'event') foreach (season_events($s) as $e) { if ($a['event_type'] === '' || $a['event_type'] === $e['type']) $o['e' . $e['id']] = ['name' => $e['name'], 'date' => $e['date'], 'n' => 0, 'who' => []]; }
    elseif ($a['unit'] === 'month') for ($i = 0; $i < 12; $i++) { $m = date('Y-m', strtotime(season_days($s)[0] . " +$i months")); $o[$m] = ['name' => date('F Y', strtotime($m . '-01')), 'date' => $m . '-01', 'n' => 0, 'who' => []]; }
    else $o['s'] = ['name' => 'Season ' . $s, 'date' => season_days($s)[0], 'n' => 0, 'who' => []];
    foreach (season_deliveries($s, 'r.asset_id = ?', [$a['id']]) as $d) {
        $k = $a['unit'] === 'event' ? 'e' . $d['event_id'] : ($a['unit'] === 'month' ? substr($d['due'], 0, 7) : 's');
        if (isset($o[$k])) { $o[$k]['n'] += (int)$d['qty']; $o[$k]['who'][] = name_of('partners', $d['partner_id']); }
    }
    return $o;
}

// ---------- Deals ----------
function deal_lines(int $id): array { return rows('deal_lines', 'deal_id = ?', [$id]); }
function deal_value(array $d): float { $t = 0; foreach (deal_lines((int)$d['id']) as $l) $t += (float)$l['price'] * (int)$l['qty'] * max(1, (int)$l['times']); return max(0, $t - (float)$d['discount']); }
function deal_values(): array { return q('SELECT d.id, GREATEST(0, COALESCE(SUM(l.price * l.qty * GREATEST(1, l.times)), 0) - COALESCE(d.discount, 0)) v FROM {deals} d LEFT JOIN {deal_lines} l ON l.deal_id = d.id AND l.gone IS NULL WHERE d.gone IS NULL GROUP BY d.id, d.discount')->fetchAll(PDO::FETCH_KEY_PAIR); }

// ---------- Invoices ----------
function invoice_sums(?int $partner = null): array
{
    $o = []; $paid = q('SELECT invoice_id, SUM(amount) FROM {payments} WHERE gone IS NULL GROUP BY invoice_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (rows('invoices', $partner ? 'partner_id = ?' : '1', $partner ? [$partner] : [], 'date DESC, id DESC') as $i) {
        $gst = round((float)$i['amount'] * (float)$i['gst'] / 100, 2); $all = (float)$i['amount'] + $gst; $p = (float)($paid[$i['id']] ?? 0); $left = round($all - $p, 2);
        $st = $i['status'] === 'Draft' ? 'Draft' : ($left <= 0.01 ? 'Paid' : ($i['due'] < date('Y-m-d') ? 'Overdue' : ($p > 0 ? 'Part paid' : 'Sent')));
        $o[(int)$i['id']] = $i + ['tax' => $gst, 'total' => $all, 'paid' => $p, 'left' => $i['status'] === 'Draft' ? 0.0 : max(0, $left), 'state' => $st];
    }
    return $o;
}
function next_invoice_no(string $date): string
{
    $s = season_of($date); $pre = 'SP/' . $s . '/'; $n = 0;
    foreach (q('SELECT no FROM {invoices} WHERE no LIKE ?', [$pre . '%'])->fetchAll(PDO::FETCH_COLUMN) as $x) $n = max($n, (int)substr($x, strlen($pre)));
    return $pre . str_pad((string)($n + 1), 3, '0', STR_PAD_LEFT);
}

// ---------- How each partnership is going ----------
/** partner id => progress and a health score out of 100, with the reasons. */
function partner_health(?string $s = null): array
{
    static $memo = [];
    $s = $s ?? season();
    if (isset($memo[$s])) return $memo[$s];
    $o = []; $today = date('Y-m-d');
    foreach (rows('partners', '1', [], 'name') as $p) $o[(int)$p['id']] = ['all' => 0, 'done' => 0, 'late' => 0, 'due' => 0, 'proof' => 0, 'value' => 0.0, 'ends' => null, 'contract' => 0, 'owed' => 0.0, 'seats' => 0, 'named' => 0, 'why' => [], 'score' => null] + ['p' => $p];
    $proved = array_flip(q("SELECT DISTINCT ref_id FROM {files} WHERE kind = 'proof' AND gone IS NULL")->fetchAll(PDO::FETCH_COLUMN));
    foreach (season_deliveries($s) as $d) { $i = (int)$d['partner_id']; if (!isset($o[$i])) continue; $o[$i]['all']++; if ($d['due'] <= $today) $o[$i]['due']++; if ($d['status'] === 'Done') { $o[$i]['done']++; if (isset($proved[$d['id']])) $o[$i]['proof']++; } elseif (is_late($d)) $o[$i]['late']++; }
    foreach (signed_contracts($s) as $c) { $i = (int)$c['partner_id']; if (!isset($o[$i])) continue; $o[$i]['value'] += (float)$c['value']; if ($c['end_on'] > (string)$o[$i]['ends']) { $o[$i]['ends'] = $c['end_on']; $o[$i]['contract'] = (int)$c['id']; } }
    foreach (invoice_sums() as $v) if (isset($o[(int)$v['partner_id']]) && $v['state'] === 'Overdue') $o[(int)$v['partner_id']]['owed'] += $v['left'];
    [$a, $b] = season_days($s);
    foreach (q('SELECT a.partner_id, SUM(a.seats) s, SUM((SELECT COUNT(*) FROM {guests} g WHERE g.partner_id = a.partner_id AND g.event_id = a.event_id AND g.gone IS NULL AND g.status <> ?)) g FROM {allocations} a JOIN {events} e ON e.id = a.event_id WHERE a.gone IS NULL AND e.gone IS NULL AND e.date BETWEEN ? AND ? GROUP BY a.partner_id', ['Declined', $a, min($b, $today)]) as $x) if (isset($o[(int)$x['partner_id']])) { $o[(int)$x['partner_id']]['seats'] = (int)$x['s']; $o[(int)$x['partner_id']]['named'] = (int)$x['g']; }
    foreach ($o as &$x) {
        if (!$x['contract']) continue;
        $sc = 100;
        if ($x['late']) { $sc -= min(40, $x['late'] * 8); $x['why'][] = n_of($x['late'], 'late delivery', 'late deliveries'); }
        if ($x['done'] && $x['proof'] / $x['done'] < 0.8) { $sc -= 12; $x['why'][] = 'Proof missing on ' . n_of($x['done'] - $x['proof'], 'delivery', 'deliveries'); }
        if ($x['seats'] && $x['named'] / $x['seats'] < 0.6) { $sc -= 14; $x['why'][] = 'Used ' . $x['named'] . ' of ' . $x['seats'] . ' seats'; }
        $t = $x['p']['touched'];
        if (!$t || $t < date('Y-m-d', strtotime('-42 days'))) { $sc -= 14; $x['why'][] = 'Not contacted for six weeks'; }
        if ($x['owed'] > 0) { $sc -= 10; $x['why'][] = 'Payment overdue'; }
        if (!$x['p']['portal_seen']) { $sc -= 6; $x['why'][] = 'Never opened their page'; }
        $x['score'] = max(0, $sc);
    }
    unset($x);
    return $memo[$s] = $o;
}
function health_chip(?int $n): string { return $n === null ? '<span class="muted">—</span>' : '<span class="health ' . ($n >= 75 ? 'good' : ($n >= 50 ? 'mid' : 'bad')) . '"><b>' . $n . '</b> ' . ($n >= 75 ? 'Good' : ($n >= 50 ? 'Watch' : 'At risk')) . '</span>'; }

/** What needs someone, most urgent first: [level, text, link, button]. */
function alerts(): array
{
    $o = []; $today = date('Y-m-d'); $H = partner_health();
    foreach (asset_stats() as $a) {
        $over = array_values(array_filter(asset_days($a), function ($x) use ($a, $today) { return $x['n'] > (int)$a['capacity'] && $x['date'] >= $today; }));
        if ($over) $o[] = [1, $a['name'] . ' is oversold for ' . $over[0]['name'] . ': ' . $over[0]['n'] . ' sold, ' . $a['capacity'] . ' available' . (count($over) > 1 ? ' (and ' . (count($over) - 1) . ' more ' . ($a['unit'] === 'month' ? 'months' : 'events') . ')' : ''), u('asset', ['id' => $a['id']]), 'See who'];
    }
    foreach ($H as $id => $x) if ($x['late']) $o[] = [2, $x['p']['name'] . ' has ' . n_of($x['late'], 'late delivery', 'late deliveries'), u('partner', ['id' => $id, 'v' => 'deliveries']), 'Open'];
    foreach (q("SELECT * FROM {deliveries} WHERE gone IS NULL AND approval = 'Changes' AND status <> 'Done'") as $d) $o[] = [2, name_of('partners', $d['partner_id']) . ' asked for changes: ' . $d['title'], u('delivery', ['id' => $d['id']]), 'Open'];
    foreach (rows('orders', "status = 'Requested'") as $r) $o[] = [2, name_of('partners', $r['partner_id']) . ' wants ' . $r['qty'] . ' × ' . $r['name'] . ' for ' . name_of('events', $r['event_id']), u('event', ['id' => $r['event_id'], 'v' => 'orders']), 'Confirm'];
    foreach (rows('orders', "status = 'Basket' AND made < ?", [date('Y-m-d H:i:s', time() - 7200)]) as $r) if ((by_id('events')[(int)$r['event_id']]['date'] ?? '') >= $today) $o[] = [3, name_of('partners', $r['partner_id']) . ' left ' . $r['qty'] . ' × ' . $r['name'] . ' in the basket', u('partner', ['id' => $r['partner_id'], 'v' => 'activity']), 'Follow up'];
    foreach (renewals() as $r) if ($r['days'] <= 90 && $r['days'] >= 0 && in_array($r['c']['renewal'], ['', 'Not started'], true)) $o[] = [$r['days'] <= 30 ? 1 : 3, $r['p']['name'] . ' ends in ' . n_of($r['days'], 'day') . ' and the renewal has not started', u('renewals'), 'Plan it'];
    foreach (rows('events', 'date BETWEEN ? AND ?', [$today, date('Y-m-d', strtotime('+10 days'))], 'date') as $e) { [$s, $n] = seat_count((int)$e['id']); if ($s && $n < $s) $o[] = [3, ($s - $n) . ' of ' . $s . ' hospitality seats have no guest name yet for ' . $e['name'], u('event', ['id' => $e['id'], 'v' => 'guests']), 'Chase']; }
    foreach (invoice_sums() as $i) if ($i['state'] === 'Overdue') $o[] = [2, name_of('partners', $i['partner_id']) . ' owes ' . money($i['left']) . ' on ' . $i['no'] . ', due ' . ago($i['due']), u('invoice', ['id' => $i['id']]), 'Remind'];
    foreach ($H as $id => $x) if ($x['contract'] && in_array('Not contacted for six weeks', $x['why'], true)) $o[] = [4, 'Nobody has spoken to ' . $x['p']['name'] . ' for six weeks', u('partner', ['id' => $id]), 'Open'];
    usort($o, function ($a, $b) { return $a[0] <=> $b[0]; });
    return $o;
}
function seat_count(int $event): array { return [(int)val('SELECT COALESCE(SUM(seats), 0) FROM {allocations} WHERE event_id = ? AND gone IS NULL', [$event]), (int)val("SELECT COUNT(*) FROM {guests} WHERE event_id = ? AND gone IS NULL AND status <> 'Declined'", [$event])]; }

/** Signed contracts by the day they end: only the newest one of each sponsor. */
function renewals(): array
{
    $last = [];
    foreach (rows('contracts', "status = 'Signed'", [], 'end_on') as $c) $last[(int)$c['partner_id']] = $c;
    $o = [];
    foreach ($last as $pid => $c) { $p = one('partners', $pid); if (!$p || $p['status'] === 'Past') continue; $o[] = ['c' => $c, 'p' => $p, 'days' => (int)round((strtotime($c['end_on']) - strtotime(date('Y-m-d'))) / 86400)]; }
    usort($o, function ($a, $b) { return $a['days'] <=> $b['days']; });
    return $o;
}
function guests_close(array $e): int { return strtotime($e['date'] . ' ' . ($e['time'] ?: '18:00')) - 3600 * (int)($e['cutoff'] !== null ? $e['cutoff'] : 24); }

/** Saves an uploaded PDF, JPG or PNG. Returns [error, row]. */
function save_upload(string $key, string $kind, int $ref, int $partner, string $noteText = ''): array
{
    $f = $_FILES[$key] ?? null;
    if (!is_array($f) || is_array($f['error'] ?? null) || $f['error'] === UPLOAD_ERR_NO_FILE) return ['', null];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8388608) return ['That file is larger than 8 MB or didn’t arrive in full. Try a smaller one.', null];
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? '';
    if ($ext === '') return ['Use a PDF, JPG or PNG file.', null];
    if (!is_dir(SPO_FILES)) @mkdir(SPO_FILES, 0700, true);
    $path = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], SPO_FILES . '/' . $path)) return ['The file couldn’t be saved. Try again.', null];
    @chmod(SPO_FILES . '/' . $path, 0600);
    $r = ['kind' => $kind, 'ref_id' => $ref, 'partner_id' => $partner ?: null, 'name' => clean(basename((string)$f['name']), 160) ?: 'File.' . $ext, 'mime' => $mime, 'path' => $path, 'note' => clean($noteText, 200), 'by_id' => me()['id'] ?? null];
    return ['', ['id' => put('files', $r)] + $r];
}
function send_file(array $f): void
{
    $full = SPO_FILES . '/' . basename($f['path']);
    if (!is_file($full)) { http_response_code(404); plain('That file is not here', 'It may have been a dummy file, or it was removed.'); return; }
    header('Content-Type: ' . $f['mime']);
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['name']) . '"');
    readfile($full);
}
function files_of(string $kind, int $ref): array { return rows('files', 'kind = ? AND ref_id = ?', [$kind, $ref]); }

/** The contract wording made from a deal, from the template in Settings. */
const CONTRACT_TEMPLATE = "SPONSORSHIP AGREEMENT\n\nThis agreement is between {company} (\"the Organiser\") and {sponsor} (\"the Sponsor\").\n\n1. Term\nFrom {start} to {end}.\n\n2. Fee\nThe Sponsor pays {value} plus GST, in the instalments shown on the invoices.\n\n3. What the Sponsor receives\n{rights}\n\n4. Artwork\nThe Sponsor sends artwork at least 10 days before it is needed. Where a right needs approval, the Organiser shows the Sponsor the artwork before it is used.\n\n5. Proof and reporting\nThe Organiser records proof of each delivery and shares it on the Sponsor’s private page. A season report is shared within 30 days of the end date.\n\n6. If something can’t be delivered\nIf an event is cancelled or moved, the Organiser offers a right of equal value within the term.\n\n7. Ending the agreement\nEither side may end this agreement with {notice} days’ written notice. Fees for rights already delivered stay payable.\n\n8. Law\nThis agreement follows the laws of India.";
function contract_text(array $c, array $rights): string
{
    $n = 0; $list = implode("\n", array_map(function ($r) use (&$n) { $n++; return '3.' . $n . ' ' . max(1, (int)$r['qty']) . ' × ' . $r['name'] . ', ' . mb_strtolower(FREQS[$r['freq']] ?? 'one time') . ((int)$r['times'] > 1 ? ' (' . (int)$r['times'] . ' in all)' : '') . '.'; }, $rights));
    return strtr(setting('template', CONTRACT_TEMPLATE), ['{company}' => setting('company', 'Your company'), '{sponsor}' => name_of('partners', $c['partner_id']), '{start}' => day($c['start_on']), '{end}' => day($c['end_on']), '{value}' => str_replace('₹', 'Rs. ', money((float)$c['value'], true)), '{rights}' => $list, '{notice}' => (string)($c['notice'] ?: 30)]);
}
function wa(string $phone, string $text): string { return 'https://wa.me/' . preg_replace('/\D/', '', $phone) . '?text=' . rawurlencode($text); }
