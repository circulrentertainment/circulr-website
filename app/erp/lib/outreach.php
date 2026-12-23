<?php
declare(strict_types=1);

/*
 * Brand outreach: contacts, approvals, weekly follow-ups and replies.
 * The rules live here. The emails themselves are sent and read by a small script inside the outreach Gmail
 * account, which asks api/outreach.php what to do. In TEST mode a brand's address is never handed to it.
 */

const OR_STATUSES = ['Draft', 'Backup', 'Sending', 'Emailed', 'Replied', 'You took over', 'No reply', 'Bounced', 'Held', 'Do not contact'];
const OR_DEFAULTS = ['angles' => '', 'mode' => 'TEST', 'paused' => '0', 'inbox' => '', 'name' => '', 'first' => '', 'role' => 'founder', 'per_artist' => '1', 'gap' => '7', 'max' => '4', 'cap' => '30', 'from' => '10', 'until' => '17',
    'subject' => '{artist} x {brand}', 'intro' => '', 'key' => '', 'seen' => '', 'mailbox' => '', 'signature' => '', 'version' => '', 'wanted' => '0', 'run' => '0', 'run_at' => '', 'run_sends' => '0', 'checked' => '', 'last' => '', 'feed_key' => '', 'feed_seen' => '', 'feed_last' => ''];
const OR_FIELDS = ['first', 'artist', 'artistFirst', 'brand', 'category', 'act', 'fit', 'reach', 'audience', 'past', 'she', 'her', 'their', 'me', 'role'];

function or_get(string $k, ?string $set = null): string
{
    static $all = null;
    if ($all === null) $all = q("SELECT SUBSTRING(k, 10), v FROM erp_settings WHERE k LIKE 'outreach\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($set !== null) $all[$k] = $set;
    return (string)($all[$k] ?? OR_DEFAULTS[$k]);
}

function or_set(string $k, string $v): void
{
    set_setting('outreach_' . $k, $v);
    or_get($k, $v);
}

function or_live(): bool { return or_get('mode') === 'LIVE'; }
function or_paused(): bool { return or_get('paused') === '1'; }

function or_log(string $what, ?array $c = null, string $detail = '', bool $test = false): void
{
    q('INSERT INTO outreach_log (at, contact_id, what, who, detail, test) VALUES (NOW(), ?, ?, ?, ?, ?)', [(int)($c['id'] ?? 0), $what, $c['email'] ?? '', mb_substr($detail, 0, 500), $test ? 1 : 0]);
}

function or_contact(int $id): ?array
{
    return q('SELECT c.*, a.name artist FROM outreach_contacts c JOIN outreach_artists a ON a.id = c.artist_id WHERE c.id = ?', [$id])->fetch() ?: null;
}

function or_artist(int $id): ?array
{
    return q('SELECT * FROM outreach_artists WHERE id = ?', [$id])->fetch() ?: null;
}

/** Changes some columns of a contact. $if: only when it still has this status. True when a row matched. */
function or_update(int $id, array $o, string $if = ''): bool
{
    $sql = 'UPDATE outreach_contacts SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($o))) . ' WHERE id = ?' . ($if !== '' ? ' AND status = ?' : '');
    return q($sql, array_merge(array_values($o), [$id], $if !== '' ? [$if] : []))->rowCount() > 0;
}

function or_email(string $e): string
{
    $e = mb_strtolower(trim($e));
    return strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}

function or_brands(string $b): array { return array_values(array_filter(array_map('trim', explode(',', $b)), 'strlen')); }

function or_list(array $a): string
{
    $last = array_pop($a);
    return $a ? implode(', ', $a) . ' and ' . $last : (string)$last;
}

/** The do-not-contact entry that covers this address, or ''. */
function or_blocked(string $email): string
{
    return (string)q('SELECT value FROM outreach_block WHERE value IN (?, ?) LIMIT 1', [$email, (string)substr((string)strrchr($email, '@'), 1)])->fetchColumn();
}

/** What the artist won't do, when the brand or category mentions it. */
function or_wont(array $artist, string $text): string
{
    foreach (or_brands($artist['wont_do']) as $w) if (mb_stripos($text, $w) !== false) return $w;
    return '';
}

// ---------- the words ----------

function or_values(array $c, array $a): array
{
    $reach = array_filter([$a['instagram'] !== '' ? $a['instagram'] . ' on Instagram' : '', $a['youtube'] !== '' ? $a['youtube'] . ' on YouTube' : '']);
    $has = $a['she'] === 'they' ? 'They have ' : ucfirst($a['she']) . ' has ';
    return ['first' => $c['first_name'], 'artist' => $a['name'], 'artistFirst' => $a['first_name'] ?: $a['name'], 'brand' => or_list(or_brands($c['brands'])), 'category' => mb_strtolower($c['category']), 'act' => $a['act'],
        'fit' => str_replace('{category}', mb_strtolower($c['category']), $a['fit']), 'reach' => $reach ? $has . implode(' and ', $reach) . '.' : '', 'audience' => $a['audience'], 'past' => $a['past'],
        'she' => $a['she'], 'her' => $a['her'], 'their' => ['her' => 'her', 'him' => 'his'][$a['her']] ?? 'their', 'me' => or_get('first'), 'role' => or_get('role')];
}

function or_fill(string $t, array $c, array $a): string
{
    $v = or_values($c, $a);
    $t = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($v) { return $v[$m[1]] ?? $m[0]; }, str_replace("\r\n", "\n", $t));
    $t = preg_replace('/(?<!\.)\.\.(?!\.)/', '.', $t);   // a brand that ends in a full stop
    $t = preg_replace('/[ \t]{2,}/', ' ', $t);           // an empty sentence leaves a gap
    return trim(preg_replace('/[ \t]+(?=\n|$)/', '', $t));
}

/** Fields in the text that this tool doesn't know, so they'd be sent as typed. */
function or_unknown(string $t): array
{
    preg_match_all('/\{(\w*)\}/', $t, $m);
    return array_values(array_unique(array_diff($m[1], OR_FIELDS)));
}

function or_write(array $c, array $a): array
{
    return ['subject' => mb_substr(or_fill(or_get('subject'), $c, $a), 0, 250), 'body' => or_fill(or_get('intro'), $c, $a)];
}

/** [word, address] for the first "on Instagram" and "on YouTube" in an email. */
function or_links(array $a): array
{
    $o = [];
    foreach (['Instagram' => $a['ig_url'], 'YouTube' => $a['yt_url']] as $w => $u) if (or_url($u)) $o[] = [$w, $u];
    return $o;
}

