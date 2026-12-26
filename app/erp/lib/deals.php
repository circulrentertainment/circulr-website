<?php
/*
 * Deals: one list from the first contact to the money received. Website bookings and Outreach replies
 * come in by themselves. A deal has one or more artists, each with the client's fee and the artist's fee.
 * Its invoices, bills and expenses point back at it (deal_id), so its profit uses the real figures.
 * Deals marked owner_only (every one that came from Outreach) are never shown to anyone but the owner.
 */

const DEAL_STAGES = ['Enquiry', 'Quoted', 'Confirmed', 'Done', 'Paid', 'Lost'];
const DEAL_TYPES = ['show' => 'Show or event', 'brand' => 'Brand campaign', 'other' => 'Something else'];
const DEAL_CHECKS = ['Script approved', 'Reel posted', 'Link sent to the brand', 'Results sent to the brand'];
const DEAL_BLANK = ['id' => 0, 'title' => '', 'type' => 'show', 'stage' => 'Enquiry', 'party_id' => null, 'org' => '', 'contact' => '', 'email' => '', 'phone' => '', 'event_date' => null, 'end_date' => null,
    'hold' => 0, 'city' => '', 'venue' => '', 'other_cost' => 0, 'notes' => '', 'checklist' => null, 'post_link' => '', 'results' => null, 'owner_only' => 0, 'booking_id' => null, 'contact_id' => null, 'artists' => []];

/** SQL that hides the owner's own deals from everyone else. */
function deal_visible(string $t = 'd'): string
{
    return erp_user() ? ' AND ' . $t . '.owner_only = 0' : '';
}

function deal(int $id): ?array
{
    $d = q('SELECT d.*, p.name party_name FROM erp_deals d LEFT JOIN erp_parties p ON p.id = d.party_id WHERE d.id = ?' . deal_visible(), [$id])->fetch();
    if (!$d) return null;
    $d['artists'] = q('SELECT * FROM erp_deal_artists WHERE deal_id = ? ORDER BY id', [$id])->fetchAll();
    return deal_sums($d);
}

function deal_sums(array $d): array
{
    $d['client_fee'] = round(array_sum(array_map('floatval', array_column($d['artists'], 'client_fee'))), 2);
    $d['artist_fee'] = round(array_sum(array_map('floatval', array_column($d['artists'], 'artist_fee'))), 2);
    $d['margin'] = round($d['client_fee'] - $d['artist_fee'] - (float)$d['other_cost'], 2);
    $d['client'] = (string)($d['party_name'] ?? '') !== '' ? $d['party_name'] : ($d['org'] !== '' ? $d['org'] : $d['contact']);
    return $d;
}

/** Deals with their artists and sums. $where uses d. and values in $args. */
function deal_rows(string $where = '1 = 1', array $args = [], string $order = 'd.event_date IS NULL, d.event_date DESC, d.id DESC'): array
{
    $rows = [];
    foreach (q('SELECT d.*, p.name party_name FROM erp_deals d LEFT JOIN erp_parties p ON p.id = d.party_id WHERE ' . $where . deal_visible() . ' ORDER BY ' . $order . ' LIMIT 3000', $args)->fetchAll() as $d) $rows[(int)$d['id']] = $d + ['artists' => []];
    if ($rows) foreach (q('SELECT * FROM erp_deal_artists WHERE deal_id IN (' . implode(',', array_keys($rows)) . ') ORDER BY id')->fetchAll() as $a) $rows[(int)$a['deal_id']]['artists'][] = $a;
    return array_map('deal_sums', $rows);
}

function deal_names(array $d): string
{
    return implode(', ', array_column($d['artists'], 'name'));
}

/** What a deal is called: its own title, or "Artist for Client". */
function deal_label(array $d): string
{
    if ((string)$d['title'] !== '') return $d['title'];
    $n = deal_names($d);
    $c = $d['client'] ?? '';
    return $n !== '' && $c !== '' ? $n . ' for ' . $c : ($n !== '' ? $n : ($c !== '' ? $c : 'Deal #' . $d['id']));
}

function deal_dates(array $d): string
{
    if (!$d['event_date']) return 'No date yet';
    return nice_date($d['event_date']) . ($d['end_date'] && $d['end_date'] > $d['event_date'] ? ' to ' . nice_date($d['end_date']) : '');
}

