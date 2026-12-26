<?php
declare(strict_types=1);

/*
 * Brand outreach. Brands and artists are two separate lists. An outreach (a row in outreach_contacts) is one email about
 * one artist to one brand: one person in To, everyone else there in CC. The owner starts it and sends each follow-up.
 * The rules live here. The emails themselves are sent and read by a small script inside the outreach Gmail
 * account, which asks api/outreach.php what to do. In TEST mode a brand's address is never handed to it.
 */

const OR_STATUSES = ['Planned', 'Draft', 'Sending', 'Emailed', 'Replied', 'You took over', 'No reply', 'Bounced', 'Held', 'Do not contact'];
const OR_DEFAULTS = ['angles' => '', 'mode' => 'TEST', 'paused' => '0', 'inbox' => '', 'name' => '', 'first' => '', 'role' => 'founder', 'gap' => '7', 'max' => '4', 'cap' => '30', 'from' => '10', 'until' => '17',
    'subject' => '{artist} x {brand}', 'intro' => '', 'key' => '', 'seen' => '', 'mailbox' => '', 'signature' => '', 'version' => '', 'wanted' => '0', 'run' => '0', 'run_at' => '', 'checked' => '', 'last' => '', 'feed_key' => '', 'feed_seen' => '', 'feed_last' => '', 'reminded' => '', 'counts_at' => '', 'counts_seen' => '', 'line_excl' => '', 'line_other' => '', 'line_pdf' => ''];
const OR_TOOLS = ['Apollo', 'Lusha', 'Hunter', 'FullEnrich', 'Web research']; // who can find a contact, as written in the sheet
const OR_SCRIPT = 13; // the Gmail script that knows about CC, the artist's profile PDF, and linking names
const OR_SITE = ['Circulr Entertainment', 'https://circulrentertainment.com/'];
const OR_ROUND = 6;   // live emails per 5-minute round, so they don't all leave at once
const OR_GENDERS = ['female' => ['Woman', 'she', 'her'], 'male' => ['Man', 'he', 'him'], 'other' => ['Non-binary or a group', 'they', 'them']];
const OR_FIELDS = ['first', 'artist', 'artistFirst', 'brand', 'category', 'act', 'fit', 'reach', 'audience', 'past', 'she', 'her', 'their', 'me', 'role', 'manage', 'attached'];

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
    return q('SELECT c.*, c.artist_name artist FROM outreach_contacts c WHERE c.id = ?', [$id])->fetch() ?: null;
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

/** A category in small letters for the middle of a sentence, keeping short forms such as FMCG and OTT. */
function or_low(string $s): string
{
    return preg_replace_callback('/\S+/u', function ($m) { return preg_match('/^[A-Z]{2,}$/', $m[0]) ? $m[0] : mb_strtolower($m[0]); }, $s);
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
    return ['first' => $c['first_name'], 'artist' => $a['name'], 'artistFirst' => $a['first_name'] ?: $a['name'], 'brand' => or_list(or_brands($c['brands'])), 'category' => or_low($c['category']), 'act' => $a['act'],
        'fit' => str_replace('{category}', or_low($c['category']), $a['fit']), 'reach' => $reach ? $has . implode(' and ', $reach) . '.' : '', 'audience' => $a['audience'], 'past' => or_past($a, $c),
        'she' => $a['she'], 'her' => $a['her'], 'their' => ['her' => 'her', 'him' => 'his'][$a['her']] ?? 'their', 'me' => or_get('first'), 'role' => or_get('role')];
}

/**
 * Past brand work, one entry for each brand: "Blinkit: Food, Quick commerce; Airtel: Telecom". Returns [[words, [categories]]].
 * The words are a brand's name, or a whole sentence that starts with He, She or They.
 */
function or_past_list(string $s): array
{
    $o = [];
    foreach (preg_split('/[;\r\n]+/', $s) as $x) {
        $i = strrpos($x, ':');
        $w = trim(preg_replace('/\s+/u', ' ', $i === false ? $x : substr($x, 0, $i)));
        if ($w !== '') $o[] = [$w, $i === false ? [] : or_brands(substr($x, $i + 1))];
    }
    return $o;
}

function or_past_text(array $l, string $sep = '; '): string
{
    return implode($sep, array_map(function ($x) { return $x[0] . ($x[1] ? ': ' . implode(', ', $x[1]) : ''); }, $l));
}

/** The past-work sentence for this email: only brands in its category, and never the brand being written to. */
function or_past(array $a, array $c): string
{
    $to = array_map('or_key', or_brands($c['brands'])); $cat = or_key($c['category']);
    $names = []; $own = [];
    foreach ($cat === '' ? [] : or_past_list($a['past']) as [$w, $cats]) {
        if (!in_array($cat, array_map('or_key', $cats), true)) continue;
        $k = or_key($w);
        if (preg_match('/^(he|she|they)\s/i', $w)) {
            foreach ($to as $t) if (strlen($t) > 2 && strpos($k, $t) !== false) continue 2;
            $own[] = rtrim($w, '.') . '.';
            continue;
        }
        foreach ($to as $t) if ($t !== '' && ($t === $k || (min(strlen($t), strlen($k)) > 3 && (strpos($t, $k) === 0 || strpos($k, $t) === 0)))) continue 2;
        $names[] = $w;
    }
    if ($names) array_unshift($own, ($a['she'] === 'they' ? 'They have' : ucfirst($a['she']) . ' has') . ' worked with ' . or_list($names) . '.');
    return implode(' ', $own);
}

/** Past work that no email can mention: [brands with no category, categories that aren't on the list]. */
function or_past_check(string $s): array
{
    static $have = null;
    if ($have === null) $have = array_flip(array_map('or_key', or_all_cats()));
    $o = [[], []];
    foreach (or_past_list($s) as [$w, $cats]) {
        if (!$cats) $o[0][] = $w;
        foreach ($cats as $c) if (!isset($have[or_key($c)])) $o[1][$c] = $c;
    }
    return $o;
}