function or_url(string $u): bool { return (bool)preg_match('#^https://[^\s"\'<>]+$#', $u); }

function or_preview(string $body, array $links): string
{
    $t = h($body);
    foreach ($links as [$w, $u]) $t = preg_replace_callback('/\bon ' . $w . '\b/', function () use ($w, $u) { return 'on <a href="' . h($u) . '" target="_blank" rel="noopener">' . $w . '</a>'; }, $t, 1);
    return nl2br($t, false);
}

/** asha.r@ gives "Asha"; arao3@ gives no clear name, so it greets the brand's team. Returns [first name, note]. */
function or_guess(string $email, string $brand): array
{
    if (preg_match('/^([a-z]{3,})[._]/', $email, $m)) return [ucfirst($m[1]), 'First name taken from the email address: please check it.'];
    return [$brand . ' team', 'No name known. Add the first name if you have it.'];
}

// ---------- adding ----------

function or_brand_add(string $name, string $cat, string $note = ''): bool
{
    $name = mb_substr(trim(str_replace(',', ' ', $name)), 0, 120);
    if ($name === '') return false;
    return q('INSERT IGNORE INTO outreach_brands (name, category, note, created_at) VALUES (?, ?, ?, NOW())', [$name, mb_substr($cat, 0, 60), mb_substr($note, 0, 500)])->rowCount() > 0;
}