function deal_chip(string $stage): string
{
    return '<span class="chip s-' . (['Enquiry' => 'draft', 'Quoted' => 'issued', 'Confirmed' => 'info', 'Done' => 'part', 'Paid' => 'paid', 'Lost' => 'cancelled'][$stage] ?? 'draft') . '">' . h($stage) . '</span>';
}

/** The Deals, Calendar and Quotes pages share these tabs. */
function deal_tabs(string $on): string
{
    $o = '<nav class="filters" aria-label="Deals">';
    foreach (['deals' => 'All deals', 'calendar' => 'Artist calendar', 'quotes' => 'Quotes'] as $r => $l) $o .= '<a class="pill' . ($r === $on ? ' on" aria-current="page' : '') . '" href="' . h(url($r)) . '">' . $l . '</a>';
    return $o . '</nav>';
}

function deal_options(int $sel, string $none = 'Not linked to a deal'): string
{
    $o = '<option value="0">' . h($none) . '</option>';
    $seen = !$sel;
    foreach (deal_rows("d.stage <> 'Lost' OR d.id = ?", [$sel], 'd.id DESC') as $d) {
        $seen = $seen || (int)$d['id'] === $sel;
        $o .= '<option value="' . (int)$d['id'] . '"' . ((int)$d['id'] === $sel ? ' selected' : '') . '>' . h(deal_label($d) . ($d['event_date'] ? ' · ' . nice_date($d['event_date']) : '')) . '</option>';
    }
    return $o . ($seen ? '' : '<option value="' . $sel . '" selected>Keep the deal it is linked to</option>');
}

/** One picker for "which deal or ticketed event is this for": values d:12, e:3 or ''. */
function job_options(?int $deal, ?int $event): string
{
    $o = '<option value="">Not linked</option>';
    $x = '';
    foreach (deal_rows("d.stage <> 'Lost' OR d.id = ?", [(int)$deal], 'd.id DESC') as $d) $x .= '<option value="d:' . (int)$d['id'] . '"' . ((int)$d['id'] === $deal ? ' selected' : '') . '>' . h(deal_label($d) . ($d['event_date'] ? ' · ' . nice_date($d['event_date']) : '')) . '</option>';
    if ($x !== '') $o .= '<optgroup label="Deals">' . $x . '</optgroup>';
    $x = '';
    foreach (q('SELECT * FROM erp_events ORDER BY event_date DESC, id DESC')->fetchAll() as $e) $x .= '<option value="e:' . (int)$e['id'] . '"' . ((int)$e['id'] === $event ? ' selected' : '') . '>' . h(event_label($e)) . '</option>';
    if ($x !== '') $o .= '<optgroup label="Ticketed events">' . $x . '</optgroup>';
    if (($deal || $event) && strpos($o, ' selected') === false) $o .= '<option value="' . ($deal ? 'd:' . $deal : 'e:' . $event) . '" selected>Keep what it is linked to</option>';
    return $o;
}

/** Reads job_options() back: [deal id or null, event id or null]. */
function job_from_post(string $field = 'job'): array
{
    if (!preg_match('/^([de]):(\d+)$/', post($field, 20), $m)) return [null, null];
    $ok = q('SELECT COUNT(*) FROM ' . ($m[1] === 'd' ? 'erp_deals' : 'erp_events') . ' WHERE id = ?', [(int)$m[2]])->fetchColumn();
    return !$ok ? [null, null] : ($m[1] === 'd' ? [(int)$m[2], null] : [null, (int)$m[2]]);
}

// ---------- saving ----------

