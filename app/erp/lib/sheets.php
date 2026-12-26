<?php
/*
 * Quote sheets (branded price lists of artists, editable and shareable) and the monthly follower counts.
 * The counts arrive from the outreach Gmail script (api/outreach.php, act "counts"), which reads them from the
 * "Follower counts" tab of the owner's Google Sheet. One count then goes everywhere that profile is used.
 */

// ---------- follower counts ----------

const COUNT_SCRIPT = 12; // the Gmail script that brings the monthly counts

/** One name for a profile however its link is written: "ig:sapanv", "yt:@sapanv". '' for any other link. */
function count_key(string $u): string
{
    if (preg_match('#instagram\.com/([A-Za-z0-9._]+)#i', $u, $m) && !in_array(strtolower($m[1]), ['p', 'reel', 'reels', 'explore', 'stories'], true)) return 'ig:' . strtolower($m[1]);
    if (preg_match('#youtube\.com/(@[^/?\#\s]+|(?:channel|c|user)/[^/?\#\s]+)#iu', $u, $m)) return 'yt:' . mb_strtolower(mb_substr(rawurldecode($m[1]), 0, 140));
    return '';
}

/** 1805731 → "1.8M", 421930 → "421K", 61234 → "61.2K". Always rounded down. */
function count_short(int $n, bool $yt = false): string
{
    if ($n >= 1000000) $s = ($yt ? intdiv($n, 10000) / 100 : intdiv($n, 100000) / 10) . 'M'; // YouTube itself gives two decimals
    elseif ($n >= 100000) $s = intdiv($n, 1000) . 'K';
    elseif ($n >= 1000) $s = (intdiv($n, 100) / 10) . 'K';
    else $s = (string)$n;
    return $s;
}

/** The number in "378k+ followers", "1.08M+", "61.2K" or "12,400". 0 when there is none. */
function count_num(string $s): int
{
    if (!preg_match('/^\s*(\d[\d,]*(?:\.\d+)?)\s*(k|m|l|lakhs?|cr|b)?\b/i', $s, $m)) return 0;
    return (int)round((float)str_replace(',', '', $m[1]) * (['' => 1, 'k' => 1e3, 'm' => 1e6, 'l' => 1e5, 'c' => 1e7, 'b' => 1e9][strtolower(substr($m[2] ?? '', 0, 1))]));
}

/** The words kept with an artist and used in emails: "378k+ followers". */
function count_words(int $n, string $kind): string
{
    return str_replace('K', 'k', count_short($n, $kind === 'yt')) . '+ ' . ($kind === 'yt' ? 'subscribers' : 'followers');
}

/** The newest accepted count of each profile: key => [n, day]. */
function count_latest(): array
{
    $o = [];
    foreach (q('SELECT link, n, day FROM outreach_counts WHERE held = 0 ORDER BY day')->fetchAll() as $r) $o[$r['link']] = [(int)$r['n'], $r['day']];
    return $o;
}

/** Every profile the ERP shows a count for: key => [name, 'Instagram' or 'YouTube', link]. */
function count_links(): array
{
    $o = [];
    $add = function (string $name, string $u) use (&$o): void {
        $k = count_key($u);
        if ($k !== '' && or_url($u) && !isset($o[$k])) $o[$k] = [$name, $k[0] === 'i' ? 'Instagram' : 'YouTube', $u];
    };
    foreach (q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll() as $a) {
        $p = pf_data($a);
        $add($a['name'], $a['ig_url']); $add($a['name'], $a['yt_url']);
        if ($p['yt'] !== '') $add($a['name'], $p['yu']);
    }
    foreach (sheet_rows_all() as $s) {
        $i = sheet_name_col($s['data']);
        foreach ($s['data']['rows'] as $r) if ($r['l'] !== '') $add($r['c'][$i] !== '' ? $r['c'][$i] : $s['title'], $r['l']);
    }
    return $o;
}

/** What the ERP shows for each profile now, as a number: key => n. Used to notice a count that can't be right. */
function count_shown(): array
{
    $o = [];
    foreach (q('SELECT * FROM outreach_artists')->fetchAll() as $a) {
        $p = pf_data($a);
        foreach ([[$p['yu'], $p['yt']], [$a['ig_url'], $a['instagram']], [$a['yt_url'], $a['youtube']]] as [$u, $t]) if (($k = count_key($u)) !== '' && $t !== '') $o[$k] = count_num($t);
    }
    return $o;
}