/** A name without accents, spaces or punctuation, so "Cafe" finds "Café". */
function or_key(string $s): string
{
    return name_key(strtr($s, ['é' => 'e', 'É' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ö' => 'o', 'ó' => 'o', 'ô' => 'o', 'ü' => 'u', 'ú' => 'u', 'í' => 'i', 'ñ' => 'n', 'ç' => 'c']));
}

/** Every category a brand is under, its main one first. */
function or_cats(array $b): array { return array_values(array_filter(array_merge([$b['category']], or_brands($b['also'])), 'strlen')); }

/** Every category in use, plus the one given, in order. */
function or_all_cats(string $plus): array
{
    $o = [$plus => 1];
    foreach (q('SELECT category, also FROM outreach_brands')->fetchAll() as $b) foreach (or_cats($b) as $c) $o[$c] = 1;
    uksort($o, 'strcasecmp');
    return array_map('strval', array_keys($o));
}

/** The suggested campaign angle for each category. For you only: never used in emails. */
function or_angles(): array { return json_decode(or_get('angles'), true) ?: []; }

/**
 * Brands from a sheet with its heading row: Brand, Category, Other listed categories, Suggested campaign angle, Contact person, Designation, Business email.
 * People are saved against their brand. No email is written until an artist is chosen for them.
 * Adds what's new. A brand already here keeps its name, category and note, and is also listed under the new categories.
 */
function or_brand_sheet(string $text): array
{
    $f = fopen('php://temp', 'r+');
    fwrite($f, $text);
    rewind($f);
    $rows = [];
    while (($r = fgetcsv($f, 0, "\t", '"', '')) !== false) if (trim(implode('', $r)) !== '') $rows[] = array_map('trim', $r);
    fclose($f);
    $head = array_map('mb_strtolower', array_shift($rows) ?? []);
    $col = function (string ...$names) use ($head) { foreach ($names as $n) if (($i = array_search($n, $head, true)) !== false) return $i; return -1; };
    $B = $col('brand', 'brand name'); $C = $col('category'); $O = $col('other listed categories'); $A = $col('suggested campaign angle'); $E = $col('business email', 'email', 'work email', 'email address'); $P = $col('contact person', 'contact name', 'contact', 'person', 'name'); $D = $col('designation', 'job title', 'title');
    if ($B < 0 || ($C < 0 && $E < 0)) return ['error' => 'The first row needs the headings Brand and Category, or Brand and Email. Copy the whole tab, headings included.'];
    if (count($rows) > 5000) return ['error' => 'Paste up to 5,000 rows at a time.'];

    $have = []; $spell = []; $n = ['added' => 0, 'filled' => 0, 'same' => 0, 'people' => 0, 'known' => 0, 'bad' => []];
    foreach (q('SELECT * FROM outreach_brands')->fetchAll() as $b) {
        $have[or_key($b['name'])] = $b;
        foreach (or_cats($b) as $c) $spell += [or_key($c) => $c]; // keeps the spelling already here
    }
    $cat = function (string $c) use (&$spell): string {
        $c = mb_substr(trim(str_replace(',', ' ', $c)), 0, 60);
        return $c === '' ? '' : ($spell[or_key($c)] = $spell[or_key($c)] ?? $c);
    };
    $new = []; $angles = []; $people = [];
    foreach ($rows as $r) {
        $name = mb_substr(trim(str_replace(',', ' ', $r[$B] ?? '')), 0, 120);
        $k = or_key($name);
        if ($k === '') continue;
        $first = true; // the name belongs to the first address in the box
        foreach ($E >= 0 ? preg_split('/[\s;,]+/', $r[$E] ?? '', -1, PREG_SPLIT_NO_EMPTY) : [] as $m) {
            if (preg_match('#^(na|n/a|-|none)$#i', $m)) continue;
            if (($e = or_email($m)) === '') { $n['bad'][] = $name . ' (' . mb_substr($m, 0, 60) . ')'; continue; }
            $people[$k][$e] = $people[$k][$e] ?? [$first && $P >= 0 ? clean_text($r[$P] ?? '', 120) : '', $first && $D >= 0 ? clean_text($r[$D] ?? '', 120) : ''];
            $first = false;
        }
        $main = $C >= 0 ? $cat($r[$C] ?? '') : '';
        $new[$k] = $new[$k] ?? ['name' => $name, 'cats' => []];
        foreach (array_merge([$main], $O >= 0 ? array_map($cat, or_brands($r[$O] ?? '')) : []) as $c) if ($c !== '' && !in_array($c, $new[$k]['cats'], true)) $new[$k]['cats'][] = $c;
        if ($A >= 0 && $main !== '' && ($r[$A] ?? '') !== '') $angles[$main][] = mb_substr($r[$A], 0, 300);
    }
    db()->beginTransaction();
    foreach ($new as $k => $x) {
        $b = $have[$k] ?? null;
        if (!$b) {
            $n[q('INSERT IGNORE INTO outreach_brands (name, category, also, note, created_at) VALUES (?, ?, ?, ?, NOW())', [$x['name'], $x['cats'][0] ?? '', implode(', ', array_slice($x['cats'], 1, 7)), ''])->rowCount() ? 'added' : 'same']++;
            continue;
        }
        $all = or_cats($b);
        foreach ($x['cats'] as $c) if (!in_array($c, $all, true)) $all[] = $c;
        if (count($all) === count(or_cats($b))) { $n['same']++; continue; }
        q('UPDATE outreach_brands SET category = ?, also = ? WHERE id = ?', [$all[0], implode(', ', array_slice($all, 1, 7)), $b['id']]);
        $n['filled']++;
    }
    $ids = [];
    if ($people) foreach (q('SELECT id, name FROM outreach_brands')->fetchAll() as $b) $ids[or_key($b['name'])] = (int)$b['id'];
    foreach ($people as $k => $l) foreach ($l as $e => [$who, $job]) if (isset($ids[$k])) $n[or_person_add($ids[$k], $who, $job, (string)$e) ? 'people' : 'known']++;
    $say = or_angles();
    foreach ($angles as $c => $l) { $l = array_count_values($l); arsort($l); $say += [$c => (string)array_key_first($l)]; }
    if ($say) or_set('angles', json_encode($say, JSON_UNESCAPED_UNICODE));
    or_log('Brands added from a sheet', null, $n['added'] . ' new, ' . $n['filled'] . ' put under more categories, ' . $n['people'] . ' people');
    db()->commit();
    return $n;
}

/** Saves a person at a brand. Someone already there only gets the boxes that were empty. True when they're new. */
function or_person_add(int $brand, string $name, string $title, string $email): bool
{
    if (q('INSERT IGNORE INTO outreach_people (brand_id, name, title, email, created_at) VALUES (?, ?, ?, ?, NOW())', [$brand, $name, $title, $email])->rowCount()) return true;
    q("UPDATE outreach_people SET name = IF(name = '', ?, name), title = IF(title = '', ?, title) WHERE brand_id = ? AND email = ?", [$name, $title, $brand, $email]);
    return false;
}

/** Brands with nobody saved and nobody written to. One searched without luck is left alone for 90 days. */
function or_feed_brands(): array
{
    $busy = [];
    foreach (q('SELECT brands FROM outreach_contacts')->fetchAll(PDO::FETCH_COLUMN) as $l) foreach (or_brands($l) as $b) $busy[mb_strtolower($b)] = 1;
    $o = [];
    foreach (q('SELECT * FROM outreach_brands b WHERE (tried_on IS NULL OR tried_on < CURDATE() - INTERVAL 90 DAY) AND NOT EXISTS (SELECT 1 FROM outreach_people p WHERE p.brand_id = b.id AND p.email IS NOT NULL) ORDER BY category, name')->fetchAll() as $b) {
        if (!isset($busy[mb_strtolower($b['name'])])) $o[] = ['name' => $b['name'], 'categories' => or_cats($b)];
    }
    return $o;
}

/** What the daily search found: contacts [brand, name, title, email] and none [brands with nobody suitable]. Adds only. */
function or_feed_add(array $in): array
{
    $rows = array_filter(is_array($in['contacts'] ?? null) ? $in['contacts'] : [], 'is_array');
    $none = array_filter(is_array($in['none'] ?? null) ? $in['none'] : [], 'is_string');
    if (count($rows) > 500 || count($none) > 1000) return ['ok' => false, 'error' => 'Send up to 500 contacts at a time.'];
    $ids = [];
    foreach (q('SELECT id, name FROM outreach_brands')->fetchAll() as $b) $ids[or_key($b['name'])] = $b;
    $added = []; $skipped = []; $known = 0; $results = [];
    db()->beginTransaction();
    foreach ($rows as $r) {
        $brand = clean_text($r['brand'] ?? '', 120); $b = $ids[or_key($brand)] ?? null; $e = or_email(clean_text($r['email'] ?? '', 190));
        $why = !$b ? 'not a brand in the ERP' : ($e === '' ? 'not an email address' : (or_blocked($e) !== '' ? 'on the do-not-contact list' : ''));
        if ($why !== '') { $skipped[] = $brand . ': ' . $why; $results[] = 'Skipped: ' . $why; continue; }
        $name = clean_text($r['name'] ?? '', 120); $title = clean_text($r['title'] ?? '', 120);
        if (or_person_add((int)$b['id'], $name, $title, $e)) { $added[] = ['brand' => $b['name'], 'name' => $name, 'title' => $title, 'email' => $e]; $results[] = 'Added'; }
        else { $known++; $results[] = 'Already there'; }
    }
    foreach ($none as $n) if (isset($ids[or_key($n)])) q('UPDATE outreach_brands SET tried_on = CURDATE() WHERE id = ?', [$ids[or_key($n)]['id']]);
    $say = count($added) . (count($added) === 1 ? ' contact' : ' contacts') . ' added';
    or_log('Contacts added automatically', null, $say . ($added ? ': ' . implode(', ', array_map(function ($a) { return $a['brand'] . ' (' . ($a['name'] !== '' ? $a['name'] : $a['email']) . ')'; }, $added)) : ''));
    or_set('feed_seen', date('Y-m-d H:i:s'));
    or_set('feed_last', $say . ($none ? ', nobody suitable at ' . count($none) . (count($none) === 1 ? ' brand' : ' brands') : ''));
    db()->commit();
    return ['added' => $added, 'already_there' => $known, 'skipped' => $skipped, 'results' => $results, 'left' => count(or_feed_brands())];
}

/** The spelling already here for a typed brand and category, so "Cafe X" doesn't become a second "Café X". */
function or_known(string $brand, string $cat): array
{
    $brand = mb_substr(trim(str_replace(',', ' ', $brand)), 0, 120);
    $cat = mb_substr(trim(str_replace(',', ' ', $cat)), 0, 60);
    foreach (q('SELECT name, category, also FROM outreach_brands ORDER BY id DESC')->fetchAll() as $b) {
        if (or_key($brand) !== '' && or_key($b['name']) === or_key($brand)) $brand = $b['name'];
        foreach (or_cats($b) as $c) if (or_key($c) === or_key($cat)) $cat = $c;
    }
    return [$brand, $cat];
}

/**
 * Saves a brand and its people from the edit page. $have is who is saved now, $f what was typed (new people have keys that aren't ids).
 * Emails that haven't gone out follow the change and lose their approval. Returns ['error' => …] or ['say' => …, 'warn' => bool].
 */
function or_brand_save(array $b, array $have, array $f): array
{
    $spell = []; $keys = [];
    foreach (q('SELECT id, name, category, also FROM outreach_brands')->fetchAll() as $x) {
        if ((int)$x['id'] !== (int)$b['id']) $keys[or_key($x['name'])] = $x['name'];
        foreach (or_cats($x) as $c) $spell += [or_key($c) => $c];
    }
    $cat = function (string $c) use ($spell): string { $c = mb_substr(trim(str_replace([',', '|'], ' ', $c)), 0, 60); return $c === '' || $c === '+' ? '' : ($spell[or_key($c)] ?? $c); };
    $k = or_key($f['name']);
    if ($k === '') return ['error' => 'Type the brand’s name.'];
    if (isset($keys[$k])) return ['error' => $keys[$k] . ' is already in the list. Each brand can be there only once.'];
    if ($f['category'] === '+' && $cat($f['category_new']) === '') return ['error' => 'Type the new category’s name.'];
    $cats = array_values(array_unique(array_filter(array_map($cat, array_merge([$f['category'] === '+' ? $f['category_new'] : $f['category']], $f['also'], [$f['also_new']])), 'strlen')));
    if (count($cats) > 8) return ['error' => 'Choose up to 7 other categories.'];
    if (mb_strlen(implode(', ', array_slice($cats, 1))) > 500) return ['error' => 'Those category names are too long together. Untick one or two.'];
    $seen = []; $people = [];
    foreach ($f['people'] as $i => $p) {
        $who = $p['name'] !== '' ? $p['name'] : ($p['email'] !== '' ? $p['email'] : 'One contact');
        $e = or_email($p['email']);
        if ($p['email'] !== '' && $e === '') return ['error' => $who . ': that email address doesn’t look right.'];
        if ($e === '' && $p['phone'] === '') return ['error' => $who . ' needs an email or a phone number.' . (isset($have[$i]) ? ' To take them off, use “Remove this contact”.' : '')];
        foreach (or_brands($p['phone']) as $t) if (!preg_match('/^[+\d\s().\/-]+(\s*(ext|x)\.?\s*\d{1,6})?$/i', $t) || strlen(preg_replace('/\D/', '', $t)) < 6 || strlen(preg_replace('/\D/', '', $t)) > 20) return ['error' => $who . ': “' . $t . '” doesn’t look like a phone number.'];
        if ($e !== '' && isset($seen[$e])) return ['error' => $e . ' is there twice.'];
        if ($e !== '') $seen[$e] = 1;
        $people[$i] = ['name' => $p['name'], 'title' => $p['title'], 'email' => $e === '' ? null : $e, 'phone' => implode(', ', or_brands($p['phone']))];
    }
    // The written emails for this brand
    $old = mb_strtolower($b['name']); $mine = [];
    foreach (q('SELECT * FROM outreach_contacts ORDER BY id')->fetchAll() as $c) if (in_array($old, array_map('mb_strtolower', or_brands($c['brands'])), true)) {
        $c['new_brands'] = implode(', ', array_map(function ($x) use ($old, $f) { return mb_strtolower($x) === $old ? $f['name'] : $x; }, or_brands($c['brands'])));
        if (mb_strlen($c['new_brands']) > 400) return ['error' => 'That name is too long for an email that covers several brands. Use a shorter one.'];
        $mine[] = $c;
    }
    db()->beginTransaction();
    q('UPDATE outreach_brands SET name = ?, category = ?, also = ?, note = ? WHERE id = ?', [$f['name'], $cats[0] ?? '', implode(', ', array_slice($cats, 1)), $f['note'], $b['id']]);
    foreach ($have as $i => $p) if (isset($people[$i]) && $people[$i]['email'] !== $p['email']) q('UPDATE outreach_people SET email = NULL WHERE id = ?', [$i]); // so two people can swap addresses
    foreach ($people as $i => $p) {
        if (isset($have[$i])) q('UPDATE outreach_people SET name = ?, title = ?, email = ?, phone = ? WHERE id = ?', array_merge(array_values($p), [$i]));
        else q('INSERT INTO outreach_people (brand_id, name, title, email, phone, created_at) VALUES (?, ?, ?, ?, ?, NOW())', array_merge([$b['id']], array_values($p)));
    }
    $n = 0; $check = 0; $clash = 0; $held = 0;
    foreach ($mine as $c) {
        $set = $c['new_brands'] === $c['brands'] ? [] : ['brands' => $c['new_brands']];
        if (!in_array($c['status'], ['Draft', 'Backup', 'Held'], true) || $c['sent_at']) { // sent, or being sent: only the brand's name on the record changes
            if ($set) or_update((int)$c['id'], $set);
            continue;
        }
        $a = or_artist((int)$c['artist_id']);
        foreach ($have as $i => $p) if (isset($people[$i]) && $p['email'] !== null && $p['email'] === $c['email']) {
            $new = $people[$i];
            if ($new['email'] !== null && $new['email'] !== $p['email']) {
                if (q('SELECT COUNT(*) FROM outreach_contacts WHERE artist_id = ? AND email = ? AND id <> ?', [$c['artist_id'], $new['email'], $c['id']])->fetchColumn()) $clash++;
                else $set['email'] = $new['email'];
            }
            // The greeting follows, unless another first name was typed for this email
            $was = $p['name'] !== '' ? preg_split('/\s+/u', $p['name'])[0] : or_guess($p['email'], $b['name'])[0];
            if ($new['name'] !== $p['name'] && $new['name'] !== '' && $c['first_name'] === $was) $set['first_name'] = preg_split('/\s+/u', $new['name'])[0];
        }
        if (!isset($set['first_name']) && isset($set['brands']) && $c['first_name'] === $b['name'] . ' team') $set['first_name'] = mb_substr($f['name'] . ' team', 0, 120);
        if ($c['category'] !== '' && $cats && !in_array($c['category'], $cats, true) && in_array($c['category'], or_cats($b), true)) $set['category'] = $cats[0];
        if (!$set) continue;
        $text = or_write($c, $a);
        if ($c['body'] === $text['body'] && $c['subject'] === $text['subject']) $set += or_write($set + $c, $a);
        elseif (array_diff_key($set, ['email' => 1, 'category' => 1])) $check++; // edited by hand, so the wording is left alone
        $set['approved'] = 0;
        $no = or_wont($a, ($set['brands'] ?? $c['brands']) . ' ' . ($set['category'] ?? $c['category']));
        if ($no !== '' && $c['status'] !== 'Held') { $set += ['status' => 'Held', 'note' => $a['name'] . ' won’t do ' . $no . '.']; $held++; }
        if (or_update((int)$c['id'], $set, $c['status'])) { $n++; or_log('Details changed', $set + $c); }
    }
    or_log('Brand edited', null, $f['name'] . ($f['name'] !== $b['name'] ? ' (was ' . $b['name'] . ')' : ''));
    db()->commit();
    return ['warn' => $check + $clash + $held > 0, 'say' => $f['name'] . ' is saved.' . ($n ? ' ' . $n . ($n === 1 ? ' unsent email was' : ' unsent emails were') . ' updated to match. Please read and approve ' . ($n === 1 ? 'it' : 'them') . ' again.' : '')
        . ($check ? ' You had edited the wording of ' . $check . ', so check the names in ' . ($check === 1 ? 'it' : 'them') . '.' : '') . ($held ? ' ' . $held . ' stopped, because the artist won’t do this kind of brand.' : '')
        . ($clash ? ' ' . $clash . ' kept the old address, because the new one already has an email for that artist.' : '')];
}

/** Lists a brand that's already here under one more category. */
function or_brand_link(string $name, string $cat): void
{
    $b = q('SELECT * FROM outreach_brands WHERE name = ?', [$name])->fetch();
    $all = $b ? or_cats($b) : [];
    if (!$b || $cat === '' || in_array($cat, $all, true)) return;
    $all[] = $cat;
    q('UPDATE outreach_brands SET category = ?, also = ? WHERE id = ?', [$all[0], mb_substr(implode(', ', array_slice($all, 1)), 0, 500), $b['id']]);
}

/** Adds one person at one brand. Returns 'added', 'joined' (the person gets this brand too), or 'known'. */
function or_add(array $a, string $brand, string $cat, string $name, string $email): string
{
    $brand = mb_substr(trim(str_replace(',', ' ', $brand)), 0, 120);
    or_brand_add($brand, $cat);
    $c = q('SELECT * FROM outreach_contacts WHERE artist_id = ? AND email = ?', [$a['id'], $email])->fetch();
    if ($c) {
        $have = or_brands($c['brands']);
        if (in_array(mb_strtolower($brand), array_map('mb_strtolower', $have), true)) return 'known';
        if (!in_array($c['status'], ['Draft', 'Backup'], true) || $c['approved'] || mb_strlen($c['brands'] . ', ' . $brand) > 400) return 'known';
        // Only rewrite an email nobody has edited
        $same = $c['body'] === or_write($c, $a)['body'];
        $c['brands'] .= ', ' . $brand;
        or_update((int)$c['id'], ['brands' => $c['brands']] + ($same ? or_write($c, $a) : []));
        return $same ? 'joined' : 'joined_edited';
    }
    [$first, $note] = $name !== '' ? [preg_split('/\s+/u', $name)[0], ''] : or_guess($email, $brand);
    $taken = false; // one person per brand at a time; the others wait as backups
    foreach (q("SELECT brands FROM outreach_contacts WHERE artist_id = ? AND status NOT IN ('Bounced','No reply','Do not contact')", [$a['id']])->fetchAll(PDO::FETCH_COLUMN) as $b) if (in_array(mb_strtolower($brand), array_map('mb_strtolower', or_brands($b)), true)) $taken = true;
    $no = or_wont($a, $brand . ' ' . $cat);
    $dnc = or_blocked($email);
    $c = ['artist_id' => (int)$a['id'], 'brands' => $brand, 'category' => mb_substr($cat, 0, 60), 'first_name' => mb_substr($first, 0, 120), 'email' => $email];
    $c += or_write($c, $a);
    $c['status'] = $dnc !== '' ? 'Do not contact' : ($no !== '' ? 'Held' : ($taken ? 'Backup' : 'Draft'));
    $c['note'] = trim($dnc !== '' ? 'On the do-not-contact list.' : ($no !== '' ? $a['name'] . ' won’t do ' . $no . '.' : ($taken ? 'Someone else at this brand comes first. ' : '') . $note));
    or_insert($c);
    return 'added';
}

function or_insert(array $c): int
{
    $c += ['body' => ''];
    q('INSERT INTO outreach_contacts (' . implode(', ', array_keys($c)) . ', created_at) VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ', NOW())', array_values($c));
    return (int)db()->lastInsertId();
}

/** When one person doesn't work out, the next at that brand becomes a draft to approve. */
function or_next_backup(array $c): void
{
    $mine = array_map('mb_strtolower', or_brands($c['brands']));
    foreach (q("SELECT * FROM outreach_contacts WHERE artist_id = ? AND status = 'Backup' ORDER BY id", [$c['artist_id']])->fetchAll() as $x) {
        if (!array_intersect($mine, array_map('mb_strtolower', or_brands($x['brands'])))) continue;
        or_update((int)$x['id'], ['status' => 'Draft', 'approved' => 0, 'note' => 'Next person to try: ' . $c['email'] . ' didn’t work out.']);
        return;
    }
}

// ---------- a run: check replies, then send ----------

function or_hours(): bool
{
    $h = (int)date('G');
    return (int)date('N') <= 5 && $h >= (int)or_get('from') && $h < (int)or_get('until');
}

/** Called every few minutes by the script. Says whether there's anything to do, and which threads to check first. */
function or_hello(array $in): array
{
    or_set('seen', date('Y-m-d H:i:s'));
    foreach (['mailbox' => 190, 'version' => 10] as $k => $n) if (or_get($k) !== clean_text($in[$k] ?? '', $n)) or_set($k, clean_text($in[$k] ?? '', $n));
    $sig = empty($in['signature']) ? '0' : '1';
    if (or_get('signature') !== $sig) or_set('signature', $sig);
    // Never risk sending twice: anything interrupted waits for the owner
    foreach (q("SELECT * FROM outreach_contacts WHERE status = 'Sending' AND job_at < NOW() - INTERVAL 15 MINUTE")->fetchAll() as $c) {
        if (or_update((int)$c['id'], ['status' => 'Held', 'approved' => 0, 'note' => 'Stopped while sending. Look in the outreach Sent folder before trying again.'], 'Sending')) or_log('Held', $c, 'Stopped while sending', (bool)$c['test']);
    }
    $live = or_live();
    $wanted = or_get('wanted') === '1' || !empty($in['now']);
    if (!$wanted && (!$live || (or_get('checked') !== '' && strtotime(or_get('checked')) > time() - 3300))) return ['go' => false];
    $run = (int)or_get('run') + 1;
    or_set('run', (string)$run);
    or_set('run_at', date('Y-m-d H:i:s'));
    or_set('run_sends', !$live || or_hours() ? '1' : '0');
    or_set('checked', date('Y-m-d H:i:s'));
    or_set('last', '');
    if (or_get('wanted') === '1') or_set('wanted', '0');
    // Someone may still answer after the last follow-up, so those are checked for another 60 days
    $check = [];
    foreach (q("SELECT * FROM outreach_contacts WHERE test = ? AND thread_id <> '' AND (status = 'Emailed' OR (status = 'No reply' AND sent_at > NOW() - INTERVAL 100 DAY)) ORDER BY id", [$live ? 0 : 1])->fetchAll() as $c) {
        $check[] = ['id' => (int)$c['id'], 'email' => $c['email'], 'thread' => $c['thread_id'], 'message' => $c['message_id'], 'since' => strtotime($c['sent_at']), 'sent' => 1 + (int)$c['followups'], 'late' => $c['status'] === 'No reply'];
    }
    return ['go' => true, 'run' => $run, 'live' => $live, 'check' => $check];
}

/** What the script found in one thread. Returns the alert to send, if any. */
function or_found(int $run, array $in): array
{
    $c = or_contact((int)($in['id'] ?? 0));
    if (!$c || $run !== (int)or_get('run') || !in_array($c['status'], ['Emailed', 'No reply'], true)) return [];
    $st = is_string($in['status'] ?? null) ? $in['status'] : '';
    if ($st === '') { or_update((int)$c['id'], ['checked_run' => $run]); return []; }
    if (!in_array($st, ['Replied', 'Bounced', 'You took over'], true) || ($c['status'] === 'No reply' && $st !== 'Replied')) return [];
    $test = (bool)$c['test'];
    $ours = $st === 'Bounced' && !empty($in['ours']);
    $note = $st === 'Replied' ? 'Reply from ' . clean_text($in['from'] ?? '', 190) : ($st === 'Bounced' ? ($ours ? 'Blocked because of your domain’s email settings (SPF, DKIM or DMARC), not a wrong address. Sending is paused.' : 'Not delivered. Check the address.') : 'You wrote in this thread yourself, so follow-ups stopped.');
    $when = (int)($in['when'] ?? 0);
    $link = clean_text($in['link'] ?? '', 300);
    or_update((int)$c['id'], ['status' => $st, 'next_at' => null, 'note' => $note, 'reply_at' => $when > 0 ? date('Y-m-d H:i:s', $when) : null,
        'reply_text' => $st === 'Replied' ? clean_text($in['text'] ?? '', 3000) : null, 'reply_link' => strpos($link, 'https://mail.google.com/') === 0 ? $link : '', 'checked_run' => $run]);
    or_log($st, $c, $c['brands'], $test);
    if ($ours) { or_set('paused', '1'); or_log('Paused', null, 'Emails were blocked because of the domain’s SPF, DKIM or DMARC settings.', $test); }
    elseif ($st === 'Bounced') or_next_backup($c);
    if ($st !== 'Replied') return [];
    return ['to' => or_get('inbox'), 'subject' => 'Reply from ' . $c['brands'] . ' about ' . $c['artist'],
        'text' => $c['first_name'] . ' (' . $c['email'] . ') replied. Follow-ups have stopped.' . "\n\n" . clean_text($in['text'] ?? '', 600) . "\n\nOpen it in the ERP: Outreach, then Replies."];
}

/** The next email to send in this run, or why there isn't one. */
function or_next(int $run): array
{
    $live = or_live();
    if ($run < 1 || $run !== (int)or_get('run') || strtotime(or_get('run_at')) < time() - 1500) return ['done' => 'This run is over.'];
    if (or_paused()) return ['done' => 'Sending is paused.'];
    if (or_get('run_sends') !== '1' || ($live && !or_hours())) return ['done' => 'Outside sending hours: replies were checked, nothing was sent.'];
    if ($live && or_sent_today() >= (int)or_get('cap')) return ['done' => 'Today’s limit is reached.'];
    if (or_email(or_get('inbox')) === '') return ['done' => 'Add your test and alert inbox in Outreach settings.'];
    $texts = q('SELECT n, body FROM outreach_followups')->fetchAll(PDO::FETCH_KEY_PAIR);

    // 1. Follow-ups that are due, only where replies were checked in this same run
    foreach (q("SELECT * FROM outreach_contacts WHERE status = 'Emailed' AND test = ? AND checked_run = ? AND last_run <> ?" . ($live ? ' AND next_at <= CURDATE()' : '') . ' ORDER BY next_at, id', [$live ? 0 : 1, $run, $run])->fetchAll() as $c) {
        $n = (int)$c['followups'] + 1;
        if (or_blocked($c['email']) !== '') { or_update((int)$c['id'], ['status' => 'Do not contact', 'next_at' => null], 'Emailed'); continue; }
        if ($n > (int)or_get('max') || trim($texts[$n] ?? '') === '') {
            if (or_update((int)$c['id'], ['status' => 'No reply', 'next_at' => null, 'note' => ''], 'Emailed')) { or_log('No reply', $c, $c['brands'], (bool)$c['test']); or_next_backup($c); }
            continue;
        }
        $a = or_artist((int)$c['artist_id']);
        if ($job = or_job($c, $a, 'follow', 'Re: ' . $c['subject'], or_fill($texts[$n], $c, $a), $run, $live)) return $job;
    }

    // 2. New emails the owner approved
    foreach (q("SELECT * FROM outreach_contacts WHERE status = 'Draft' AND approved = 1 ORDER BY id")->fetchAll() as $c) {
        $did = $live ? (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE artist_id = ? AND test = 0 AND sent_at >= CURDATE()", [$c['artist_id']])->fetchColumn()
            : (int)q('SELECT COUNT(*) FROM outreach_contacts WHERE artist_id = ? AND test = 1 AND last_run = ? AND followups = 0', [$c['artist_id'], $run])->fetchColumn();
        if ($did >= (int)or_get('per_artist')) continue;
        $no = or_problem($c);
        if ($no !== '') { or_update((int)$c['id'], ['status' => or_blocked($c['email']) !== '' ? 'Do not contact' : 'Held', 'approved' => 0, 'note' => $no], 'Draft'); continue; }
        if ($job = or_job($c, or_artist((int)$c['artist_id']), 'first', $c['subject'], $c['body'], $run, $live)) return $job;
    }
    return ['done' => ''];
}

/** Why this first email can't go, or ''. */
function or_problem(array $c): string
{
    if (or_email($c['email']) === '' || trim($c['subject']) === '' || trim($c['body']) === '') return 'The email address, subject or text is missing.';
    if (preg_match('/\{\w+\}/', $c['subject'] . $c['body'])) return 'The text still has a {field} that isn’t filled in.';
    if (or_blocked($c['email']) !== '') return 'On the do-not-contact list.';
    if (q("SELECT COUNT(*) FROM outreach_contacts WHERE email = ? AND id <> ? AND status IN ('Sending','Emailed','Replied','You took over')", [$c['email'], $c['id']])->fetchColumn()) return 'You are already talking to this person about another artist.';
    return '';
}

function or_job(array $c, array $a, string $kind, string $subject, string $body, int $run, bool $live): ?array
{
    $job = bin2hex(random_bytes(16));
    if (!or_update((int)$c['id'], ['status' => 'Sending', 'job' => $job, 'job_kind' => $kind, 'job_at' => date('Y-m-d H:i:s'), 'last_run' => $run, 'test' => $live ? 0 : 1], $kind === 'first' ? 'Draft' : 'Emailed')) return null;
    if (!$live) {
        $subject = preg_replace('/^(Re: )?/', '$1[TEST] ', $subject, 1);
        $body = '(Test. In live mode this goes to ' . $c['email'] . ")\n\n" . $body;
    }
    return ['job' => $job, 'kind' => $kind, 'live' => $live, 'to' => $live ? $c['email'] : or_get('inbox'), 'contact' => $c['email'], 'from_name' => or_get('name'), 'subject' => $subject, 'text' => $body, 'links' => or_links($a),
        'thread' => $kind === 'follow' ? $c['thread_id'] : '', 'message' => $kind === 'follow' ? $c['message_id'] : '', 'check_old' => $live && $kind === 'first' && !$c['repeat_ok']];
}

/** The script reports how one email went. */
function or_result(array $in): void
{
    $job = is_string($in['job'] ?? null) ? $in['job'] : '';
    $c = preg_match('/^[0-9a-f]{32}$/', $job) ? q('SELECT * FROM outreach_contacts WHERE job = ?', [$job])->fetch() : null;
    if (!$c || !in_array($c['status'], ['Sending', 'Held'], true)) return;
    $id = (int)$c['id'];
    $test = (bool)$c['test'];
    if (!empty($in['skipped'])) {
        or_update($id, ['status' => 'Held', 'approved' => 0, 'job' => '', 'note' => 'Already emailed before (last on ' . clean_text($in['skipped'], 20) . ').']);
        or_log('Held', $c, 'Already emailed before', $test);
        return;
    }
    if (empty($in['ok'])) {
        or_update($id, ['status' => 'Held', 'approved' => 0, 'job' => '', 'note' => mb_substr('Gmail didn’t send it: ' . clean_text($in['error'] ?? '', 300), 0, 500)]);
        or_log('Not sent', $c, clean_text($in['error'] ?? '', 300), $test);
        return;
    }
    $o = ['status' => 'Emailed', 'approved' => 0, 'job' => '', 'note' => '', 'next_at' => date('Y-m-d', strtotime('+' . (int)or_get('gap') . ' days'))];
    if ($c['job_kind'] === 'first') $o += ['sent_at' => date('Y-m-d H:i:s'), 'followups' => 0, 'thread_id' => clean_text($in['thread'] ?? '', 60), 'message_id' => clean_text($in['message'] ?? '', 250)];
    else $o += ['followups' => (int)$c['followups'] + 1];
    or_update($id, $o);
    or_log($c['job_kind'] === 'first' ? 'First email' : 'Follow-up ' . $o['followups'], $c, $c['brands'], $test);
}

function or_sent_today(): int
{
    return (int)q("SELECT COUNT(*) FROM outreach_log WHERE test = 0 AND at >= CURDATE() AND (what = 'First email' OR what LIKE 'Follow-up%')")->fetchColumn();
}

/** Test results are cleared and every approval is taken off, so nothing goes to a brand until it's approved again. */
function or_go_live(): void
{
    db()->beginTransaction();
    q("UPDATE outreach_contacts SET status = 'Draft', note = '', test = 0, sent_at = NULL, followups = 0, next_at = NULL, reply_at = NULL, reply_text = NULL, reply_link = '', thread_id = '', message_id = '', job = '', last_run = 0, checked_run = 0 WHERE test = 1");
    q("UPDATE outreach_contacts SET status = 'Backup', note = 'Someone else at this brand comes first.' WHERE status = 'Draft' AND note LIKE 'Next person to try%'");
    q('UPDATE outreach_contacts SET approved = 0');
    or_set('run', (string)((int)or_get('run') + 1)); // ends any test run in progress
    or_set('wanted', '0');
    or_set('mode', 'LIVE');
    or_log('Went live');
    db()->commit();
}

// ---------- the copy from the Google Sheet ----------

/** Adds what the ERP doesn't have yet. It never changes or removes anything already here. */
function or_import(array $in): array
{
    $n = ['artists' => 0, 'contacts' => 0, 'brands' => 0];
    $rows = function (string $k) use ($in): array { return array_slice(array_filter(is_array($in[$k] ?? null) ? $in[$k] : [], 'is_array'), 0, 5000); };
    $t = function (array $r, string $k, int $max = 500): string { return clean_text($r[$k] ?? '', $max); };
    db()->beginTransaction();
    $s = is_array($in['settings'] ?? null) ? $in['settings'] : [];
    foreach (['inbox', 'name', 'first', 'role', 'per_artist', 'gap', 'max', 'cap', 'from', 'until', 'intro', 'subject'] as $k) {
        $have = q('SELECT COUNT(*) FROM erp_settings WHERE k = ?', ['outreach_' . $k])->fetchColumn();
        $v = $t($s, $k, 5000);
        if ($k === 'inbox') $v = or_email($v);
        if (in_array($k, ['per_artist', 'gap', 'max', 'cap', 'from', 'until'], true) && !preg_match('/^\d{1,3}$/', $v)) $v = '';
        if (!$have && $v !== '') or_set($k, $v);
    }
    foreach ($rows('artists') as $r) {
        if ($t($r, 'name', 120) === '') continue;
        $n['artists'] += q('INSERT IGNORE INTO outreach_artists (name, first_name, she, her, act, instagram, youtube, ig_url, yt_url, audience, past, fit, wont_do) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$t($r, 'name', 120), $t($r, 'first_name', 60), $t($r, 'she', 10) ?: 'they', $t($r, 'her', 10) ?: 'them', $t($r, 'act', 80), $t($r, 'instagram', 80), $t($r, 'youtube', 80),
                or_url($t($r, 'ig_url', 250)) ? $t($r, 'ig_url', 250) : '', or_url($t($r, 'yt_url', 250)) ? $t($r, 'yt_url', 250) : '', $t($r, 'audience'), $t($r, 'past'), $t($r, 'fit'), $t($r, 'wont_do', 250)])->rowCount();
    }
    foreach ($rows('followups') as $r) if ((int)($r['n'] ?? 0) >= 1 && (int)$r['n'] <= 10 && $t($r, 'body', 3000) !== '') q('INSERT IGNORE INTO outreach_followups (n, body) VALUES (?, ?)', [(int)$r['n'], $t($r, 'body', 3000)]);
    foreach ($rows('block') as $r) if (($v = ltrim(mb_strtolower($t($r, 'value', 190)), '@')) !== '') q('INSERT IGNORE INTO outreach_block (value, why, created_at) VALUES (?, ?, NOW())', [$v, $t($r, 'why', 250)]);
    foreach ($rows('brands') as $r) $n['brands'] += or_brand_add($t($r, 'name', 120), $t($r, 'category', 60), $t($r, 'note')) ? 1 : 0;
    $ids = q('SELECT LOWER(name), id FROM outreach_artists')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows('contacts') as $r) {
        $a = $ids[mb_strtolower($t($r, 'artist', 120))] ?? 0;
        $email = or_email($t($r, 'email', 190));
        if (!$a || $email === '' || q('SELECT COUNT(*) FROM outreach_contacts WHERE artist_id = ? AND email = ?', [$a, $email])->fetchColumn()) continue;
        // The sheet only ever sent tests, so a contact it "emailed" starts again as a draft
        $st = in_array($r['status'] ?? '', ['Backup', 'Held', 'Do not contact'], true) ? $r['status'] : 'Draft';
        $next = strpos($t($r, 'note'), 'Next person to try') === 0;
        or_insert(['artist_id' => (int)$a, 'brands' => $t($r, 'brands', 400), 'category' => $t($r, 'category', 60), 'first_name' => $t($r, 'first_name', 120), 'email' => $email, 'subject' => $t($r, 'subject', 250), 'body' => $t($r, 'body', 5000),
            'status' => $next ? 'Backup' : $st, 'note' => $next || !empty($r['tested']) ? '' : $t($r, 'note')]);
        foreach (or_brands($t($r, 'brands', 400)) as $b) or_brand_add($b, $t($r, 'category', 60));
        $n['contacts']++;
    }
    or_log('Copied from the sheet', null, $n['contacts'] . ' contacts, ' . $n['brands'] . ' brands');
    db()->commit();
    return $n;
}

// ---------- shared bits of the pages ----------

/** The script checks in every 5 minutes, so an hour of silence means something is wrong. */
function or_connected(): bool
{
    return or_get('key') !== '' && or_get('seen') !== '' && strtotime(or_get('seen')) > time() - 3600;
}

function or_chip(array $c): string
{
    $k = ['Emailed' => 'part', 'Sending' => 'part', 'Replied' => 'paid', 'You took over' => 'paid', 'Bounced' => 'overdue', 'Do not contact' => 'overdue'][$c['status']] ?? 'draft';
    $l = $c['status'];
    if ($l === 'Draft') { $l = $c['approved'] ? 'Approved' : 'To approve'; if ($c['approved']) $k = 'paid'; }
    return '<span class="chip s-' . $k . '">' . h($l) . '</span>';
}

function or_state_card(): string
{
    $pause = '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="pause"><button class="btn sm" type="submit">' . (or_paused() ? 'Start sending again' : 'Pause') . '</button></form>';
    $kind = 'info';
    if (or_get('key') === '') return '<div class="flash warn">The outreach Gmail isn’t connected yet, so nothing can be sent. <a href="' . h(url('outreach_settings')) . '">Connect it in Settings</a></div>';
    if (!or_connected()) { $kind = 'err'; $t = or_get('seen') === '' ? 'Waiting for the outreach Gmail to connect. Nothing is sent until then.' : 'Nothing heard from the outreach Gmail since ' . date('j M, H:i', strtotime(or_get('seen'))) . '. Nothing is being sent. In the outreach Apps Script, choose “connect” and click Run.'; }
    elseif (or_paused()) { $kind = 'warn'; $t = 'Paused. Nothing is sent. Replies are still checked.'; }
    elseif (!or_live()) $t = 'Test mode: every email goes to ' . or_get('inbox') . ', never to a brand. Each test run counts as a week passing.';
    else { $kind = 'ok'; $t = 'Live from ' . or_get('mailbox') . '. Sends Monday to Friday, ' . or_get('from') . ':00 to ' . or_get('until') . ':00.'; }
    if (or_get('wanted') === '1') $t .= ' A run is waiting to start.';
    elseif (or_get('checked') !== '') $t .= ' Last run ' . date('j M, H:i', strtotime(or_get('checked'))) . (or_get('last') !== '' ? ': ' . or_get('last') : '.');
    return '<div class="flash ' . $kind . ' or-state"><span>' . h($t) . '</span>' . $pause . '</div>';
}

/** Adds the website's artists, and fills only the empty boxes of anyone already here. [added, filled] */
function or_add_roster(): array
{
    require_once __DIR__ . '/outreach_roster.php';
    $n = [0, 0];
    $cols = ['first_name', 'act', 'instagram', 'ig_url', 'youtube', 'yt_url'];
    foreach (OR_ROSTER as $r) {
        $v = array_combine($cols, array_slice($r, 1));
        $a = q('SELECT * FROM outreach_artists WHERE name = ?', [$r[0]])->fetch();
        if (!$a) {
            $n[0] += q('INSERT IGNORE INTO outreach_artists (name, ' . implode(', ', $cols) . ') VALUES (?, ?, ?, ?, ?, ?, ?)', $r)->rowCount();
            continue;
        }
        $v = array_filter($v, function ($x, $k) use ($a) { return $x !== '' && $a[$k] === ''; }, ARRAY_FILTER_USE_BOTH);
        if (!$v) continue;
        q('UPDATE outreach_artists SET ' . implode(' = ?, ', array_keys($v)) . ' = ? WHERE id = ?', array_merge(array_values($v), [$a['id']]));
        $n[1]++;
    }
    return $n;
}