function deal_from_post(array $was): array
{
    $date = function (string $k) { $x = post($k, 10); return real_date($x) ? $x : null; };
    $d = ['title' => post('title', 200), 'type' => isset(DEAL_TYPES[$_POST['type'] ?? '']) ? $_POST['type'] : 'show', 'stage' => in_array($_POST['stage'] ?? '', DEAL_STAGES, true) ? $_POST['stage'] : 'Enquiry',
        'party_id' => (int)post('party_id', 10) ?: null, 'org' => post('org', 200), 'contact' => post('contact', 160), 'email' => post('email', 190), 'phone' => post('phone', 40),
        'event_date' => $date('event_date'), 'end_date' => $date('end_date'), 'hold' => empty($_POST['hold']) ? 0 : 1, 'city' => post('city', 120), 'venue' => post('venue', 200),
        'other_cost' => max(0, round(to_num($_POST['other_cost'] ?? 0), 2)), 'notes' => post('notes', 4000),
        'owner_only' => erp_user() ? (int)$was['owner_only'] : (empty($_POST['owner_only']) ? 0 : 1)];
    if ($d['end_date'] && (!$d['event_date'] || $d['end_date'] <= $d['event_date'])) $d['end_date'] = $d['event_date'] && $d['end_date'] < $d['event_date'] ? $d['end_date'] : null;
    $A = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
    $prod = [];
    foreach (products(false) as $p) $prod[(int)$p['id']] = $p['name'];
    $d['artists'] = [];
    foreach ((array)($A['product_id'] ?? []) as $i => $pid) {
        $pid = is_scalar($pid) ? (int)$pid : 0;
        $name = isset($prod[$pid]) ? $prod[$pid] : clean_text($A['name'][$i] ?? '', 160);
        $row = ['product_id' => isset($prod[$pid]) ? $pid : null, 'name' => $name, 'work' => clean_text($A['work'][$i] ?? '', 200), 'client_fee' => max(0, round(to_num($A['client_fee'][$i] ?? 0), 2)), 'artist_fee' => max(0, round(to_num($A['artist_fee'][$i] ?? 0), 2))];
        if ($name === '' && $row['client_fee'] == 0 && $row['artist_fee'] == 0) continue;
        if (count($d['artists']) < 40) $d['artists'][] = $row;
    }
    return $d;
}

function deal_error(array $d): string
{
    if (!$d['artists'] && $d['title'] === '' && !$d['party_id'] && $d['org'] === '' && $d['contact'] === '') return 'Add at least an artist, a client or a name for the deal.';
    foreach ($d['artists'] as $a) if ($a['name'] === '') return 'Choose or type the artist for each fee.';
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) return 'That email doesn’t look right.';
    if ($d['end_date'] && $d['event_date'] && $d['end_date'] < $d['event_date']) return 'The last day is before the first day.';
    if ($d['hold'] && !$d['event_date']) return 'Add the date to hold.';
    if ($d['party_id'] && !party($d['party_id'])) return 'Choose the client again.';
    return '';
}

function deal_save(array $d, int $id = 0): int
{
    $artists = $d['artists'];
    $cols = array_intersect_key($d, array_flip(['title', 'type', 'stage', 'party_id', 'org', 'contact', 'email', 'phone', 'event_date', 'end_date', 'hold', 'city', 'venue', 'other_cost', 'notes', 'owner_only', 'booking_id', 'contact_id', 'checklist']));
    if ($id) {
        $old = (string)q('SELECT stage FROM erp_deals WHERE id = ?', [$id])->fetchColumn();
        q('UPDATE erp_deals SET ' . implode(' = ?, ', array_keys($cols)) . ' = ?, updated_at = NOW()' . (isset($cols['stage']) && $cols['stage'] !== $old ? ', stage_at = NOW()' : '') . ' WHERE id = ?', array_merge(array_values($cols), [$id]));
        q('DELETE FROM erp_deal_artists WHERE deal_id = ?', [$id]);
    } else {
        $cols += ['notes' => ''];
        q('INSERT INTO erp_deals (' . implode(', ', array_keys($cols)) . ', created_at, updated_at, stage_at) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', NOW(), NOW(), NOW())', array_values($cols));
        $id = (int)db()->lastInsertId();
    }
    foreach ($artists as $a) q('INSERT INTO erp_deal_artists (deal_id, product_id, name, work, client_fee, artist_fee) VALUES (?, ?, ?, ?, ?, ?)', [$id, $a['product_id'], $a['name'], $a['work'] ?? '', $a['client_fee'], $a['artist_fee']]);
    deal_tell_booking($id);
    return $id;
}