function or_fill(string $t, array $c, array $a): string
{
    $v = or_values($c, $a);
    $t = str_replace(['{manage}', '{attached}'], [or_get(empty($a['is_exclusive']) ? 'line_other' : 'line_excl'), pf_state($a) === 'none' ? '' : or_get('line_pdf')], $t);
    if ($a['act'] === 'act') $t = str_replace('{act} ', '', $t); // "act" says nothing about a group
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

/** Names that become links in first emails: the company's website, and the artist's Instagram, or YouTube when there is none. */
function or_names(array $a): array
{
    $u = or_url($a['ig_url']) ? $a['ig_url'] : $a['yt_url'];
    return array_merge([OR_SITE], or_url($u) ? [[$a['name'], $u]] : []);
}

/** True when an email says the artist is managed exclusively and they aren't marked so. */
function or_overclaims(string $t, ?array $a): bool { return $a && empty($a['is_exclusive']) && preg_match('/\bexclusive(ly)? (manag|represent)/i', $t); }

/** [word, address] for the first "on Instagram" and "on YouTube" in an email. */
function or_links(array $a): array
{
    $o = [];
    foreach (['Instagram' => $a['ig_url'], 'YouTube' => $a['yt_url']] as $w => $u) if (or_url($u)) $o[] = [$w, $u];
    return $o;
}

function or_url(string $u): bool { return (bool)preg_match('#^https://[^\s"\'<>]+$#', $u); }

function or_preview(string $body, array $links, array $names = []): string
{
    $t = h($body); $put = [];
    foreach ($names as $i => [$w, $u]) if (($at = strpos($t, h($w))) !== false) {
        $t = substr_replace($t, "\x01$i\x02", $at, strlen(h($w)));
        $put["\x01$i\x02"] = '<a href="' . h($u) . '" target="_blank" rel="noopener">' . h($w) . '</a>';
    }
    foreach ($links as [$w, $u]) $t = preg_replace_callback('/\bon ' . $w . '\b/', function () use ($w, $u) { return 'on <a href="' . h($u) . '" target="_blank" rel="noopener">' . $w . '</a>'; }, $t, 1);
    return nl2br(strtr($t, $put), false);
}

/** asha.r@ gives "Asha"; arao3@ gives no clear name, so it greets the brand's team. Returns [first name, note]. */
function or_guess(string $email, string $brand): array
{
    if (preg_match('/^([a-z]{3,})[._]/', $email, $m)) return [ucfirst($m[1]), 'First name taken from the email address: please check it.'];
    return [$brand . ' team', 'No name known. Add the first name if you have it.'];
}

// ---------- adding ----------

/** A name without accents, spaces or punctuation, so "Cafe" finds "Café". */
function or_key(string $s): string
{
    return name_key(strtr($s, ['é' => 'e', 'É' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ö' => 'o', 'ó' => 'o', 'ô' => 'o', 'ü' => 'u', 'ú' => 'u', 'í' => 'i', 'ñ' => 'n', 'ç' => 'c']));
}

/** Every category a brand is under, its main one first. */
function or_cats(array $b): array { return array_values(array_filter(array_merge([$b['category']], or_brands($b['also'])), 'strlen')); }

/** Every category in use, plus the one given, in order. */
function or_all_cats(string $plus = ''): array
{
    $o = $plus === '' ? [] : [$plus => 1];
    foreach (q('SELECT name FROM outreach_cats')->fetchAll(PDO::FETCH_COLUMN) as $c) $o[$c] = 1;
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
    $W = $col('artist', 'creator'); $WC = $col('artist category', 'creator category'); $WD = $col('when', 'worked on'); $WP = $col('platform'); $WT = $col('campaign'); $WL = $col('link', 'source link');
    $B = $col('brand', 'brand name'); $C = $col('category'); $O = $col('other listed categories'); $A = $col('suggested campaign angle'); $E = $col('business email', 'email', 'work email', 'email address'); $P = $col('contact person', 'contact name', 'contact', 'person', 'name'); $D = $col('designation', 'job title', 'title');
    if ($B < 0 || ($C < 0 && $E < 0)) return ['error' => 'The first row needs the headings Brand and Category, or Brand and Email. Copy the whole tab, headings included.'];
    if (count($rows) > 5000) return ['error' => 'Paste up to 5,000 rows at a time.'];

    $have = []; $spell = []; $n = ['added' => 0, 'filled' => 0, 'same' => 0, 'people' => 0, 'known' => 0, 'collabs' => 0, 'bad' => []];
    foreach (q('SELECT * FROM outreach_brands')->fetchAll() as $b) {
        $have[or_key($b['name'])] = $b;
        foreach (or_cats($b) as $c) $spell += [or_key($c) => $c]; // keeps the spelling already here
    }
    $cat = function (string $c) use (&$spell): string {
        $c = mb_substr(trim(str_replace(',', ' ', $c)), 0, 60);
        return $c === '' ? '' : ($spell[or_key($c)] = $spell[or_key($c)] ?? $c);
    };
    $new = []; $angles = []; $people = []; $collabs = [];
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
        if ($W >= 0 && ($r[$W] ?? '') !== '') $collabs[] = [$k, ['artist' => $r[$W], 'artist_cat' => $WC >= 0 ? $r[$WC] ?? '' : '', 'worked_on' => $WD >= 0 ? $r[$WD] ?? '' : '', 'platform' => $WP >= 0 ? $r[$WP] ?? '' : '', 'campaign' => $WT >= 0 ? $r[$WT] ?? '' : '', 'link' => $WL >= 0 ? $r[$WL] ?? '' : '']];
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
    if ($people || $collabs) foreach (q('SELECT id, name FROM outreach_brands')->fetchAll() as $b) $ids[or_key($b['name'])] = (int)$b['id'];
    foreach ($people as $k => $l) foreach ($l as $e => [$who, $job]) if (isset($ids[$k])) $n[or_person_add($ids[$k], $who, $job, (string)$e, 'File import') ? 'people' : 'known']++;
    foreach ($collabs as [$k, $x]) if (isset($ids[$k]) && or_collab_add($ids[$k], $x)) $n['collabs']++;
    $say = or_angles();
    foreach ($angles as $c => $l) { $l = array_count_values($l); arsort($l); $say += [$c => (string)array_key_first($l)]; }
    if ($say) or_set('angles', json_encode($say, JSON_UNESCAPED_UNICODE));
    or_log('Brands added from a sheet', null, $n['added'] . ' new, ' . $n['filled'] . ' put under more categories, ' . $n['people'] . ' people' . ($n['collabs'] ? ', ' . $n['collabs'] . ' past collaborations' : ''));
    db()->commit();
    return $n;
}

// ---------- artists who have worked with a brand ----------

/** A date we may only partly know: 2026-10-14, 2026-10 or 2026. Anything else is ''. */
function or_when(string $s): string
{
    if (!preg_match('/^((?:19|20)\d\d)(?:-(\d\d))?(?:-(\d\d))?$/', trim($s), $m)) return '';
    return checkdate((int)($m[2] ?? 1), (int)($m[3] ?? 1), (int)$m[1]) ? $m[0] : '';
}

function or_when_text(string $s): string
{
    return $s === '' ? 'Date not known' : (strlen($s) === 4 ? $s : date(strlen($s) === 7 ? 'M Y' : 'j M Y', strtotime(substr($s . '-01', 0, 10))));
}

/** Saves an artist who worked with a brand. One already there with that date only gets the boxes that were empty. True when it's new. */
function or_collab_add(int $brand, array $x): bool
{
    $a = clean_text($x['artist'] ?? '', 120); $l = clean_text($x['link'] ?? '', 500);
    if ($a === '') return false;
    $v = [clean_text($x['artist_cat'] ?? '', 60), clean_text($x['platform'] ?? '', 40), clean_text($x['campaign'] ?? '', 200), or_url($l) ? $l : ''];
    $key = [$brand, $a, or_when((string)($x['worked_on'] ?? ''))];
    if (q('INSERT IGNORE INTO outreach_collabs (artist_cat, platform, campaign, link, brand_id, artist, worked_on, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())', array_merge($v, $key))->rowCount()) return true;
    q("UPDATE outreach_collabs SET artist_cat = IF(artist_cat = '', ?, artist_cat), platform = IF(platform = '', ?, platform), campaign = IF(campaign = '', ?, campaign), link = IF(link = '', ?, link) WHERE brand_id = ? AND artist = ? AND worked_on = ?", array_merge($v, $key));
    return false;
}

/** The campaign, platform and link of a collaboration, ready for the page. */
function or_collab_what(array $c): string
{
    $t = h($c['campaign'] !== '' ? $c['campaign'] : ($c['link'] !== '' ? 'See it' : ''));
    if ($c['link'] !== '') $t = '<a href="' . h($c['link']) . '" target="_blank" rel="noopener noreferrer">' . $t . '</a>';
    return implode('<br>', array_filter([$t, $c['platform'] !== '' ? '<span class="muted">' . h($c['platform']) . '</span>' : '', (int)$c['id'] ? '' : '<span class="muted">From this artist’s past brand work</span>'], 'strlen')) ?: '—';
}

/** Everyone who has worked with each brand, newest first, as [brand id => rows]. Your own artists' past brand work is included, with id 0. */
function or_collabs(array $brands): array
{
    $o = []; $seen = []; $ids = [];
    foreach (q("SELECT * FROM outreach_collabs ORDER BY worked_on DESC, artist")->fetchAll() as $c) { $o[(int)$c['brand_id']][] = $c; $seen[$c['brand_id'] . '|' . or_key($c['artist'])] = 1; }
    foreach ($brands as $b) $ids[or_key($b['name'])] = (int)$b['id'];
    foreach (q("SELECT name, act, past FROM outreach_artists WHERE past <> '' ORDER BY name")->fetchAll() as $a) foreach (or_past_list($a['past']) as [$w]) {
        $id = $ids[or_key($w)] ?? 0;
        if (!$id || isset($seen[$id . '|' . or_key($a['name'])])) continue;
        $seen[$id . '|' . or_key($a['name'])] = 1;
        $o[$id][] = ['id' => 0, 'brand_id' => $id, 'artist' => $a['name'], 'artist_cat' => ucfirst($a['act']), 'worked_on' => '', 'platform' => '', 'campaign' => '', 'link' => ''];
    }
    return $o;
}

/** Saves a person at a brand. Someone already there only gets the boxes that were empty. True when they're new. */
function or_person_add(int $brand, string $name, string $title, string $email, string $source): bool
{
    if (q('INSERT IGNORE INTO outreach_people (brand_id, name, title, email, source, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [$brand, $name, $title, $email, $source])->rowCount()) return true;
    q("UPDATE outreach_people SET name = IF(name = '', ?, name), title = IF(title = '', ?, title) WHERE brand_id = ? AND email = ?", [$name, $title, $brand, $email]);
    return false;
}

/** Brands with nobody saved and nobody written to. One searched without luck is left alone for 90 days. */
function or_feed_brands(): array
{
    $o = [];
    foreach (q('SELECT * FROM outreach_brands b WHERE (tried_on IS NULL OR tried_on < CURDATE() - INTERVAL 90 DAY) AND NOT EXISTS (SELECT 1 FROM outreach_people p WHERE p.brand_id = b.id AND p.email IS NOT NULL) ORDER BY category, name')->fetchAll() as $b) {
        $o[] = ['name' => $b['name'], 'categories' => or_cats($b)];
    }
    return $o;
}

/** Gmail labels: artist, then brand category, then brand. The script reports what it has filed and gets what's waiting. full: also what it needs to sort older labels. */
function or_labels(array $in): array
{
    $done = array_slice(array_filter((array)($in['done'] ?? []), 'is_int'), 0, 500);
    if ($done) q('UPDATE outreach_contacts SET labelled = 1 WHERE id IN (' . implode(',', array_fill(0, count($done), '?')) . ')', array_values($done));
    $of = [];
    foreach (q('SELECT id, name, category FROM outreach_brands')->fetchAll() as $b) $of[or_key($b['name'])] = $b;
    $o = ['mail' => []];
    foreach (q("SELECT c.id, c.brands, c.category, c.thread_id, a.name FROM outreach_contacts c JOIN outreach_artists a ON a.id = c.artist_id WHERE a.gmail_labels = 1 AND c.test = 0 AND c.labelled = 0 AND c.thread_id <> '' ORDER BY c.id LIMIT 100")->fetchAll() as $c) {
        $to = [];
        foreach (or_brands($c['brands']) as $n) $to[] = [($of[or_key($n)]['category'] ?? '') ?: ($c['category'] ?: 'Other'), $n];
        $o['mail'][] = ['id' => (int)$c['id'], 'artist' => $c['name'], 'thread' => $c['thread_id'], 'to' => $to];
    }
    if (empty($in['full'])) return $o;
    $mail = [];
    foreach (q('SELECT brand_id, email FROM outreach_people WHERE email IS NOT NULL')->fetchAll() as $p) $mail[$p['brand_id']][] = strtolower($p['email']);
    return $o + ['artists' => q('SELECT name, first_name AS first FROM outreach_artists WHERE gmail_labels = 1 ORDER BY name')->fetchAll(), 'cats' => or_all_cats(),
        'brands' => array_map(function ($b) use ($mail) { return [$b['name'], $b['category'] ?: 'Other', $mail[$b['id']] ?? []]; }, array_values($of))];
}

/** The tool's name as we write it, or '' when it isn't one we know. */
function or_tool($t): string
{
    foreach (OR_TOOLS as $x) if (is_string($t) && strcasecmp(trim($t), $x) === 0) return $x;
    return '';
}

/** Which tool found contacts that are already here: [brand, email, by]. Only fills in what isn't known yet. */
function or_feed_tags(array $l): int
{
    $ids = []; $n = 0;
    foreach (q('SELECT id, name FROM outreach_brands')->fetchAll() as $b) $ids[or_key($b['name'])] = (int)$b['id'];
    db()->beginTransaction();
    foreach (array_slice($l, 0, 3000) as $r) {
        $by = or_tool($r['by'] ?? ''); $id = $ids[or_key(clean_text($r['brand'] ?? '', 120))] ?? 0;
        if ($by !== '' && $id) $n += q("UPDATE outreach_people SET source = ? WHERE brand_id = ? AND email = ? AND source IN ('', 'Automatic search')", [$by, $id, or_email(clean_text($r['email'] ?? '', 190))])->rowCount();
    }
    db()->commit();
    return $n;
}

/** What the daily search found: contacts [brand, name, title, email, by] and none [brands with nobody suitable]. Adds only. */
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
        if (or_person_add((int)$b['id'], $name, $title, $e, or_tool($r['by'] ?? '') ?: 'Automatic search')) { $added[] = ['brand' => $b['name'], 'name' => $name, 'title' => $title, 'email' => $e]; $results[] = 'Added'; }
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

/**
 * Saves a brand and its people from the edit page. $have is who is saved now, $f what was typed (new people have keys that aren't ids).
 * $b has id 0 for a new brand. Emails still waiting to go follow the change. Returns ['error' => …] or ['say' => …, 'warn' => bool].
 */
function or_brand_save(array $b, array $have, array $f): array
{
    $spell = []; $keys = [];
    foreach (or_all_cats() as $c) $spell[or_key($c)] = $c;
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
        $people[$i] = ['name' => $p['name'], 'title' => $p['title'], 'email' => $e === '' ? null : $e, 'phone' => implode(', ', or_brands($p['phone'])), 'is_main' => (string)$i === (string)($f['main'] ?? '') ? 1 : 0];
    }
    // The written emails for this brand
    $old = mb_strtolower($b['name']); $mine = [];
    foreach ($b['id'] ? q('SELECT * FROM outreach_contacts ORDER BY id')->fetchAll() : [] as $c) if (in_array($old, array_map('mb_strtolower', or_brands($c['brands'])), true)) {
        $c['new_brands'] = implode(', ', array_map(function ($x) use ($old, $f) { return mb_strtolower($x) === $old ? $f['name'] : $x; }, or_brands($c['brands'])));
        if (mb_strlen($c['new_brands']) > 400) return ['error' => 'That name is too long for an email that covers several brands. Use a shorter one.'];
        $mine[] = $c;
    }
    db()->beginTransaction();
    foreach ($cats as $c) q('INSERT IGNORE INTO outreach_cats (name) VALUES (?)', [$c]);
    if (!$b['id']) { q('INSERT INTO outreach_brands (name, created_at) VALUES (?, NOW())', [$f['name']]); $b['id'] = (int)db()->lastInsertId(); }
    q('UPDATE outreach_brands SET name = ?, category = ?, also = ?, note = ? WHERE id = ?', [$f['name'], $cats[0] ?? '', implode(', ', array_slice($cats, 1)), $f['note'], $b['id']]);
    foreach ($have as $i => $p) if (isset($people[$i]) && $people[$i]['email'] !== $p['email']) q('UPDATE outreach_people SET email = NULL WHERE id = ?', [$i]); // so two people can swap addresses
    foreach ($people as $i => $p) {
        if (isset($have[$i])) q('UPDATE outreach_people SET name = ?, title = ?, email = ?, phone = ?, is_main = ? WHERE id = ?', array_merge(array_values($p), [$i]));
        else q('INSERT INTO outreach_people (brand_id, name, title, email, phone, is_main, source, created_at) VALUES (?, ?, ?, ?, ?, ?, \'By hand\', NOW())', array_merge([$b['id']], array_values($p)));
    }
    $n = 0; $check = 0; $held = 0;
    $moved = []; // old address => the person as they are now
    foreach ($have as $i => $p) if (isset($people[$i]) && $p['email'] !== null) $moved[$p['email']] = ['was' => $p] + $people[$i];
    foreach ($mine as $c) {
        $set = $c['new_brands'] === $c['brands'] ? [] : ['brands' => $c['new_brands']];
        $a = in_array($c['status'], ['Planned', 'Draft'], true) && $c['approved'] && !$c['archived'] ? or_artist((int)$c['artist_id']) : null;
        if (!$a) { if ($set) or_update((int)$c['id'], $set); continue; } // sent or stopped: only the brand's name on the record changes
        $new = $moved[$c['email']] ?? null;
        if ($new && $new['email'] !== null && $new['email'] !== $c['email']) $set['email'] = $new['email'];
        if ($new && $new['name'] !== '' && $new['name'] !== $new['was']['name']) $set['first_name'] = or_first($new['name']);
        elseif (isset($set['brands']) && $c['first_name'] === $b['name'] . ' team') $set['first_name'] = mb_substr($f['name'] . ' team', 0, 120);
        $cc = implode(', ', array_unique(array_map(function ($e) use ($moved) { return $moved[$e]['email'] ?? $e; }, or_brands((string)$c['cc']))));
        if ($cc !== (string)$c['cc']) $set['cc'] = $cc;
        if (!$set) continue;
        $text = or_write($c, $a);
        if ($c['body'] === $text['body'] && $c['subject'] === $text['subject']) $set += or_write($set + $c, $a);
        elseif (isset($set['brands']) || isset($set['first_name'])) $check++; // worded by hand, so left alone
        $no = or_wont($a, ($set['brands'] ?? $c['brands']) . ' ' . implode(' ', $cats));
        if ($no !== '') { $set += ['status' => 'Held', 'approved' => 0, 'note' => $a['name'] . ' won’t do ' . $no . '.']; $held++; }
        if (or_update((int)$c['id'], $set, $c['status'])) { $n++; or_log('Details changed', $set + $c); }
    }
    or_log($b['name'] === '' ? 'Brand added' : 'Brand edited', null, $f['name'] . ($b['name'] !== '' && $f['name'] !== $b['name'] ? ' (was ' . $b['name'] . ')' : ''));
    db()->commit();
    return ['warn' => $check + $held > 0, 'say' => $f['name'] . ' is ' . ($b['name'] === '' ? 'added' : 'saved') . '.' . ($n ? ' ' . $n . ($n === 1 ? ' email that was' : ' emails that were') . ' waiting to go changed to match.' : '')
        . ($check ? ' ' . $check . ' had its own wording, so check the names in it under Outreach.' : '') . ($held ? ' ' . $held . ' won’t be sent, because the artist won’t do this kind of brand.' : '')];
}

function or_insert(array $c): int
{
    $c += ['body' => ''];
    q('INSERT INTO outreach_contacts (' . implode(', ', array_keys($c)) . ', created_at) VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ', NOW())', array_values($c));
    return (int)db()->lastInsertId();
}

function or_first(string $name): string { return mb_substr(preg_split('/\s+/u', trim($name))[0], 0, 120); }

/** Everyone who can be emailed, by brand id: the main person first. People on the do-not-contact list are left out. */
function or_reachable(): array
{
    $no = array_flip(q('SELECT value FROM outreach_block')->fetchAll(PDO::FETCH_COLUMN));
    $o = [];
    foreach (q('SELECT * FROM outreach_people WHERE email IS NOT NULL ORDER BY is_main DESC, id')->fetchAll() as $p) {
        if (!isset($no[$p['email']]) && !isset($no[substr((string)strrchr($p['email'], '@'), 1)])) $o[(int)$p['brand_id']][] = $p;
    }
    return $o;
}

/** [brand in small letters => date] for brands already emailed, or about to be, about this artist. */
function or_contacted(int $artist): array
{
    $o = [];
    foreach (q("SELECT brands, sent_at, created_at FROM outreach_contacts WHERE artist_id = ? AND archived = 0 AND test = ? AND status <> 'Bounced' AND (sent_at IS NOT NULL OR status IN ('Planned','Draft','Sending')) ORDER BY id", [$artist, or_live() ? 0 : 1])->fetchAll() as $c)
        foreach (or_brands($c['brands']) as $b) $o[mb_strtolower($b)] = $c['sent_at'] ?: $c['created_at'];
    return $o;
}

/**
 * The emails a selection would make. $pick: brand id => person id for To. $again: brand ids to write to a second time.
 * One person who looks after several of the brands gets one email that names them all.
 */
function or_plan(array $a, array $pick, array $again, string $cat, string $subject, string $intro): array
{
    $o = ['emails' => [], 'repeat' => [], 'wont' => [], 'none' => []];
    $people = or_reachable(); $done = or_contacted((int)$a['id']);
    foreach ($pick ? q('SELECT * FROM outreach_brands WHERE id IN (' . implode(',', array_map('intval', array_keys($pick))) . ') ORDER BY name')->fetchAll() : [] as $b) {
        $id = (int)$b['id']; $all = $people[$id] ?? [];
        if (($w = or_wont($a, $b['name'] . ' ' . implode(' ', or_cats($b)))) !== '') { $o['wont'][] = $b['name'] . ' (' . $w . ')'; continue; }
        if (!$all) { $o['none'][] = $b['name']; continue; }
        if (isset($done[mb_strtolower($b['name'])])) {
            $o['repeat'][$id] = ['name' => $b['name'], 'at' => $done[mb_strtolower($b['name'])]];
            if (!in_array($id, $again, true)) continue;
        }
        $to = $all[0];
        foreach ($all as $p) if ((int)$p['id'] === $pick[$id]) $to = $p;
        $k = $to['email'];
        while (isset($o['emails'][$k]) && mb_strlen(implode(', ', $o['emails'][$k]['brands']) . ', ' . $b['name']) > 400) $k .= '+';
        $e = $o['emails'][$k] ?? ['brands' => [], 'email' => $to['email'], 'name' => $to['name'], 'cc' => [], 'category' => $cat !== '' && in_array($cat, or_cats($b), true) ? $cat : $b['category']];
        $e['brands'][] = $b['name'];
        foreach ($all as $p) if ($p['email'] !== $to['email']) $e['cc'][$p['email']] = $p['email'];
        if ($e['name'] === '') $e['name'] = $to['name'];
        $o['emails'][$k] = $e;
    }
    foreach ($o['emails'] as &$e) {
        $c = ['brands' => implode(', ', $e['brands']), 'category' => $e['category'], 'email' => $e['email'], 'cc' => implode(', ', $e['cc']), 'first_name' => $e['name'] !== '' ? or_first($e['name']) : or_guess($e['email'], $e['brands'][0])[0]];
        $e = $c + ['subject' => mb_substr(or_fill($subject, $c, $a), 0, 250), 'body' => or_fill($intro, $c, $a)];
    }
    unset($e);
    $o['emails'] = array_values($o['emails']);
    return $o;
}

/** Puts the planned emails in line. The Gmail script picks them up within 5 minutes. */
function or_send(array $a, array $emails, string $subject = '', string $intro = ''): int
{
    db()->beginTransaction();
    // Which wording was used, before the names were filled in, so the results page can compare them
    $word = function (string $subject, string $intro): ?int {
        if ($intro === '') return null;
        q('INSERT IGNORE INTO outreach_wordings (hash, subject, intro, first_at) VALUES (?, ?, ?, NOW())', [sha1($subject . "\n" . $intro), $subject, $intro]);
        return (int)q('SELECT id FROM outreach_wordings WHERE hash = ?', [sha1($subject . "\n" . $intro)])->fetchColumn() ?: null;
    };
    $w = $word($subject, $intro); $b = null;
    foreach ($emails as $e) {
        unset($e['edited']);
        if (($e['ab_side'] ?? '') === 'B' && $b === null) { $t = ab_test((int)$e['ab_test']); $b = $word($t['subject_b'], $t['intro_b']); }
        $e['id'] = or_insert($e + ['artist_id' => (int)$a['id'], 'artist_name' => $a['name'], 'status' => 'Draft', 'approved' => 1, 'test' => or_live() ? 0 : 1, 'wording_id' => ($e['ab_side'] ?? '') === 'B' ? $b : $w]);
        or_log('Outreach started', $e, $e['brands'], !or_live());
    }
    db()->commit();
    return count($emails);
}

// ---------- emails scheduled for a day ----------
// Each has its own words. They are always real ones (test = 0): in test mode they simply wait, and nothing leaves.

/** Gives a scheduled email that has nobody to go to the brand's contact, once there is one. */
function or_planned_fill(): void
{
    $l = q("SELECT * FROM outreach_contacts WHERE status = 'Planned' AND archived = 0 AND email = ''")->fetchAll();
    if (!$l) return;
    $people = or_reachable(); $ids = [];
    foreach (q('SELECT id, name FROM outreach_brands')->fetchAll() as $b) $ids[mb_strtolower($b['name'])] = (int)$b['id'];
    foreach ($l as $c) if ($all = $people[$ids[mb_strtolower($c['brands'])] ?? 0] ?? []) or_update((int)$c['id'], or_planned_to($c, $all), 'Planned');
}

/** Who a scheduled email goes to: the brand's main contact, the others in CC, and the first name in its words. */
function or_planned_to(array $c, array $all): array
{
    $first = $all[0]['name'] !== '' ? or_first($all[0]['name']) : or_guess($all[0]['email'], $c['brands'])[0];
    return ['email' => $all[0]['email'], 'cc' => implode(', ', array_column(array_slice($all, 1), 'email')), 'first_name' => $first, 'subject' => str_replace('{first}', $first, $c['subject']), 'body' => str_replace('{first}', $first, $c['body'])];
}

/** On their day, and only while live, scheduled emails join the ones waiting to go. One whose day has passed waits for a new day. */
function or_planned_due(): void
{
    or_planned_fill();
    if (!or_live() || or_paused() || !or_hours()) return;
    foreach (q("SELECT * FROM outreach_contacts WHERE status = 'Planned' AND approved = 1 AND archived = 0 AND test = 0 AND email <> '' AND send_on = ? ORDER BY id", [date('Y-m-d')])->fetchAll() as $c) or_update((int)$c['id'], ['status' => 'Draft'], 'Planned');
}

/** A day an email can be scheduled for: today or later, Monday to Friday, within a year. Returns Y-m-d or ''. */
function or_day(string $s): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s && $s >= date('Y-m-d') && $s <= date('Y-m-d', strtotime('+1 year')) && (int)$d->format('N') <= 5 ? $s : '';
}

/**
 * Loads written emails from a file, one brand on each row. Adds the brand and its contact when they're new.
 * A brand already scheduled or written to for that artist isn't added twice. What happens to the words of one still waiting:
 * 'keep' leaves them, 'mine' updates those not edited by hand, 'all' updates every one.
 */
function or_planned_load(string $file, string $how = 'keep'): array
{
    $h = fopen($file, 'rb'); $o = ['new' => 0, 'had' => 0, 'changed' => 0, 'edited' => [], 'brands' => 0, 'people' => 0, 'bad' => []];
    $head = array_map(function ($t) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$t))); }, fgetcsv($h, 0, ',', '"', '"') ?: []);
    $want = ['artist', 'brand', 'category', 'other categories', 'name', 'title', 'email', 'found by', 'send on', 'subject', 'body'];
    if ($head !== $want) { fclose($h); return ['error' => 'That isn’t a file of written emails. Choose the .csv file with the columns Artist, Brand, Category and so on.']; }
    $artists = []; $brands = []; $cats = [];
    foreach (q('SELECT * FROM outreach_artists')->fetchAll() as $a) $artists[or_key($a['name'])] = $a;
    foreach (q('SELECT * FROM outreach_brands')->fetchAll() as $b) $brands[or_key($b['name'])] = $b;
    foreach (or_all_cats() as $c) $cats[or_key($c)] = $c;
    db()->beginTransaction();
    for ($i = 0; $i < 200 && ($x = fgetcsv($h, 0, ',', '"', '"')) !== false; $i++) {
        if ($x === [null]) continue;
        $x = array_map(function ($t) { return trim((string)$t); }, array_pad($x, 11, ''));
        $brand = clean_text($x[1], 120); $no = function (string $w) use (&$o, $brand) { $o['bad'][] = ($brand ?: 'A row') . ' (' . $w . ')'; };
        if (count($x) !== 11 || !mb_check_encoding(implode('', $x), 'UTF-8') || or_key($brand) === '' || strpos($brand, ',') !== false) { $no('the row isn’t complete'); continue; }
        $a = $artists[or_key($x[0])] ?? null; $day = or_day($x[8]); $e = or_email($x[6]);
        if (!$a) { $no('artist not in the ERP'); continue; }
        if ($day === '') { $no('needs a weekday from today on'); continue; }
        if ($x[6] !== '' && $e === '') { $no('not an email address'); continue; }
        if ($x[9] === '' || $x[10] === '' || mb_strlen($x[10]) > 5000) { $no('no subject or text, or too long'); continue; }
        $own = [];
        foreach (array_merge([$x[2]], or_brands($x[3])) as $c) if (($c = mb_substr(clean_text($c, 60), 0, 60)) !== '') $own[] = $cats[or_key($c)] ?? ($cats[or_key($c)] = $c);
        $b = $brands[or_key($brand)] ?? null;
        if (($w = or_wont($a, $brand . ' ' . implode(' ', $b ? or_cats($b) : $own))) !== '') { $no($a['name'] . ' won’t do ' . $w); continue; }
        if (!$b) {
            foreach ($own as $c) q('INSERT IGNORE INTO outreach_cats (name) VALUES (?)', [$c]);
            q('INSERT INTO outreach_brands (name, category, also, created_at) VALUES (?, ?, ?, NOW())', [$brand, $own[0] ?? '', implode(', ', array_slice($own, 1))]);
            $b = $brands[or_key($brand)] = q('SELECT * FROM outreach_brands WHERE id = ?', [(int)db()->lastInsertId()])->fetch();
            $o['brands']++;
        }
        if ($e !== '' && or_person_add((int)$b['id'], clean_text($x[4], 120), clean_text($x[5], 120), $e, or_tool($x[7]))) $o['people']++;
        $have = false; $low = mb_strtolower($b['name']);
        foreach (q("SELECT brands FROM outreach_contacts WHERE artist_id = ? AND archived = 0 AND test = 0 AND status <> 'Bounced'", [$a['id']])->fetchAll(PDO::FETCH_COLUMN) as $l) if (in_array($low, array_map('mb_strtolower', or_brands($l)), true)) $have = true;
        if ($have) {
            $old = $how === 'keep' ? null : q("SELECT * FROM outreach_contacts WHERE artist_id = ? AND archived = 0 AND test = 0 AND status = 'Planned' AND brands = ?", [$a['id'], $b['name']])->fetch();
            if (!$old) { $o['had']++; continue; }
            $c = ['first_name' => $old['first_name'] !== '' ? $old['first_name'] : '{first}'] + $old;
            $new = ['subject' => mb_substr(or_fill($x[9], $c, $a), 0, 250), 'body' => or_fill($x[10], $c, $a)];
            if ($new['subject'] === $old['subject'] && $new['body'] === $old['body']) { $o['had']++; continue; }
            if ($how !== 'all' && q("SELECT COUNT(*) FROM outreach_log WHERE contact_id = ? AND what = 'Wording changed'", [$old['id']])->fetchColumn()) { $o['edited'][] = $b['name']; continue; }
            if (or_update((int)$old['id'], $new, 'Planned')) { $o['changed']++; or_log('Words updated from a file', $old); }
            continue;
        }
        $c = ['brands' => $b['name'], 'category' => $b['category'] !== '' ? $b['category'] : ($own[0] ?? ''), 'first_name' => '{first}']; // kept in the words until there is a name
        $c = ['subject' => mb_substr(or_fill($x[9], $c, $a), 0, 250), 'body' => or_fill($x[10], $c, $a), 'first_name' => ''] + $c;
        $id = or_insert($c + ['artist_id' => (int)$a['id'], 'artist_name' => $a['name'], 'email' => '', 'status' => 'Planned', 'approved' => 1, 'test' => 0, 'send_on' => $day]);
        or_log('Scheduled', ['id' => $id] + $c, $b['name'] . ', for ' . date('j M Y', strtotime($day)));
        $o['new']++;
    }
    fclose($h);
    or_planned_fill();
    db()->commit();
    return $o;
}

