<?php
/*
 * The search box on every page. It looks only where the signed-in person may look: each part is behind the same
 * right as the page it leads to, and deals only the owner may see stay out of everyone else's results.
 */

/** The words typed, at most six. A phone number or amount typed with spaces or commas counts as one word. */
function find_words(string $s): array
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    if (preg_match('/^[+₹]?[\d\s,.-]+$/u', $s) && preg_match('/^\S*\d[\d\s,]*\d/u', $s) && !preg_match('/\d-\d/', $s)) $s = preg_replace('/[^\d.]/', '', $s);
    return array_slice(array_values(array_filter(explode(' ', $s), 'strlen')), 0, 6);
}

/** SQL for "every word is somewhere in these columns", as [sql, values]. Apostrophes and full stops don't matter: dsouza finds D'Souza. */
function find_sql(array $cols, array $words): array
{
    $all = "CONCAT_WS(' ', " . implode(', ', $cols) . ')';
    $bare = "REPLACE(REPLACE(REPLACE(" . $all . ", '''', ''), '’', ''), '.', '')";
    $sql = []; $v = [];
    foreach ($words as $w) {
        $sql[] = '(' . $all . ' LIKE ? OR ' . $bare . ' LIKE ?)';
        $v[] = '%' . addcslashes($w, '\\%_') . '%';
        $v[] = '%' . addcslashes(str_replace(["'", '’', '.'], '', $w) ?: $w, '\\%_') . '%';
    }
    return ['(' . implode(' AND ', $sql) . ')', $v];
}

/** An amount typed as the whole search: 150000, 1,50,000 or 1.5L. 0 when it isn't one. */
function find_amount(string $s): float
{
    $n = fee_num($s);
    return $n >= 100 && $n < 1e10 ? $n : 0.0;
}