/** Moves a deal to a stage. $forward: never moves it back, and leaves a lost one alone. */
function deal_stage(int $id, string $stage, bool $forward = false): void
{
    $now = (string)q('SELECT stage FROM erp_deals WHERE id = ?', [$id])->fetchColumn();
    if ($now === '' || $now === $stage) return;
    if ($forward && ($now === 'Lost' || array_search($stage, DEAL_STAGES, true) < array_search($now, DEAL_STAGES, true))) return;
    q('UPDATE erp_deals SET stage = ?, stage_at = NOW(), updated_at = NOW() WHERE id = ?', [$stage, $id]);
    deal_tell_booking($id);
}

/** The website booking a deal came from follows its stage. */
function deal_tell_booking(int $id): void
{
    $d = q('SELECT stage, booking_id FROM erp_deals WHERE id = ?', [$id])->fetch();
    $st = $d ? (['Quoted' => 'Quoted', 'Confirmed' => 'Confirmed', 'Done' => 'Confirmed', 'Paid' => 'Closed', 'Lost' => 'Closed'][$d['stage']] ?? '') : '';
    if ($d && $d['booking_id'] && $st !== '') q('UPDATE bookings SET status = ? WHERE id = ?', [$st, $d['booking_id']]);
}

/** What a deal's sales invoices add up to: how many are issued, and what is still due on them. */
function deal_money(int $id): array
{
    $m = ['issued' => 0, 'draft' => 0, 'billed' => 0.0, 'got' => 0.0, 'due' => 0.0];
    foreach (invoice_rows('sale', "i.deal_id = ? AND i.status <> 'cancelled'", [$id], 200) as $r) {
        if ($r['status'] === 'draft') { $m['draft']++; continue; }
        $m['issued']++;
        $m['billed'] += (float)$r['total'];
        $m['got'] += $r['paid'];
        $m['due'] += max(0, $r['balance']);
    }
    return $m;
}

// ---------- coming in by themselves ----------

/** The first and last date in a booking's date text, as [from, to]. */
function deal_read_dates(string $s): array
{
    preg_match_all('/\d{4}-\d{2}-\d{2}/', $s, $m);
    $ok = array_values(array_filter($m[0], 'real_date'));
    sort($ok);
    return $ok ? [$ok[0], count($ok) > 1 && end($ok) > $ok[0] ? end($ok) : null] : [null, null];
}

/** "Artist A, Artist B" as deal rows, matched to the catalogue. */
function deal_read_artists(string $s): array
{
    $out = [];
    $whole = q('SELECT id, name, client_fee, artist_fee FROM erp_products WHERE name = ?', [trim($s)])->fetch();
    foreach ($whole ? [$s] : explode(',', $s) as $n) {
        $n = clean_text($n, 160);
        if ($n === '') continue;
        $p = $whole ?: q('SELECT id, name, client_fee, artist_fee FROM erp_products WHERE name = ?', [$n])->fetch();
        $out[] = ['product_id' => $p ? (int)$p['id'] : null, 'name' => $p ? $p['name'] : $n, 'client_fee' => (float)($p['client_fee'] ?? 0), 'artist_fee' => (float)($p['artist_fee'] ?? 0)];
    }
    return array_slice($out, 0, 40);
}