/** Renames a category everywhere. A name that's already in use joins the two. $new = '' takes the category off instead. */
function or_cat_change(string $old, string $new): int
{
    $n = 0;
    $swap = function (array $l) use ($old, $new): array { return array_values(array_unique(array_filter(array_map(function ($c) use ($old, $new) { return $c === $old ? $new : $c; }, $l), 'strlen'))); };
    db()->beginTransaction();
    foreach (q('SELECT * FROM outreach_brands')->fetchAll() as $b) {
        if (!in_array($old, or_cats($b), true)) continue;
        $l = $swap(or_cats($b)); $n++;
        q('UPDATE outreach_brands SET category = ?, also = ? WHERE id = ?', [$l[0] ?? '', mb_substr(implode(', ', array_slice($l, 1)), 0, 500), $b['id']]);
    }
    foreach (q('SELECT id, cats FROM outreach_artists')->fetchAll() as $a) if (in_array($old, or_brands((string)$a['cats']), true)) q('UPDATE outreach_artists SET cats = ? WHERE id = ?', [implode(', ', $swap(or_brands((string)$a['cats']))), $a['id']]);
    foreach (q("SELECT id, past FROM outreach_artists WHERE past <> ''")->fetchAll() as $a) {
        $l = or_past_list($a['past']);
        foreach ($l as &$x) if (in_array($old, $x[1], true)) $x[1] = $swap($x[1]);
        unset($x);
        if (($t = or_past_text($l)) !== or_past_text(or_past_list($a['past'])) && mb_strlen($t) <= 1000) q('UPDATE outreach_artists SET past = ? WHERE id = ?', [$t, $a['id']]);
    }
    q('DELETE FROM outreach_cats WHERE name = ?', [$old]);
    if ($new !== '') {
        q('INSERT IGNORE INTO outreach_cats (name) VALUES (?)', [$new]);
        q('UPDATE outreach_contacts SET category = ? WHERE category = ?', [$new, $old]);
    }
    $say = or_angles();
    if (isset($say[$old])) { if ($new !== '') $say += [$new => $say[$old]]; unset($say[$old]); or_set('angles', json_encode($say, JSON_UNESCAPED_UNICODE)); }
    or_log($new === '' ? 'Category deleted' : 'Category renamed', null, $old . ($new === '' ? '' : ' to ' . $new) . ', ' . $n . ' brands');
    db()->commit();
    return $n;
}