/** Everything that matches: [[title, [[name, line under it, address]], more than shown?]]. $per: how many of each kind. */
function find_all(string $s, int $per): array
{
    $w = find_words($s);
    if (mb_strlen(implode('', $w)) < 2) return [];
    $amt = find_amount($s);
    $out = []; $lim = $per + 1; $owner = !erp_user();
    $phone = function (string $c): string { return "REPLACE(REPLACE(REPLACE(" . $c . ", ' ', ''), '-', ''), '+', '')"; };
    $add = function (string $title, array $items) use (&$out, $per): void {
        if ($items) $out[] = [$title, array_slice($items, 0, $per), count($items) > $per];
    };
    $dot = function (array $x): string { return implode(' · ', array_filter(array_map('strval', $x), 'strlen')); };
    // A name that starts with what was typed comes first
    $first = function (string $c) use ($w): array { return [$c . ' LIKE ? DESC, ' . $c, addcslashes(implode(' ', $w), '\\%_') . '%']; };

    // Pages of the menu
    $items = [];
    foreach (ERP_NAV as $r => $l) {
        if ($r === 'parties' || $r === 'outreach') continue;
        if (!access_ok(access_needs($r, []))) continue;
        $ok = true;
        foreach ($w as $x) if (mb_stripos($l, $x) === false) $ok = false;
        if ($ok) $items[] = [$l, 'Open this page', url($r)];
    }
    foreach (['client' => 'Clients', 'vendor' => 'Vendors'] as $k => $l) if (count($w) === 1 && can('parties') && mb_stripos($l, $w[0]) === 0) $items[] = [$l, 'Open this page', url('parties', ['k' => $k])];
    $pages = $items;

    // Artists: the owner opens their profile, others their fees page
    $items = []; $seen = [];
    if ($owner) {
        [$sql, $v] = find_sql(['name', 'act'], $w); [$ord, $o] = $first('name');
        foreach (q('SELECT id, name, act FROM outreach_artists WHERE ' . $sql . ' ORDER BY ' . $ord . ' LIMIT ' . $lim, array_merge($v, [$o]))->fetchAll() as $r) { $items[] = [$r['name'], $r['act'], url('outreach_artist', ['id' => $r['id']])]; $seen[or_key($r['name'])] = 1; }
    }
    if (can('products')) {
        [$sql, $v] = find_sql(['name', 'category', 'city', 'code'], $w); [$ord, $o] = $first('name');
        foreach (q('SELECT id, name, category, city FROM erp_products WHERE ' . $sql . ' ORDER BY ' . $ord . ' LIMIT ' . ($lim + 200), array_merge($v, [$o]))->fetchAll() as $r) if (!isset($seen[or_key($r['name'])]) && !($owner && find_is_artist($r['name']))) $items[] = [$r['name'], $dot([$r['category'], $r['city']]), url('artist', ['id' => $r['id']])];
    }
    $add('Artists and services', $items);

    if (can('parties')) {
        [$sql, $v] = find_sql(['name', 'city', 'gstin', 'pan', 'email', 'phone', $phone('phone')], $w); [$ord, $o] = $first('name');
        $kind = ['client' => 'Client', 'vendor' => 'Vendor', 'both' => 'Client and vendor'];
        $add('Clients and vendors', array_map(function ($r) use ($dot, $kind) { return [$r['name'], $dot([$kind[$r['kind']] ?? '', $r['city']]), url('party', ['id' => $r['id']])]; },
            q('SELECT * FROM erp_parties WHERE ' . $sql . ' ORDER BY ' . $ord . ' LIMIT ' . $lim, array_merge($v, [$o]))->fetchAll()));
    }
    if ($owner) {
        [$sql, $v] = find_sql(['name', 'category', 'also'], $w); [$ord, $o] = $first('name');
        $add('Brands', array_map(function ($r) { return [$r['name'], implode(', ', or_cats($r)), url('outreach_brand', ['id' => $r['id']])]; },
            q('SELECT * FROM outreach_brands WHERE ' . $sql . ' ORDER BY ' . $ord . ' LIMIT ' . $lim, array_merge($v, [$o]))->fetchAll()));
        [$sql, $v] = find_sql(['p.name', 'p.title', 'p.email', 'b.name'], $w);
        $add('People at brands', array_map(function ($r) use ($dot) { return [$r['name'] !== '' ? $r['name'] : $r['email'], $dot([$r['title'], $r['brand']]), url('outreach_brand', ['id' => $r['brand_id']])]; },
            q('SELECT p.*, b.name brand FROM outreach_people p JOIN outreach_brands b ON b.id = p.brand_id WHERE ' . $sql . ' ORDER BY p.name LIMIT ' . $lim, $v)->fetchAll()));
        [$sql, $v] = find_sql(['brands', 'first_name', 'email', 'artist_name', 'subject'], $w);
        $add('Outreach emails', array_map(function ($r) use ($dot) { return [$r['brands'] !== '' ? $r['brands'] : $r['email'], $dot([$r['artist_name'], $r['status'] === 'Planned' ? 'Scheduled' : $r['status'], $r['sent_at'] ? nice_date(substr($r['sent_at'], 0, 10)) : '']), url('outreach_contact', ['id' => $r['id']])]; },
            q('SELECT * FROM outreach_contacts WHERE test = 0 AND ' . $sql . ' ORDER BY id DESC LIMIT ' . $lim, $v)->fetchAll()));
    }
    if (can('deals')) {
        [$sql, $v] = find_sql(['d.title', 'd.org', 'd.contact', 'd.email', $phone('d.phone'), 'd.city', 'd.venue', 'p.name', "(SELECT GROUP_CONCAT(x.name SEPARATOR ' ') FROM erp_deal_artists x WHERE x.deal_id = d.id)"], $w);
        $add('Deals', array_map(function ($d) use ($dot) { return [deal_label($d), $dot([$d['stage'], deal_dates($d), $d['city']]), url('deal', ['id' => $d['id']])]; }, array_slice(deal_rows($sql, $v), 0, $lim)));
    }
    if (can('quotes')) {
        [$sql, $v] = find_sql(['q.number', 'q.bill_name', 'q.event_ref', 'q.email', $phone('q.phone'), 'q.bill_gstin'], $w);
        if ($amt) { $sql = '(' . $sql . ' OR q.total BETWEEN ? AND ? OR q.taxable BETWEEN ? AND ?)'; $v = array_merge($v, [$amt, $amt + 0.99, $amt, $amt + 0.99]); }
        $add('Quotes', array_map(function ($r) use ($dot) { return [$r['number'], $dot([$r['bill_name'], money((float)$r['total']), nice_date($r['quote_date'])]), url('quote', ['id' => $r['id']])]; }, array_slice(quote_rows($sql, $v), 0, $lim)));
    }
    foreach ([['sale', 'invoices', 'Sales invoices'], ['purchase', 'bills', 'Purchase bills']] as [$k, $area, $title]) {
        if (!can($area)) continue;
        [$sql, $v] = find_sql(['i.number', 'i.bill_name', 'p.name', 'i.event_ref', 'i.bill_gstin', "(SELECT GROUP_CONCAT(l.description SEPARATOR ' ') FROM erp_invoice_lines l WHERE l.invoice_id = i.id)"], $w);
        if ($amt) { $sql = '(' . $sql . ' OR i.total BETWEEN ? AND ? OR i.taxable BETWEEN ? AND ?)'; $v = array_merge($v, [$amt, $amt + 0.99, $amt, $amt + 0.99]); }
        $add($title, array_map(function ($r) use ($dot) { return [invoice_label($r), $dot([$r['party_name'], money((float)$r['total']), nice_date($r['inv_date'])]), url('invoice', ['id' => $r['id']])]; }, invoice_rows($k, $sql, $v, $lim)));
    }
    if (can('expenses')) {
        [$sql, $v] = find_sql(['payee', 'description', 'category', 'bill_no', 'gstin'], $w);
        if ($amt) { $sql = '(' . $sql . ' OR total BETWEEN ? AND ?)'; $v = array_merge($v, [$amt, $amt + 0.99]); }
        $add('Expenses', array_map(function ($r) use ($dot) { return [$r['payee'] !== '' ? $r['payee'] : ($r['description'] !== '' ? $r['description'] : $r['category']), $dot([$r['category'], money((float)$r['total']), nice_date($r['exp_date'])]), url('expense_edit', ['id' => $r['id']])]; },
            q('SELECT * FROM erp_expenses WHERE ' . $sql . ' ORDER BY exp_date DESC, id DESC LIMIT ' . $lim, $v)->fetchAll()));
    }
    if (can('vouchers')) {
        [$sql, $v] = find_sql(['name', 'venue'], $w);
        $items = array_map(function ($r) use ($dot) { return [$r['name'], $dot(['Event', $r['venue'], nice_date($r['event_date'])]), url('event_edit', ['id' => $r['id']])]; }, q('SELECT * FROM erp_events WHERE ' . $sql . ' ORDER BY event_date DESC LIMIT ' . $lim, $v)->fetchAll());
        [$sql, $v] = find_sql(['number', 'issued_to', 'reference', $phone('phone')], $w);
        foreach (q('SELECT * FROM erp_vouchers WHERE ' . $sql . ' ORDER BY vdate DESC, id DESC LIMIT ' . $lim, $v)->fetchAll() as $r) $items[] = [$r['number'], $dot(['Voucher', $r['issued_to'], nice_date($r['vdate'])]), url('voucher_edit', ['id' => $r['id']])];
        $add('Events and vouchers', $items);
    }
    if (can('deals') || can('invoices')) {
        [$sql, $v] = find_sql(['c.title', 'c.who'], $w); $items = [];
        foreach (q('SELECT c.id, c.title, c.who, c.contract_date FROM erp_contracts c WHERE ' . $sql . ' ORDER BY c.id DESC LIMIT 100', $v)->fetchAll() as $r) {
            if (count($items) >= $lim) break;
            if (can(access_contract((int)$r['id'])) && contract((int)$r['id'])) $items[] = [$r['title'], $dot([$r['who'], nice_date($r['contract_date'])]), url('contract', ['id' => $r['id']])];
        }
        $add('Agreements', $items);
    }
    if (can('bookings')) {
        [$sql, $v] = find_sql(['name', 'org', 'artist', 'city', 'email', $phone('phone')], $w);
        $add('Website bookings', array_map(function ($r) use ($dot) { return [$r['name'] !== '' ? $r['name'] : $r['org'], $dot([$r['artist'], $r['org'], $r['status']]), url('bookings')]; },
            q('SELECT * FROM bookings WHERE ' . $sql . ' ORDER BY id DESC LIMIT ' . $lim, $v)->fetchAll()));
    }
    $add('Pages', $pages);
    // The kind with a name that starts with, or is, what was typed goes to the top
    $key = or_key($s); $rank = [];
    foreach ($out as $i => $g) { $best = 2; foreach ($g[1] as $x) { $n = or_key($x[0]); $best = min($best, $n === $key ? 0 : ($key !== '' && strpos($n, $key) === 0 ? 1 : 2)); } $rank[$i] = [$best, $i]; }
    asort($rank);
    return array_map(function ($i) use ($out) { return $out[$i]; }, array_keys($rank));
}

/** Is this service also in Manage Artists? Then it is listed once, by its profile. */
function find_is_artist(string $name): bool
{
    static $k = null;
    if ($k === null) { $k = []; foreach (q('SELECT name FROM outreach_artists')->fetchAll(PDO::FETCH_COLUMN) as $n) $k[or_key($n)] = 1; }
    return isset($k[or_key($name)]);
}

/** The box at the top of every page. */
function find_box(string $now = ''): string
{
    return '<div class="find" data-gfind role="search"><form action="/erp/" method="get"><input type="hidden" name="p" value="search">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.5 15.5L20 20"/></svg>'
        . '<input name="q" type="search" value="' . h($now) . '" maxlength="80" placeholder="Search everything" aria-label="Search everything" autocomplete="off" autocapitalize="off" spellcheck="false">'
        . '<kbd aria-hidden="true">/</kbd><button type="button" data-find-x hidden>Close</button></form><div class="find-r" data-find-r hidden></div></div>';
}