/** Makes a deal of every new website booking and every brand's reply, and closes the ones that are paid. */
function deal_sync(): void
{
    $pdo = db();
    foreach (q('SELECT * FROM bookings WHERE deal_made = 0 ORDER BY id LIMIT 200')->fetchAll() as $b) {
        $pdo->beginTransaction();
        if (!q('UPDATE bookings SET deal_made = 1 WHERE id = ? AND deal_made = 0', [$b['id']])->rowCount()) { $pdo->rollBack(); continue; }
        [$from, $to] = deal_read_dates((string)$b['event_date']);
        $party = $b['email'] !== '' ? q("SELECT id FROM erp_parties WHERE email = ? AND kind IN ('client','both') LIMIT 1", [$b['email']])->fetchColumn() : false;
        $brand = stripos($b['request'], 'brand') !== false || stripos($b['request'], 'content') !== false || stripos($b['request'], 'collab') !== false;
        $note = array_filter(['Website booking: ' . $b['request'], $b['what'], !$from && $b['event_date'] ? 'Date: ' . $b['event_date'] : '', $b['flexible'] === 'Yes' ? 'Dates are flexible' : '', $b['audience'] ? 'Audience: ' . $b['audience'] : '', $b['budget'] ? 'Budget: ' . $b['budget'] : '', (string)$b['extra'], (string)$b['details']], 'strlen');
        deal_save(['title' => '', 'type' => $brand ? 'brand' : 'show', 'stage' => in_array($b['status'], ['Quoted', 'Confirmed'], true) ? $b['status'] : 'Enquiry', 'party_id' => $party ? (int)$party : null, 'org' => $b['org'], 'contact' => $b['name'],
            'email' => $b['email'], 'phone' => $b['phone'], 'event_date' => $from, 'end_date' => $to, 'city' => mb_substr($b['city'], 0, 120), 'notes' => mb_substr(implode("\n", $note), 0, 4000), 'booking_id' => (int)$b['id'], 'artists' => deal_read_artists((string)$b['artist'])]);
        $pdo->commit();
    }
    foreach (q('SELECT id, artist_name, brands, first_name, email FROM outreach_contacts WHERE deal_made = 0 AND test = 0 AND reply_at IS NOT NULL ORDER BY id LIMIT 200')->fetchAll() as $c) {
        $pdo->beginTransaction();
        if (!q('UPDATE outreach_contacts SET deal_made = 1 WHERE id = ? AND deal_made = 0', [$c['id']])->rowCount()) { $pdo->rollBack(); continue; }
        deal_save(['title' => '', 'type' => 'brand', 'stage' => 'Enquiry', 'org' => mb_substr($c['brands'], 0, 200), 'contact' => $c['first_name'], 'email' => $c['email'], 'notes' => 'They replied to an Outreach email.',
            'owner_only' => 1, 'contact_id' => (int)$c['id'], 'artists' => deal_read_artists($c['artist_name'])]);
        $pdo->commit();
    }
    // Done and every invoice paid: Paid. A payment taken off again: back to Done.
    $sum = "SELECT deal_id, SUM(status = 'paid') paid, SUM(status = 'issued') due, SUM(status = 'draft') drafts FROM erp_invoices WHERE kind = 'sale' AND deal_id IS NOT NULL AND status <> 'cancelled' GROUP BY deal_id";
    foreach (q("SELECT d.id, d.stage FROM erp_deals d JOIN ($sum) s ON s.deal_id = d.id WHERE (d.stage = 'Done' AND s.paid > 0 AND s.due + s.drafts = 0) OR (d.stage = 'Paid' AND s.due > 0)")->fetchAll() as $r) deal_stage((int)$r['id'], $r['stage'] === 'Done' ? 'Paid' : 'Done');
}

// ---------- the artist calendar ----------

/** How a deal shows on the calendar: booked, hold, ask (only an enquiry) or post (a campaign's date). */
function deal_busy(array $d): string
{
    if ($d['stage'] === 'Lost') return '';
    if ($d['type'] === 'brand') return 'post';
    if (in_array($d['stage'], ['Confirmed', 'Done', 'Paid'], true)) return 'booked';
    return (int)$d['hold'] ? 'hold' : 'ask';
}

const BUSY_LABELS = ['booked' => 'Booked', 'hold' => 'On hold', 'ask' => 'Enquiry', 'post' => 'Campaign', 'away' => 'Not available'];

/**
 * Everything on the calendar between two dates: [state, artist, product_id, from, to, title, deal id].
 * The owner's own deals are there for everyone, so nobody books over them, but without their details.
 */