/** Moves a brand and its people, or an artist, to the Bin. History stays, and anything still waiting to go is called off. */
function or_bin(string $kind, array $x): void
{
    db()->beginTransaction();
    if ($kind === 'or_brand') {
        $ppl = q('SELECT * FROM outreach_people WHERE brand_id = ?', [$x['id']])->fetchAll();
        bin_put($kind, $x['name'], count($ppl) . (count($ppl) === 1 ? ' contact' : ' contacts') . ($x['category'] !== '' ? ' · ' . $x['category'] : ''), ['brand' => $x, 'people' => $ppl, 'collabs' => q('SELECT * FROM outreach_collabs WHERE brand_id = ?', [$x['id']])->fetchAll()]);
        q('DELETE FROM outreach_collabs WHERE brand_id = ?', [$x['id']]);
        q('DELETE FROM outreach_people WHERE brand_id = ?', [$x['id']]);
        q('DELETE FROM outreach_brands WHERE id = ?', [$x['id']]);
    } else {
        bin_put($kind, $x['name'], $x['act'], ['artist' => $x]);
        q('DELETE FROM outreach_artists WHERE id = ?', [$x['id']]);
    }
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND ((status = 'Draft' AND approved = 1) OR fu_ready = 1)")->fetchAll() as $c) {
        if ($kind === 'or_brand' ? !in_array(mb_strtolower($x['name']), array_map('mb_strtolower', or_brands($c['brands'])), true) : (int)$c['artist_id'] !== (int)$x['id']) continue;
        or_update((int)$c['id'], ($c['status'] === 'Draft' ? ['status' => 'Held', 'approved' => 0] : []) + ['fu_ready' => 0, 'note' => $x['name'] . ' was deleted before this went.']);
    }
    or_log($kind === 'or_brand' ? 'Brand deleted' : 'Artist deleted', null, $x['name']);
    db()->commit();
}

