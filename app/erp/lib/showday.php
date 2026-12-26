<?php
/*
 * The show-day sheet of a deal: one page for the artist and crew with timings, the venue, contacts, travel, the hotel and
 * what is needed on stage. It is built only from what is typed on its own page, plus the artist, date and place, so fees,
 * the client's bill and the deal's notes can never be on it. The PDF is made in the browser (showday.js).
 */

const SHOW_TIMES = ['Reach the venue', 'Sound check', 'Doors open', 'Show starts', 'Show ends'];
const SHOW_TEXTS = [ // field => [heading, example, most letters]
    'address' => ['Venue address', 'Hall, street, area, PIN code', 400],
    'map' => ['Google Maps link', 'https://maps.app.goo.gl/…', 400],
    'length' => ['Length of the performance', '45 minutes', 80],
    'dress' => ['What to wear', 'Smart casual, no logos', 200],
    'travel' => ['Travel', "Flight 6E 123, Guwahati 10:15 to Mumbai 13:20\nPNR, pick-up point, driver’s name and number", 800],
    'hotel' => ['Hotel', "Name and address\nCheck-in 2 pm, booking number", 600],
    'tech' => ['Sound, light and stage', "One need on each line\nCordless mic with spare batteries", 1000],
    'food' => ['Food and green room', 'Vegetarian dinner, water on stage', 400],
    'notes' => ['Good to know', 'Audience, language, topics to avoid', 1000],
];
const SHOW_PEOPLE = 6;

/** What is saved for a deal, or what a new sheet starts with. */
function showday(array $d): array
{
    $s = json_decode((string)($d['showday'] ?? ''), true);
    if (is_array($s)) return showday_clean($s);
    $s = ['times' => array_map(function ($t) { return ['', $t]; }, SHOW_TIMES), 'people' => [
        ['Client', $d['contact'] !== '' ? $d['contact'] : $d['client'], $d['phone']],
        [setting('biz_name', 'Circulr Entertainment'), '', setting('biz_phone')]]];
    // What this artist needs on stage is usually the same as last time
    $ids = array_values(array_filter(array_column($d['artists'], 'product_id')));
    if ($ids) foreach (deal_rows('d.showday IS NOT NULL AND d.id <> ? AND EXISTS (SELECT 1 FROM erp_deal_artists x WHERE x.deal_id = d.id AND x.product_id = ?)', [$d['id'], $ids[0]], 'd.id DESC') as $was) {
        $o = json_decode((string)$was['showday'], true);
        if (is_array($o) && trim((string)($o['tech'] ?? '')) !== '') { $s['tech'] = $o['tech']; $s['from'] = deal_label($was); break; }
    }
    return showday_clean($s) + ['from' => $s['from'] ?? ''];
}

/** Keeps only what a sheet may hold. */
function showday_clean(array $in): array
{
    $t = function ($x, int $n): string { return is_scalar($x) ? clean_text(str_replace("\r\n", "\n", (string)$x), $n) : ''; };
    $o = ['times' => [], 'people' => []];
    foreach (array_slice(is_array($in['times'] ?? null) ? array_values($in['times']) : [], 0, 12) as $x) if (is_array($x) && ($r = [$t($x[0] ?? '', 30), $t($x[1] ?? '', 80)]) !== ['', '']) $o['times'][] = $r;
    foreach (array_slice(is_array($in['people'] ?? null) ? array_values($in['people']) : [], 0, SHOW_PEOPLE) as $x) if (is_array($x) && ($r = [$t($x[0] ?? '', 60), $t($x[1] ?? '', 100), $t($x[2] ?? '', 40)]) !== ['', '', '']) $o['people'][] = $r;
    foreach (SHOW_TEXTS as $k => $f) $o[$k] = $t($in[$k] ?? '', $f[2]);
    if ($o['map'] !== '' && !preg_match('~^https?://[^\s"<>]+$~i', $o['map'])) $o['map'] = '';
    return $o;
}

/** The sheet as it was typed on the form. */
function showday_from_post(): array
{
    $list = function (string $k, int $n): array {
        $in = is_array($_POST[$k] ?? null) ? $_POST[$k] : []; $o = [];
        foreach (array_keys(is_array($in[0] ?? null) ? $in[0] : []) as $i) { $r = []; for ($j = 0; $j < $n; $j++) $r[] = $in[$j][$i] ?? ''; $o[] = $r; }
        return $o;
    };
    return showday_clean(['times' => $list('times', 2), 'people' => $list('people', 3)] + array_intersect_key($_POST, SHOW_TEXTS));
}

/** "19:30" as "7:30 pm". Anything else stays as it was typed. */
function show_time(string $t): string
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? date('g:i a', strtotime('2000-01-01 ' . $t)) : $t;
}

/** What the PDF and the message get from the deal: names, date and place. Nothing about money. */
function showday_head(array $d): array
{
    $t = (string)$d['title'];
    return ['artist' => deal_names($d) ?: 'Artist to be confirmed', 'event' => $t !== '' ? $t : ($d['client'] !== '' ? 'Show for ' . $d['client'] : ''),
        'date' => !$d['event_date'] ? 'Date to be confirmed' : ($d['end_date'] && $d['end_date'] > $d['event_date'] ? deal_dates($d) : date('l, j F Y', strtotime($d['event_date']))),
        'venue' => (string)$d['venue'], 'city' => (string)$d['city']];
}