function calendar_items(string $a, string $b): array
{
    $out = [];
    $rows = q("SELECT d.id, d.title, d.type, d.stage, d.hold, d.org, d.contact, d.city, d.venue, d.owner_only, d.event_date, COALESCE(d.end_date, d.event_date) last_day, p.name party_name, x.name artist, x.product_id
               FROM erp_deals d JOIN erp_deal_artists x ON x.deal_id = d.id LEFT JOIN erp_parties p ON p.id = d.party_id
               WHERE d.stage <> 'Lost' AND d.event_date IS NOT NULL AND d.event_date <= ? AND COALESCE(d.end_date, d.event_date) >= ? ORDER BY d.event_date, x.name", [$b, $a])->fetchAll();
    foreach ($rows as $r) {
        $mine = !erp_user() || !(int)$r['owner_only'];
        $who = (string)$r['party_name'] !== '' ? $r['party_name'] : ($r['org'] !== '' ? $r['org'] : $r['contact']);
        $out[] = ['state' => deal_busy($r), 'artist' => $r['artist'], 'product_id' => (int)$r['product_id'], 'from' => $r['event_date'], 'to' => $r['last_day'], 'deal' => $mine ? (int)$r['id'] : 0,
            'title' => $mine ? implode(' · ', array_filter([$r['title'] !== '' ? $r['title'] : $who, $r['city']], 'strlen')) : 'Private: ask the owner'];
    }
    foreach (q('SELECT b.*, p.name artist FROM erp_blocks b JOIN erp_products p ON p.id = b.product_id WHERE b.date_from <= ? AND b.date_to >= ? ORDER BY b.date_from', [$b, $a])->fetchAll() as $r) {
        $out[] = ['state' => 'away', 'artist' => $r['artist'], 'product_id' => (int)$r['product_id'], 'from' => $r['date_from'], 'to' => $r['date_to'], 'deal' => 0, 'block' => (int)$r['id'], 'title' => $r['reason'] !== '' ? $r['reason'] : 'Not available'];
    }
    return $out;
}

/** Other bookings, holds and blocked dates that fall on this deal's days for the same artists. */
function deal_clashes(array $d, int $id = 0): array
{
    if (!$d['event_date'] || deal_busy($d) === 'post' || deal_busy($d) === '') return [];
    $out = [];
    foreach (calendar_items($d['event_date'], $d['end_date'] ?: $d['event_date']) as $x) {
        if (!in_array($x['state'], ['booked', 'hold', 'away'], true)) continue;
        foreach ($d['artists'] as $a) {
            $same = $a['product_id'] && $x['product_id'] ? (int)$a['product_id'] === $x['product_id'] : name_key($a['name']) === name_key($x['artist']);
            if (!$same) continue;
            $out[] = $x;
        }
    }
    if ($id) $out = array_filter($out, function ($x) use ($id) { return $x['deal'] !== $id; });
    return array_values($out);
}

function clash_line(array $x): string
{
    return $x['artist'] . ' is ' . ['booked' => 'already booked', 'hold' => 'on hold', 'away' => 'not available'][$x['state']] . ' on ' . nice_date($x['from']) . ($x['to'] > $x['from'] ? ' to ' . nice_date($x['to']) : '') . ' (' . $x['title'] . ')';
}

// ---------- brand campaigns ----------

/** The campaign's steps: [[what, date done or '']]. */
function deal_checks(array $d): array
{
    $j = json_decode((string)$d['checklist'], true);
    if (!is_array($j)) return array_map(function ($t) { return [$t, '']; }, DEAL_CHECKS);
    $out = [];
    foreach ($j as $x) if (is_array($x) && is_string($x[0] ?? null)) $out[] = [$x[0], is_string($x[1] ?? null) && real_date($x[1]) ? $x[1] : ''];
    return $out;
}

function deal_checks_done(array $d): array
{
    $c = deal_checks($d);
    return [count(array_filter($c, function ($x) { return $x[1] !== ''; })), count($c)];
}

// ---------- the Bin ----------

function deal_bin(int $id): void
{
    $d = deal($id);
    if (!$d) return;
    $row = q('SELECT * FROM erp_deals WHERE id = ?', [$id])->fetch();
    $contracts = q('SELECT * FROM erp_contracts WHERE deal_id = ?', [$id])->fetchAll();
    $links = [];
    foreach (['erp_invoices', 'erp_expenses', 'erp_quotes'] as $t) $links[$t] = q('SELECT id FROM ' . $t . ' WHERE deal_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $files = [];
    foreach ($contracts as $c) if (($f = contract_file($c)) !== '') $files['contract-' . $c['id']] = $f;
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('deal', deal_label($d), $d['stage'] . ' · ' . deal_dates($d), ['deal' => $row, 'artists' => q('SELECT * FROM erp_deal_artists WHERE deal_id = ?', [$id])->fetchAll(), 'contracts' => $contracts, 'links' => $links], $files);
    foreach (array_keys($links) as $t) q('UPDATE ' . $t . ' SET deal_id = NULL WHERE deal_id = ?', [$id]);
    q('DELETE FROM erp_contracts WHERE deal_id = ?', [$id]);
    q('DELETE FROM erp_deal_artists WHERE deal_id = ?', [$id]);
    q('DELETE FROM erp_deals WHERE id = ?', [$id]);
    $pdo->commit();
}

/** Puts a deal, quote, contract, blocked date or TDS certificate back. Inside bin_restore()'s transaction. Returns why not, or ''. */
function deal_unbin(string $kind, array $d, array $files): string
{
    if ($kind === 'deal') {
        $old = (int)$d['deal']['id'];
        $id = bin_insert('erp_deals', $d['deal']);
        foreach ($d['artists'] as $a) { $a['deal_id'] = $id; bin_insert('erp_deal_artists', $a); }
        foreach ($d['contracts'] as $c) { $c['deal_id'] = $id; contract_unbin($c, $files['contract-' . $c['id']] ?? ''); }
        foreach ($d['links'] as $t => $ids) if (in_array($t, ['erp_invoices', 'erp_expenses', 'erp_quotes'], true)) foreach ($ids as $x) q('UPDATE ' . $t . ' SET deal_id = ? WHERE id = ? AND deal_id IS NULL', [$id, $x]);
        return '';
    }
    if ($kind === 'contract') {
        if (!empty($d['contract']['invoice_id'])) {
            if (!q('SELECT COUNT(*) FROM erp_invoices WHERE id = ?', [$d['contract']['invoice_id']])->fetchColumn()) return 'Its invoice is not in the ERP. Restore the invoice first.';
        } elseif (!q('SELECT COUNT(*) FROM erp_deals WHERE id = ?', [$d['contract']['deal_id']])->fetchColumn()) return 'Its deal is not in the ERP. Restore the deal first.';
        contract_unbin($d['contract'], $files['doc'] ?? '');
        return '';
    }
    if ($kind === 'quote') {
        $x = $d['quote'];
        if (q('SELECT COUNT(*) FROM erp_quotes WHERE number = ?', [$x['number']])->fetchColumn()) [$x['number'], $x['seq']] = quote_next($x['fy']);
        if ($x['deal_id'] && !q('SELECT COUNT(*) FROM erp_deals WHERE id = ?', [$x['deal_id']])->fetchColumn()) $x['deal_id'] = null;
        bin_insert('erp_quotes', $x);
        return '';
    }
    if ($kind === 'tdscert') {
        $c = $d['cert'];
        if (q('SELECT COUNT(*) FROM erp_tds_certs WHERE side = ? AND party_id = ? AND quarter = ?', [$c['side'], $c['party_id'], $c['quarter']])->fetchColumn()) return 'Another certificate has been added for the same quarter. Remove that one first.';
        $c['file'] = '';
        $id = bin_insert('erp_tds_certs', $c);
        if (($n = bin_file_back($files['doc'] ?? '', doc_dir('tds'), 'tds-' . $id)) !== '') q('UPDATE erp_tds_certs SET file = ? WHERE id = ?', [$n, $id]);
        return '';
    }
    if ($kind === 'block') {
        if (!q('SELECT COUNT(*) FROM erp_products WHERE id = ?', [$d['block']['product_id']])->fetchColumn()) return 'That artist is no longer in the ERP.';
        bin_insert('erp_blocks', $d['block']);
        return '';
    }
    return 'This item can’t be restored.';
}

/** Moves a binned file back under a new name. Returns the name, or ''. */
function bin_file_back(string $file, string $dir, string $stem): string
{
    $file = basename($file);
    if ($file === '' || !is_file(bin_dir() . '/' . $file)) return '';
    $name = $stem . '.' . pathinfo($file, PATHINFO_EXTENSION);
    return @rename(bin_dir() . '/' . $file, $dir . '/' . $name) ? $name : '';
}

/** A folder for uploaded papers, outside the website. */
function doc_dir(string $name): string
{
    $d = CIRCULR_PRIVATE . '/' . $name;
    if (!is_dir($d)) mkdir($d, 0700, true);
    return $d;
}

/** Keeps an uploaded PDF, JPG or PNG, checked with doc_upload_error() first. Returns its new name, or '' when none was sent. */
function doc_store(string $field, string $dir, string $stem): string
{
    $tmp = $_FILES[$field]['tmp_name'] ?? '';
    if ($tmp === '' || !is_uploaded_file($tmp) || ($ext = cert_type($tmp)) === '') return '';
    $name = $stem . '.' . $ext;
    foreach (glob(doc_dir($dir) . '/' . $stem . '.*') ?: [] as $old) if (basename($old) !== $name) @unlink($old);
    if (!move_uploaded_file($tmp, doc_dir($dir) . '/' . $name)) throw new RuntimeException('could not store the file');
    @chmod(doc_dir($dir) . '/' . $name, 0600);
    return $name;
}

/** Sends a stored paper to the browser and stops. */
function doc_send(string $file, string $label): void
{
    if ($file === '' || !is_file($file)) { http_response_code(404); exit('Not found'); }
    header_remove('Content-Security-Policy');
    header('Content-Security-Policy: sandbox');
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . (['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: inline; filename="' . trim(preg_replace('/[^A-Za-z0-9 .-]+/', '-', $label), '-') . '.' . $ext . '"');
    readfile($file);
    exit;
}

// ---------- messages you check and send yourself ----------

/** A WhatsApp number from however it was typed: 10 digits are Indian. '' when it can't be one. */
function wa_number(string $phone): string
{
    $d = ltrim(preg_replace('/\D/', '', preg_split('~[,/;]~', $phone)[0]) ?? '', '0');
    if (strlen($d) === 10) $d = '91' . $d;
    return strlen($d) >= 11 && strlen($d) <= 15 ? $d : '';
}

/** WhatsApp, Gmail and email-app buttons for a message. They only open it: nothing is sent. msg.js keeps them in step with the box. */
function send_links(string $phone, string $email, string $subject, string $text): string
{
    $o = '';
    if (($n = wa_number($phone)) !== '') $o .= '<a class="btn pri" target="_blank" rel="noopener" data-to="wa" data-who="' . h($n) . '" href="' . h('https://wa.me/' . $n . '?text=' . rawurlencode($text)) . '">Open in WhatsApp</a>';
    if ($email !== '') {
        $o .= '<a class="btn' . ($n === '' ? ' pri' : '') . '" target="_blank" rel="noopener" data-to="gmail" data-who="' . h($email) . '" href="' . h('https://mail.google.com/mail/?view=cm&fs=1&to=' . rawurlencode($email) . '&su=' . rawurlencode($subject) . '&body=' . rawurlencode($text)) . '">Open in Gmail</a>'
            . '<a class="btn" data-to="mail" data-who="' . h($email) . '" href="' . h('mailto:' . $email . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($text)) . '">Other email app</a>';
    }
    return $o;
}

/** Why a deal can't be marked paid yet, or ''. */
function deal_not_paid(int $id): string
{
    $m = deal_money($id);
    return $m['due'] > 0.005 ? money($m['due']) . ' is still due on its invoice. Record the payment on the invoice first.' : '';
}

/** Moves a deal to a stage picked by a person, unless the date clashes or it isn't paid, and goes back to the page. */
function redirect_after_stage(array $d, string $to, bool $page = false): void
{
    $id = (int)$d['id'];
    $why = '';
    if ($to !== $d['stage']) {
        if ($to === 'Paid') $why = deal_not_paid($id);
        if ($to === 'Confirmed' && ($c = deal_clashes(['stage' => 'Confirmed'] + $d, $id))) $why = 'Not confirmed: ' . clash_line($c[0]) . '. If both can happen, open the deal, choose Edit and save it as Confirmed.';
        if ($why === '') { deal_stage($id, $to); erp_log('deal_stage', deal_label($d) . ': ' . $to); }
        flash($why !== '' ? $why : deal_label($d) . ' is now ' . $to . '.', $why !== '' ? 'err' : 'ok');
    }
    if ($page) redirect('deal', ['id' => $id]);
    redirect('deals', array_filter(array_intersect_key($_GET, ['f' => 1, 't' => 1, 's' => 1]), 'is_string'));
}