/**
 * Moves outreach emails, with their replies and history, to the Bin, so no follow-up goes and they leave the lists.
 * The email itself stays in Gmail. One being sent this minute is left alone. $test: only test or only live ones. Returns how many.
 */
function or_contact_bin(array $ids, ?int $test = null): int
{
    $n = 0;
    db()->beginTransaction();
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $c = q("SELECT * FROM outreach_contacts WHERE id = ? AND status <> 'Sending' FOR UPDATE", [$id])->fetch();
        if (!$c || ($test !== null && (int)$c['test'] !== $test)) continue;
        // The log lines stay, as they count towards the daily limit, but let go of this id
        $log = q('SELECT id FROM outreach_log WHERE contact_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
        bin_put('or_contact', $c['brands'] . ' for ' . $c['artist_name'], ($c['test'] ? 'Test · ' : '') . 'To ' . $c['email'] . ' · ' . ($c['sent_at'] ? 'sent ' . date('j M Y', strtotime($c['sent_at'])) : 'not sent'), ['contact' => $c, 'log' => $log, 'talk' => talk_messages($id)]);
        q('DELETE FROM outreach_messages WHERE contact_id = ?', [$id]); // kept in the Bin with it
        q('UPDATE outreach_log SET contact_id = 0 WHERE contact_id = ?', [$id]);
        q('DELETE FROM outreach_contacts WHERE id = ?', [$id]);
        or_log('Moved to the Bin', null, $c['brands'] . ' for ' . $c['artist_name'], (bool)$c['test']);
        $n++;
    }
    db()->commit();
    return $n;
}