/**
 * Takes new counts [[link, n, day]] and puts them everywhere. Returns what to write beside each one in the Google Sheet.
 * One that fell by over 30% or grew more than five times isn't used until the owner says so.
 */
function count_take(array $rows): array
{
    $links = count_links(); $last = count_latest(); $shown = count_shown(); $say = []; $use = [];
    db()->beginTransaction();
    foreach ($rows as $r) {
        $k = count_key(is_string($r['link'] ?? null) ? $r['link'] : ''); $n = (int)($r['n'] ?? 0);
        $day = is_string($r['day'] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/', $r['day']) && $r['day'] <= date('Y-m-d', strtotime('+1 day')) ? $r['day'] : date('Y-m-d');
        if ($k === '' || !isset($links[$k])) { $say[] = 'Not used in the ERP'; continue; }
        if ($n < 1) { $say[] = 'Skipped: not a number'; continue; }
        if (isset($last[$k]) && $last[$k][1] > $day) { $say[] = 'Skipped: the ERP has a newer one'; continue; }
        $was = $last[$k][0] ?? $shown[$k] ?? 0;
        $odd = $was >= 1000 && ($n < $was * 0.7 || $n > $was * 5);
        q('REPLACE INTO outreach_counts (link, day, n, was, held) VALUES (?, ?, ?, ?, ?)', [$k, $day, $n, $was ? count_short($was, $k[0] === 'y') : '', $odd ? 1 : 0]);
        if ($odd) { $say[] = 'Please check: was ' . count_short($was, $k[0] === 'y'); continue; }
        $use[$k] = $n; $last[$k] = [$n, $day];
        $say[] = 'In the ERP';
    }
    $done = count_spread($use);
    if ($rows) {
        or_set('counts_at', date('Y-m-d H:i:s'));
        or_log('Follower counts checked', null, count($use) . ' profiles read, ' . $done['artists'] . ' artists and ' . $done['cells'] . ' quote sheet numbers changed');
    }
    db()->commit();
    return $say;
}

/** Puts counts (key => n) on the artists, their profile pages, the emails still waiting to go and the quote sheets. */
function count_spread(array $use): array
{
    $arts = 0; $cells = 0;
    if (!$use) return ['artists' => 0, 'cells' => 0];
    foreach (q('SELECT * FROM outreach_artists')->fetchAll() as $a) {
        $set = []; $swap = []; $p = pf_data($a); $pf = false;
        foreach ([['instagram', 'ig_url', 'ig'], ['youtube', 'yt_url', 'yt']] as [$c, $u, $kind]) {
            $k = count_key((string)$a[$u]);
            if (!isset($use[$k])) continue;
            $new = count_words($use[$k], $kind);
            if (strcasecmp($new, (string)$a[$c]) === 0) continue;
            if ($a[$c] !== '') $swap[$a[$c]] = $new;
            $set[$c] = $new;
        }
        if ($p['yt'] !== '' && isset($use[$k = count_key($p['yu'])]) && strcasecmp($new = count_words($use[$k], 'yt'), $p['yt']) !== 0) { $p['yt'] = $new; $pf = true; }
        if ($swap) { // the same number inside their sentences and in emails that haven't gone yet
            foreach (['fit', 'audience'] as $c) if (($t = strtr((string)$a[$c], $swap)) !== $a[$c] && mb_strlen($t) <= 500) $set[$c] = $t;
            foreach (['say', 'aud'] as $c) if (($t = strtr($p[$c], $swap)) !== $p[$c]) { $p[$c] = $t; $pf = true; }
            foreach (q("SELECT id, subject, body FROM outreach_contacts WHERE artist_id = ? AND status IN ('Planned', 'Draft', 'Held') AND sent_at IS NULL", [$a['id']])->fetchAll() as $m) {
                if (($b = strtr((string)$m['body'], $swap)) !== $m['body']) q("UPDATE outreach_contacts SET body = ? WHERE id = ? AND status IN ('Planned', 'Draft', 'Held')", [$b, $m['id']]);
            }
        }
        if ($pf) $set['pf'] = json_encode($p, JSON_UNESCAPED_UNICODE);
        if (!$set) continue;
        q('UPDATE outreach_artists SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ?', array_merge(array_values($set), [$a['id']]));
        $arts++;
    }
    foreach (sheet_rows_all() as $s) {
        $n = sheet_fill($s['data'], $use);
        if ($n) q('UPDATE outreach_sheets SET data = ?, rev = rev + 1 WHERE id = ?', [json_encode($s['data'], JSON_UNESCAPED_UNICODE), $s['id']]);
        $cells += $n;
    }
    return ['artists' => $arts, 'cells' => $cells];
}

/** The script's request: takes the counts, and gives back every link to check and what each artist now shows. */
function count_api(array $in): array
{
    $rows = array_values(array_filter(is_array($in['counts'] ?? null) ? $in['counts'] : [], 'is_array'));
    if (count($rows) > 600) return ['ok' => false, 'error' => 'Send up to 600 counts at a time.'];
    or_set('counts_seen', date('Y-m-d H:i:s'));
    return ['results' => $rows ? count_take($rows) : [], 'links' => array_values(count_links()),
        'artists' => array_map('array_values', q('SELECT name, instagram, youtube FROM outreach_artists')->fetchAll(PDO::FETCH_ASSOC))];
}

/** The owner has looked at an unusual count: use it, or leave it out for good. */
function count_decide(string $link, string $day, bool $use): void
{
    $r = q('SELECT * FROM outreach_counts WHERE link = ? AND day = ? AND held = 1', [$link, $day])->fetch();
    if (!$r) return;
    db()->beginTransaction();
    q('UPDATE outreach_counts SET held = ? WHERE link = ? AND day = ?', [$use ? 0 : 2, $link, $day]);
    if ($use) count_spread([$link => (int)$r['n']]);
    db()->commit();
}

/** Remakes profile PDFs that went out of date (a new follower count, for example) while the owner has any of these pages open. */
function pf_auto(): string
{
    $l = [];
    foreach (q("SELECT * FROM outreach_artists WHERE pf_pdf <> '' ORDER BY name")->fetchAll() as $a) if (pf_state($a) === 'make') $l[] = ['id' => (int)$a['id'], 'name' => $a['name']];
    return $l ? '<link rel="stylesheet" href="/erp/assets/profile.css?v=' . ERP_ASSET_VER . '"><p class="flash info" role="status" data-pf-auto="' . h(json_encode($l, JSON_UNESCAPED_UNICODE)) . '">Updating ' . count($l) . ' profile ' . (count($l) === 1 ? 'PDF' : 'PDFs') . '…</p>' : '';
}

// ---------- quote sheets ----------

// What a column holds. The two follower kinds are kept up to date by the monthly check.
const SHEET_TYPES = ['name' => 'Artist name', 'ig' => 'Instagram followers (automatic)', 'yt' => 'YouTube subscribers (automatic)', 'money' => 'Price', 'link' => 'Link', 'text' => 'Text'];
const SHEET_TERMS = ['Taxes over and above, GST is at 18%.', 'Cost is applicable for two weeks from the date of receiving this file.', 'For more details, kindly reach out to us at +91 92820 41414.'];

/** Keeps only what a sheet may hold, with every row as wide as the columns. */
function sheet_clean($d): array
{
    $d = is_array($d) ? $d : [];
    $line = function ($s, int $n): string { return is_scalar($s) ? trim(preg_replace('/\s+/u', ' ', clean_text((string)$s, $n))) : ''; };
    $cols = []; $rows = []; $named = false;
    foreach (array_slice(is_array($d['cols'] ?? null) ? array_values($d['cols']) : [], 0, 14) as $c) {
        $t = is_array($c) && isset(SHEET_TYPES[$c[0] ?? '']) ? $c[0] : 'text';
        if ($t === 'name' && $named) $t = 'text';
        $named = $named || $t === 'name';
        $cols[] = [$t, $line($c[1] ?? '', 60)];
    }
    if (!$cols) $cols = [['name', 'Artist name'], ['money', 'Quote (₹)'], ['text', 'Location']];
    elseif (!$named) $cols[0][0] = 'name';
    foreach (array_slice(is_array($d['rows'] ?? null) ? array_values($d['rows']) : [], 0, 500) as $r) {
        $c = [];
        foreach ($cols as $i => $x) $c[] = $line(is_array($r) ? ($r['c'][$i] ?? '') : '', 200);
        $l = $line(is_array($r) ? ($r['l'] ?? '') : '', 250);
        if (implode('', $c) === '') continue;
        $rows[] = ['l' => or_url($l) ? $l : '', 'c' => $c];
    }
    $terms = [];
    foreach (array_slice(is_array($d['terms'] ?? null) ? $d['terms'] : [], 0, 30) as $t) if (($t = $line($t, 400)) !== '') $terms[] = $t;
    return ['cols' => $cols, 'rows' => $rows, 'terms' => $terms];
}

function sheet_load(array $r): array { return ['data' => sheet_clean(json_decode((string)$r['data'], true))] + $r; }
function sheet(int $id): ?array { $r = q('SELECT * FROM outreach_sheets WHERE id = ?', [$id])->fetch(); return $r ? sheet_load($r) : null; }
function sheet_rows_all(): array { return array_map('sheet_load', q('SELECT * FROM outreach_sheets ORDER BY title, id')->fetchAll()); }
function sheet_name_col(array $d): int { foreach ($d['cols'] as $i => $c) if ($c[0] === 'name') return $i; return 0; }

/** The sheets that hold no artists yet: id => title. An uploaded file can go into one of them. */
function sheet_empties(): array { $o = []; foreach (sheet_rows_all() as $s) if (!$s['parent'] && !$s['data']['rows']) $o[(int)$s['id']] = $s['title']; return $o; }

/** One artist's prices from every quote sheet of yours: [id, title, waiting for its artists?, [[label, price or '']]]. Read from the sheets each time, so they are never out of step. */
function sheet_quotes(string $name): array
{
    $o = [];
    foreach (sheet_rows_all() as $s) {
        $d = $s['data']; $at = sheet_name_col($d); $row = null; $p = [];
        if ($s['parent']) continue;
        foreach ($d['rows'] as $r) if (or_key($r['c'][$at]) === or_key($name)) { $row = $r['c']; break; }
        foreach ($d['cols'] as $i => [$t, $l]) {
            if ($t !== 'money') continue;
            $l = trim(preg_replace(['/\((?:₹|rs\.?|inr)\)/iu', '/^(?:ig|instagram)\s+/iu'], '', $l));
            $k = mb_strtolower($l); $post = in_array($k, ['post', 'static', 'static post'], true);
            $l = $post ? 'Static post' : (in_array($k, ['', 'quote', 'price', 'fee'], true) ? 'Per show' : mb_strtoupper(mb_substr($l, 0, 1)) . mb_substr($l, 1));
            $v = $row[$i] ?? '';
            $p[] = [$post, $l, preg_match('/^\d/', $v) ? '₹' . $v : $v];
        }
        if (!$p) continue;
        usort($p, function ($a, $b) { return $a[0] <=> $b[0]; }); // story, reel, then static post
        $t = trim(preg_replace('/\s*quote\s*sheet\s*$/iu', '', $s['title'])) ?: $s['title'];
        $o[] = [(int)$s['id'], preg_replace('/\s+work$/i', ' work quotes', $t), !$d['rows'], array_map(function ($x) { return [$x[1], $x[2]]; }, $p), in_array('ig', array_column($d['cols'], 0), true)];
    }
    usort($o, function ($a, $b) { return [count($b[3]), $b[4], $a[1]] <=> [count($a[3]), $a[4], $b[1]]; });
    return $o;
}

/** What is sold on each price column of a sheet: column => "Corporate Show", "Instagram Reel"… */
function sheet_works(array $s): array
{
    $t = trim(preg_replace('/\s*quote\s*sheet\s*$/iu', '', $s['title'])) ?: $s['title'];
    $o = [];
    foreach ($s['data']['cols'] as $i => [$k, $l]) {
        if ($k !== 'money') continue;
        $l = trim(preg_replace(['/\((?:₹|rs\.?|inr)\)/iu', '/^(?:ig|instagram)\s+/iu'], '', $l));
        $x = mb_strtolower($l);
        if (in_array($x, ['', 'quote', 'price', 'fee'], true)) $o[$i] = $t;
        elseif (in_array($x, ['post', 'static', 'static post'], true)) $o[$i] = 'Static Post';
        elseif (in_array($x, ['story', 'reel'], true)) $o[$i] = 'Instagram ' . ucfirst($x);
        else $o[$i] = ucwords($l);
    }
    return $o;
}

/**
 * The prices on your quote sheets, for filling in quotes, invoices and deals: ['works' => every kind of work with a sheet,
 * 'p' => [artist's id under Fees & services => [[work, price]]]]. Quote sheets are the owner's, so nobody else gets any.
 */
function sheet_prices(): array
{
    static $o = null;
    if ($o !== null) return $o;
    $o = ['works' => [], 'p' => []];
    if (erp_user()) return $o;
    $id = [];
    foreach (products(false) as $p) $id[or_key($p['name'])] = (int)$p['id'];
    $sheets = array_values(array_filter(sheet_rows_all(), function ($s) { return !$s['parent']; }));
    usort($sheets, function ($a, $b) { return count(sheet_works($a)) <=> count(sheet_works($b)); }); // shows first, then brand work
    foreach ($sheets as $s) {
        $w = sheet_works($s); $at = sheet_name_col($s['data']);
        if (count($w) > 1) uasort($w, function ($a, $b) { return ($a === 'Static Post') <=> ($b === 'Static Post'); });
        foreach ($w as $i => $x) {
            if (in_array($x, $o['works'], true)) $w[$i] = $x = mb_substr($x . ' (' . $s['title'] . ')', 0, 200); // two sheets with the same kind of work
            $o['works'][] = $x;
        }
        foreach ($s['data']['rows'] as $r) {
            $k = $id[or_key($r['c'][$at])] ?? 0;
            if (!$k) continue;
            foreach ($w as $i => $x) if (($n = fee_num($r['c'][$i])) > 0 && !in_array($x, array_column($o['p'][$k] ?? [], 0), true)) $o['p'][$k][] = [$x, $n];
        }
    }
    return $o;
}

/** The kinds of work to choose from: the ones with a quote sheet first. */
function work_names(): array
{
    $o = array_values(array_unique(array_merge(sheet_prices()['works'], ['Corporate Show', 'Brand Work', 'College Fest', 'Wedding', 'Private Party', 'Club Gig', 'Concert', 'Content Collaboration', 'Hosting', 'Travel & Stay'])));
    foreach (q("SELECT DISTINCT work FROM erp_invoice_lines WHERE work <> '' ORDER BY work LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $w) if (!in_array($w, $o, true)) $o[] = $w;
    return $o;
}

/** The prices as an attribute that fees.js reads. */
function price_attr(): string
{
    $p = sheet_prices();
    return $p['works'] ? ' data-prices="' . h(json_encode($p, JSON_UNESCAPED_UNICODE)) . '"' : '';
}

/** The artists by name, for matching a row to its profiles: name key => [ig key, yt key]. */
function sheet_people(): array
{
    static $o = null;
    if ($o === null) {
        $o = [];
        foreach (q('SELECT * FROM outreach_artists')->fetchAll() as $a) { $p = pf_data($a); $o[or_key($a['name'])] = ['ig' => count_key($a['ig_url']), 'yt' => count_key($p['yt'] !== '' ? $p['yu'] : $a['yt_url'])]; }
    }
    return $o;
}

/** Writes counts (key => n) into a sheet's follower columns. Returns how many cells changed. */
function sheet_fill(array &$d, array $use): int
{
    $n = 0; $who = sheet_people(); $i = sheet_name_col($d);
    foreach ($d['cols'] as $j => [$t]) {
        if ($t !== 'ig' && $t !== 'yt') continue;
        foreach ($d['rows'] as &$r) {
            $k = count_key($r['l']);
            if (strpos($k, $t . ':') !== 0) $k = $who[or_key($r['c'][$i])][$t] ?? '';
            if ($k === '' || !isset($use[$k])) continue;
            $new = count_short($use[$k], $t === 'yt');
            if ($new !== $r['c'][$j]) { $r['c'][$j] = $new; $n++; }
        }
        unset($r);
    }
    return $n;
}

/** Saves a sheet. A new one, or one the monthly check changed while it was open, gets the newest follower counts. Returns [id, numbers filled in]. */
function sheet_save(int $id, string $title, string $sub, array $d, int $rev = 0): array
{
    $title = $title !== '' ? $title : 'Quote Sheet'; $n = 0;
    $old = $id ? sheet($id) : null;
    if (!$old || (int)$old['rev'] !== $rev) $n = sheet_fill($d, array_map(function ($x) { return $x[0]; }, count_latest()));
    $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if ($old) q('UPDATE outreach_sheets SET title = ?, sub = ?, data = ?, rev = rev + 1, updated_at = NOW() WHERE id = ?', [$title, $sub, $j, $id]);
    else { q('INSERT INTO outreach_sheets (title, sub, data, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())', [$title, $sub, $j]); $id = (int)db()->lastInsertId(); }
    return [$id, $n];
}

/** A sheet of its own with only the rows chosen for one client. Its share link is on from the start. Returns its id, or 0. */
function sheet_pick(array $s, array $rows, string $title): int
{
    $d = $s['data'];
    $rows = array_flip(array_map('intval', array_filter($rows, 'is_int')));
    $d['rows'] = array_values(array_intersect_key($d['rows'], $rows));
    if (!$d['rows']) return 0;
    [$id] = sheet_save(0, $title !== '' ? $title : $s['title'], $s['sub'], $d);
    q('UPDATE outreach_sheets SET parent = ?, token = ? WHERE id = ?', [$s['parent'] ?: $s['id'], bin2hex(random_bytes(16)), $id]);
    return $id;
}

/** What the editor offers when a name is typed: [name, Instagram link, followers, subscribers, city]. */
function sheet_artists(): array
{
    $city = [];
    foreach (q('SELECT name, city FROM erp_products')->fetchAll() as $p) $city[or_key($p['name'])] = $p['city'];
    $o = [];
    foreach (q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll() as $a) {
        $p = pf_data($a); $yt = $p['yt'] !== '' ? $p['yt'] : (string)$a['youtube'];
        $o[] = [$a['name'], (string)$a['ig_url'], rtrim(pf_count((string)$a['instagram']), '+'), rtrim(pf_count($yt), '+'), (string)($city[or_key($a['name'])] ?? '')];
    }
    return $o;
}

/** The sheet as a page, in the look of the Circulr quote sheets. */
function sheet_html(array $s): string
{
    $d = $s['data'];
    $a = function (string $u, string $in): string { return or_url($u) ? '<a href="' . h($u) . '" target="_blank" rel="noopener noreferrer">' . $in . '</a>' : $in; };
    $o = '<div class="qs"><img class="qs-logo" src="/img/circulr-wordmark.png" alt="Circulr"><h2>' . h($s['title']) . '</h2>' . ($s['sub'] !== '' ? '<p class="qs-sub">' . h($s['sub']) . '</p>' : '') . '<div class="qs-t" tabindex="0" role="region" aria-label="Quotes"><table><thead><tr>';
    foreach ($d['cols'] as $c) $o .= '<th scope="col">' . h($c[1]) . '</th>';
    $o .= '</tr></thead><tbody>';
    foreach ($d['rows'] as $r) {
        $o .= '<tr>';
        foreach ($d['cols'] as $i => [$t]) {
            $v = h($r['c'][$i]);
            if ($t === 'name') $o .= '<th scope="row">' . $a($r['l'], $v) . '</th>';
            elseif ($t === 'link') $o .= '<td>' . $a(sheet_link($r['c'][$i]), $v) . '</td>';
            else $o .= '<td' . ($t === 'money' ? ' class="m"' : '') . '>' . $v . '</td>';
        }
        $o .= '</tr>';
    }
    $o .= '</tbody></table></div>';
    if ($d['terms']) $o .= '<div class="qs-terms"><h3>Please note</h3><ul>' . implode('', array_map(function ($t) { return '<li>' . h($t) . '</li>'; }, $d['terms'])) . '</ul></div>';
    return $o . '<p class="qs-foot"><a href="https://circulrentertainment.com/">Circulr Entertainment</a></p></div>';
}

/** "tinyurl.com/abc" as a link that opens. */
function sheet_link(string $s): string
{
    if (or_url($s)) return $s;
    return preg_match('#^(?:http://)?([a-z0-9-]+(?:\.[a-z0-9-]+)+/[^\s"\'<>]*)$#i', $s, $m) ? 'https://' . $m[1] : '';
}

/** Everything the PDF needs, for sheets.js. */
function sheet_json(array $s): string
{
    $d = $s['data'];
    foreach ($d['rows'] as &$r) {
        $r['u'] = [];
        foreach ($d['cols'] as $i => [$t]) $r['u'][] = $t === 'name' ? $r['l'] : ($t === 'link' ? sheet_link($r['c'][$i]) : '');
    }
    unset($r);
    return json_encode(['title' => $s['title'], 'sub' => $s['sub']] + $d, JSON_UNESCAPED_UNICODE);
}

/** The address anyone with it can open, or ''. */
function sheet_share(array $s): string { return $s['token'] !== '' ? 'https://circulrentertainment.com/erp/?p=sheet&t=' . $s['token'] : ''; }