/** Puts an outreach email back. Nothing is sent by this: one that was waiting to go comes back as not sent. */
function or_contact_unbin(array $d): void
{
    $c = $d['contact'];
    // Its artist may have been renamed, or deleted and put back under a new number, since
    if ($a = or_artist((int)$c['artist_id'])) $c['artist_name'] = $a['name'];
    elseif ($aid = q('SELECT id FROM outreach_artists WHERE name = ?', [$c['artist_name']])->fetchColumn()) $c['artist_id'] = $aid;
    if (in_array($c['status'], ['Planned', 'Draft'], true)) { $c['status'] = 'Held'; $c['note'] = 'Restored from the Bin. Not sent.'; }
    $c['approved'] = 0; $c['fu_ready'] = 0;
    $id = bin_insert('outreach_contacts', $c);
    foreach ($d['talk'] ?? [] as $m) { $m['contact_id'] = $id; bin_insert('outreach_messages', $m); }
    foreach ($d['log'] ?? [] as $l) q('UPDATE outreach_log SET contact_id = ? WHERE id = ? AND contact_id = 0', [$id, $l]);
    or_log('Restored from the Bin', ['id' => $id] + $c, '', (bool)$c['test']);
}

/** Puts a brand, artist or email back from the Bin. Called inside its transaction. Returns why it can't, or ''. */
function or_unbin(string $kind, array $d): string
{
    if ($kind === 'or_contact') { or_contact_unbin($d); return ''; }
    $t = $kind === 'or_brand' ? 'outreach_brands' : 'outreach_artists'; $x = $kind === 'or_brand' ? $d['brand'] : $d['artist'];
    if (q("SELECT COUNT(*) FROM $t WHERE name = ?", [$x['name']])->fetchColumn()) return $x['name'] . ' has been added again since. Rename or delete that one first.';
    $id = bin_insert($t, $x);
    foreach ($d['people'] ?? [] as $p) { $p['brand_id'] = $id; bin_insert('outreach_people', $p); }
    foreach ($d['collabs'] ?? [] as $p) { $p['brand_id'] = $id; bin_insert('outreach_collabs', $p); }
    if ($kind === 'or_artist' && $id !== (int)$x['id']) q('UPDATE outreach_contacts SET artist_id = ? WHERE artist_id = ? AND artist_name = ?', [$id, $x['id'], $x['name']]);
    return '';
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
    or_planned_due();
    $live = or_live();
    $t = $live ? 0 : 1;
    $new = (int)or_get('version') >= OR_SCRIPT; // an older script would leave out the people in CC
    $out = $new ? ['remind' => or_reminder()] : [];
    $full = or_get('wanted') === '1' || !empty($in['now']) || or_get('checked') === '' || strtotime(or_get('checked')) <= time() - 3300;
    $queue = $new && !or_paused() && (!$live || (or_hours() && or_sent_today() < (int)or_get('cap'))) && array_sum(or_waiting()) > 0;
    if (!$full && !$queue) return ['go' => false] + $out;
    $run = (int)or_get('run') + 1;
    or_set('run', (string)$run);
    or_set('run_at', date('Y-m-d H:i:s'));
    if ($full) { or_set('checked', date('Y-m-d H:i:s')); or_set('wanted', '0'); or_close_old(); }
    // Every hour all open threads are checked. In between, only those about to get a follow-up.
    // Someone may still answer after the last follow-up, so those are checked for another 60 days.
    $check = [];
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND test = ? AND thread_id <> '' AND " . ($full ? "(status = 'Emailed' OR (status = 'No reply' AND sent_at > NOW() - INTERVAL 100 DAY))" : "status = 'Emailed' AND fu_ready = 1") . ' ORDER BY fu_ready DESC, id', [$t])->fetchAll() as $c) {
        $check[] = ['id' => (int)$c['id'], 'email' => $c['email'], 'cc' => or_brands((string)$c['cc']), 'thread' => $c['thread_id'], 'message' => $c['message_id'], 'since' => strtotime($c['sent_at']), 'sent' => 1 + (int)$c['followups'], 'late' => $c['status'] === 'No reply'];
    }
    // A reply about another artist, in that artist's own thread, says nothing about this one
    $threads = q("SELECT DISTINCT thread_id FROM outreach_contacts WHERE test = ? AND thread_id <> ''", [$t])->fetchAll(PDO::FETCH_COLUMN);
    foreach (q("SELECT data FROM erp_bin WHERE kind = 'or_contact'")->fetchAll(PDO::FETCH_COLUMN) as $j) { // the same goes for one in the Bin
        $x = json_decode((string)$j, true)['contact'] ?? [];
        if ((int)($x['test'] ?? -1) === $t && ($x['thread_id'] ?? '') !== '') $threads[] = $x['thread_id'];
    }
    return ['go' => true, 'run' => $run, 'live' => $live, 'check' => $check, 'threads' => $threads] + $out;
}

/** How many first emails and follow-ups are waiting for the script to send them. */
function or_waiting(): array
{
    $t = or_live() ? 0 : 1;
    return ['first' => (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE archived = 0 AND test = ? AND status = 'Draft' AND approved = 1", [$t])->fetchColumn(),
        'follow' => (int)q("SELECT COUNT(*) FROM outreach_contacts WHERE archived = 0 AND test = ? AND status = 'Emailed' AND fu_ready = 1", [$t])->fetchColumn()];
}

/** A week after the last follow-up with no answer: finished. */
function or_close_old(): void
{
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND status = 'Emailed' AND followups >= ? AND next_at <= CURDATE()", [(int)or_get('max')])->fetchAll() as $c) {
        if (or_update((int)$c['id'], ['status' => 'No reply', 'next_at' => null, 'fu_ready' => 0], 'Emailed')) or_log('No reply', $c, $c['brands'], (bool)$c['test']);
    }
}

/** The weekly email listing the follow-ups due by Sunday, or []. Sent on the first working hour of the week with any due. */
function or_reminder(): array
{
    if (!or_hours() || or_paused() || or_get('reminded') === date('o-W') || or_email(or_get('inbox')) === '') return [];
    $rows = q("SELECT * FROM outreach_contacts WHERE archived = 0 AND test = ? AND status = 'Emailed' AND fu_ready = 0 AND followups < ? AND next_at <= ? ORDER BY followups, next_at, brands", [or_live() ? 0 : 1, (int)or_get('max'), date('Y-m-d', strtotime('sunday this week'))])->fetchAll();
    if (!$rows) return [];
    or_set('reminded', date('o-W'));
    $say = '';
    foreach (array_slice($rows, 0, 60) as $c) $say .= "\n" . 'Follow-up ' . ($c['followups'] + 1) . ': ' . $c['brands'] . ' for ' . $c['artist_name'] . ', due ' . date('j M', strtotime($c['next_at']));
    if (count($rows) > 60) $say .= "\nand " . (count($rows) - 60) . ' more';
    $n = count($rows);
    return ['to' => or_get('inbox'), 'subject' => (or_live() ? '' : '[TEST] ') . $n . ($n === 1 ? ' follow-up' : ' follow-ups') . ' due this week',
        'text' => 'These brands haven’t replied yet. Nothing is sent until you click Send Follow Up.' . "\n" . $say . "\n\nOpen the ERP: https://circulrentertainment.com" . url('outreach')];
}

/** What the script found in one thread. Returns the alert to send, if any. */
function or_found(int $run, array $in): array
{
    $c = or_contact((int)($in['id'] ?? 0));
    if (!$c || $run !== (int)or_get('run') || !in_array($c['status'], ['Emailed', 'No reply'], true)) return [];
    $st = is_string($in['status'] ?? null) ? $in['status'] : '';
    // Someone in CC has a wrong address: leave them out from now on and carry on with the rest
    $cc = or_brands((string)$c['cc']);
    if ($bad = array_intersect($cc, array_map('strval', array_filter(is_array($in['cc_bad'] ?? null) ? $in['cc_bad'] : [], 'is_string')))) {
        $c['cc'] = implode(', ', $cc = array_values(array_diff($cc, $bad)));
        $c['note'] = mb_substr('Not delivered to ' . implode(', ', $bad) . ', so they’re left out from now on. The others got it.', 0, 500);
        or_update((int)$c['id'], ['cc' => $c['cc'], 'note' => $c['note']]);
        or_log('CC not delivered', $c, implode(', ', $bad), (bool)$c['test']);
    }
    if ($st === '') { or_update((int)$c['id'], ['checked_run' => $run]); return []; }
    if ($st === 'Bounced' && empty($in['ours']) && !$c['test'] && $cc && $c['status'] === 'Emailed') { // the others still got it
        $p = q('SELECT name FROM outreach_people WHERE email = ? ORDER BY name = "" LIMIT 1', [$cc[0]])->fetchColumn();
        or_update((int)$c['id'], ['email' => $cc[0], 'cc' => implode(', ', array_slice($cc, 1)), 'first_name' => $p ? or_first($p) : or_guess($cc[0], or_brands($c['brands'])[0])[0], 'checked_run' => $run,
            'note' => mb_substr('Not delivered to ' . $c['email'] . '. ' . $cc[0] . ' was in CC and is now the main person.', 0, 500)]);
        or_log('Main person changed', $c, $c['email'] . ' didn’t work, now ' . $cc[0], false);
        return [];
    }
    if (!in_array($st, ['Replied', 'Bounced', 'You took over'], true) || ($c['status'] === 'No reply' && $st !== 'Replied')) return [];
    $test = (bool)$c['test'];
    $ours = $st === 'Bounced' && !empty($in['ours']);
    $note = $st === 'Replied' ? 'Reply from ' . clean_text($in['from'] ?? '', 190) : ($st === 'Bounced' ? ($ours ? 'Blocked because of your domain’s email settings (SPF, DKIM or DMARC), not a wrong address. Sending is paused.' : 'Not delivered. Check the address.') : 'You wrote in this thread yourself, so follow-ups stopped.');
    $when = (int)($in['when'] ?? 0);
    $link = clean_text($in['link'] ?? '', 300);
    or_update((int)$c['id'], ['status' => $st, 'next_at' => null, 'fu_ready' => 0, 'note' => $note, 'reply_at' => $when > 0 ? date('Y-m-d H:i:s', $when) : null,
        'reply_text' => $st === 'Replied' ? clean_text($in['text'] ?? '', 3000) : null, 'reply_link' => strpos($link, 'https://mail.google.com/') === 0 ? $link : '', 'checked_run' => $run]);
    or_log($st, $c, $c['brands'], $test);
    if ($ours) { or_set('paused', '1'); or_log('Paused', null, 'Emails were blocked because of the domain’s SPF, DKIM or DMARC settings.', $test); }
    if ($st !== 'Replied') return [];
    return ['to' => or_get('inbox'), 'subject' => 'Reply from ' . $c['brands'] . ' about ' . $c['artist'],
        'text' => (clean_text($in['from'] ?? '', 190) ?: $c['email']) . ' at ' . $c['brands'] . ' replied. No more follow-ups are due for them.' . "\n\n" . clean_text($in['text'] ?? '', 600) . "\n\nOpen it in the ERP, under Outreach."];
}

/** The next email to send in this run, or why there isn't one. */
function or_next(int $run): array
{
    $live = or_live();
    if ($run < 1 || $run !== (int)or_get('run') || strtotime(or_get('run_at')) < time() - 1500) return ['done' => 'This run is over.'];
    if (or_paused()) return ['done' => 'Sending is paused.'];
    if ((int)or_get('version') < OR_SCRIPT) return ['done' => 'Replies were checked. To send, the outreach Gmail needs version ' . OR_SCRIPT . ' of the script.'];
    if ($live && !or_hours()) return ['done' => 'Outside sending hours: replies were checked, nothing was sent.'];
    if ($live && or_sent_today() >= (int)or_get('cap')) return ['done' => 'Today’s limit is reached.'];
    if (or_email(or_get('inbox')) === '') return ['done' => 'Add your test and alert inbox in Outreach settings.'];
    if ($live && (int)q('SELECT COUNT(*) FROM outreach_contacts WHERE test = 0 AND last_run = ?', [$run])->fetchColumn() >= OR_ROUND) return ['done' => 'More go in the next round.'];
    $t = $live ? 0 : 1;
    $texts = q('SELECT n, body FROM outreach_followups')->fetchAll(PDO::FETCH_KEY_PAIR);

    // 1. Follow-ups the owner asked for, only where replies were checked in this same run
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND status = 'Emailed' AND fu_ready = 1 AND test = ? AND checked_run = ? AND last_run <> ? ORDER BY id", [$t, $run, $run])->fetchAll() as $c) {
        $n = (int)$c['followups'] + 1;
        $a = or_artist((int)$c['artist_id']);
        $no = or_blocked($c['email']) !== '' ? 'On the do-not-contact list.' : (!$a ? $c['artist_name'] . ' was deleted, so no follow-up was sent.' : ($n > (int)or_get('max') || trim($texts[$n] ?? '') === '' ? 'Follow-up ' . $n . ' has no text in Settings.' : ''));
        if ($no !== '') { or_update((int)$c['id'], ['fu_ready' => 0, 'note' => $no], 'Emailed'); continue; }
        if ($job = or_job($c, $a, 'follow', 'Re: ' . $c['subject'], or_fill($texts[$n], $c, $a), $run, $live)) return $job;
    }

    // 2. First emails the owner sent from Start Outreach
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND status = 'Draft' AND approved = 1 AND test = ? ORDER BY id", [$t])->fetchAll() as $c) {
        $a = or_artist((int)$c['artist_id']);
        $no = $a ? or_problem($c, $a) : $c['artist_name'] . ' was deleted.';
        if ($no !== '') { or_update((int)$c['id'], ['status' => 'Held', 'approved' => 0, 'note' => $no], 'Draft'); continue; }
        if ($job = or_job($c, $a, 'first', $c['subject'], $c['body'], $run, $live)) return $job;
    }
    return ['done' => ''];
}

/** Why this first email can't go, or ''. */
function or_problem(array $c, ?array $a = null): string
{
    if (or_overclaims($c['body'], $a)) return 'The email says you exclusively manage ' . $a['name'] . ', who isn’t marked as exclusive. Change the wording, or tick “Exclusive” on the artist.';
    if (or_email($c['email']) === '' || trim($c['subject']) === '' || trim($c['body']) === '') return 'The email address, subject or text is missing.';
    if (preg_match('/\{\w+\}/', $c['subject'] . $c['body'])) return 'The text still has a {field} that isn’t filled in.';
    if (or_blocked($c['email']) !== '') return 'On the do-not-contact list.';
    return '';
}

function or_job(array $c, array $a, string $kind, string $subject, string $body, int $run, bool $live): ?array
{
    $job = bin2hex(random_bytes(16));
    if (!or_update((int)$c['id'], ['status' => 'Sending', 'job' => $job, 'job_kind' => $kind, 'job_at' => date('Y-m-d H:i:s'), 'last_run' => $run, 'fu_ready' => 0], $kind === 'first' ? 'Draft' : 'Emailed')) return null;
    $cc = array_values(array_filter(or_brands((string)$c['cc']), function ($e) use ($c) { return $e !== $c['email'] && or_email($e) !== '' && or_blocked($e) === ''; }));
    $file = $kind === 'first' ? pf_attach($a) : null;
    if ($kind === 'first' && !$file && or_get('line_pdf') !== '') foreach (['her', 'his', 'their'] as $w) { $l = or_fill(str_replace('{their}', $w, or_get('line_pdf')), $c, $a); $body = str_replace([$l . ' ', $l], '', $body); } // never says "attached" when nothing is
    if (!$live) {
        $subject = preg_replace('/^(Re: )?/', '$1[TEST] ', $subject, 1);
        $body = '(Test. In live mode this goes to ' . $c['email'] . ($cc ? ', with ' . implode(', ', $cc) . ' in CC' : '') . ")\n\n" . $body;
    }
    return ['job' => $job, 'kind' => $kind, 'live' => $live, 'to' => $live ? $c['email'] : or_get('inbox'), 'cc' => $live ? $cc : [], 'contact' => $c['email'], 'from_name' => or_get('name'), 'subject' => $subject, 'text' => $body, 'links' => or_links($a),
        'thread' => $kind === 'follow' ? $c['thread_id'] : '', 'message' => $kind === 'follow' ? $c['message_id'] : ''] + ($kind === 'first' ? ['names' => or_names($a)] : []) + ($file ? ['file' => $file] : []);
}

/** The script reports how one email went. */
function or_result(array $in): void
{
    $job = is_string($in['job'] ?? null) ? $in['job'] : '';
    $c = preg_match('/^[0-9a-f]{32}$/', $job) ? q('SELECT * FROM outreach_contacts WHERE job = ?', [$job])->fetch() : null;
    if (!$c || !in_array($c['status'], ['Sending', 'Held'], true)) return;
    $id = (int)$c['id'];
    $test = (bool)$c['test'];
    $why = clean_text($in['error'] ?? '', 300);
    if (empty($in['ok']) && preg_match('/limit|quota|too many|\brate\b/i', $why)) { // Gmail has had enough for now: nothing is lost, it waits
        or_update($id, ($c['job_kind'] === 'first' ? ['status' => 'Draft', 'approved' => 1] : ['status' => 'Emailed', 'fu_ready' => 1]) + ['job' => '', 'note' => '']);
        or_set('paused', '1');
        or_log('Paused', $c, 'Gmail’s sending limit: ' . $why, $test);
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

/** Test and live emails never mix. Anything still waiting is called off, so nothing leaves by surprise after a switch. */
function or_mode(bool $live): int
{
    db()->beginTransaction();
    $n = q("UPDATE outreach_contacts SET status = 'Held', approved = 0, note = 'Not sent: test mode was turned " . ($live ? 'off' : 'on') . " first.' WHERE status = 'Draft' AND archived = 0")->rowCount();
    $n += q('UPDATE outreach_contacts SET fu_ready = 0 WHERE fu_ready = 1')->rowCount();
    or_set('run', (string)((int)or_get('run') + 1)); // ends any run in progress
    or_set('wanted', '0');
    or_set('reminded', '');
    or_set('mode', $live ? 'LIVE' : 'TEST');
    or_log($live ? 'Test mode off: live' : 'Test mode on');
    db()->commit();
    return $n;
}

// ---------- shared bits of the pages ----------

/** The script checks in every 5 minutes, so an hour of silence means something is wrong. */
function or_connected(): bool
{
    return or_get('key') !== '' && or_get('seen') !== '' && strtotime(or_get('seen')) > time() - 3600;
}

/** [words, colour] for where one outreach stands. */
function or_state(array $c): array
{
    if ($c['archived']) return ['Archived', 'draft'];
    if ($c['status'] === 'Planned') return [$c['send_on'] < date('Y-m-d') ? 'Day has passed' : ($c['email'] === '' ? 'Needs a contact' : 'Scheduled for ' . date('j M', strtotime($c['send_on']))), $c['send_on'] < date('Y-m-d') || $c['email'] === '' ? 'overdue' : 'part'];
    if ($c['status'] === 'Draft') return ['Waiting to go', 'part'];
    if ($c['status'] === 'Held') return [$c['sent_at'] ? 'Stopped' : 'Not sent', 'draft'];
    if ($c['status'] === 'Emailed' && $c['fu_ready']) return ['Follow-up ' . ($c['followups'] + 1) . ' going out', 'part'];
    return [$c['status'], ['Emailed' => 'part', 'Sending' => 'part', 'Replied' => 'paid', 'You took over' => 'paid', 'Bounced' => 'overdue', 'Do not contact' => 'overdue'][$c['status']] ?? 'draft'];
}

function or_chip(array $c): string
{
    [$l, $k] = or_state($c);
    return '<span class="chip s-' . $k . '">' . h($l) . '</span>';
}

/** What the owner needs to know about sending right now. Nothing when all is well. */
function or_state_card(): string
{
    $set = '<a href="' . h(url('outreach_settings')) . '">Open Settings</a>';
    $o = '';
    if (or_get('key') === '') return '<div class="flash warn">The outreach Gmail isn’t connected yet, so nothing can be sent. ' . $set . '</div>';
    if (!or_connected()) return '<div class="flash err">' . h(or_get('seen') === '' ? 'Waiting for the outreach Gmail to connect. Nothing is sent until then.' : 'Nothing heard from the outreach Gmail since ' . date('j M, H:i', strtotime(or_get('seen'))) . ', so nothing is being sent. In the outreach Apps Script, choose “connect” and click Run.') . '</div>';
    if ((int)or_get('version') < OR_SCRIPT) $o .= '<div class="flash warn">One step is left before emails can go out: paste version ' . OR_SCRIPT . ' of the script into the outreach Gmail. Yours is version ' . h(or_get('version')) . '. Until then, only replies are checked.</div>';
    $w = or_waiting();
    $say = implode(' and ', array_filter([$w['first'] ? $w['first'] . ($w['first'] === 1 ? ' email' : ' emails') : '', $w['follow'] ? $w['follow'] . ($w['follow'] === 1 ? ' follow-up' : ' follow-ups') : '']));
    $f = function (string $act, string $l, string $sure = ''): string { return '<form method="post" action="' . h(url('outreach')) . '"' . ($sure !== '' ? ' data-confirm="' . h($sure) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="act" value="' . $act . '"><button class="btn sm" type="submit">' . $l . '</button></form>'; };
    if (or_paused()) $o .= '<div class="flash warn or-state"><span>Sending is paused.' . ($say !== '' ? ' ' . h($say) . ' waiting.' : '') . ' Replies are still checked.</span>' . $f('pause', 'Start sending again') . '</div>';
    elseif ($say !== '') {
        $when = !or_live() ? 'They reach your own inbox within about 5 minutes.' : (or_sent_today() >= (int)or_get('cap') ? 'Today’s limit of ' . or_get('cap') . ' is reached, so they carry on the next working day.' : (or_hours() ? 'They’re going out now, a few every 5 minutes.' : 'They go out Monday to Friday, ' . or_get('from') . ':00 to ' . or_get('until') . ':00.'));
        $o .= '<div class="flash info or-state"><span><b>' . h($say) . ' waiting to go.</b> ' . h($when) . '</span>' . $f('pause', 'Pause') . $f('cancel', 'Cancel them', 'Cancel everything that’s waiting? Emails already sent aren’t affected.') . '</div>';
    }
    return $o;
}

/** What's missing before emails about this artist read well. */
function or_missing(array $a): array
{
    return array_keys(array_filter(['gender' => $a['gender'] === '', 'why they’re a good fit' => $a['fit'] === '', 'followers' => $a['instagram'] === '' && $a['youtube'] === '', 'brand categories' => trim((string)$a['cats']) === '']));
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
