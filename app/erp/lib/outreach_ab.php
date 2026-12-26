<?php
/*
 * A/B tests of the first email. One test runs at a time. Each brand is put in version A or B by chance, evenly within its
 * category, and stays there whichever artist writes to it. Only real emails count, and each brand counts once, by its first
 * email in the test. The result is called once: when every brand has been emailed and has had its time to answer.
 */

const AB_KINDS = ['subject' => ['Subject line', 'The email stays the same'], 'opening' => ['Opening line', 'Subject and the rest stay the same'], 'email' => ['Whole email', 'For example, short against long']];
const AB_MIN = 25;
const AB_MAX = 2000;

function ab_test(int $id): ?array { return q('SELECT * FROM outreach_tests WHERE id = ?', [$id])->fetch() ?: null; }

function ab_running(): ?array { return q("SELECT * FROM outreach_tests WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetch() ?: null; }

// ---------- saved for later ----------
// A saved test keeps only what was typed for version B. An empty subject or email means "the same as A", whatever A is by then.

function ab_saved(int $id): ?array { return q("SELECT * FROM outreach_tests WHERE id = ? AND status = 'saved'", [$id])->fetch() ?: null; }

/** What the form shows for a saved test. Boxes left out keep the usual wording. */
function ab_saved_form(array $t): array
{
    $o = ['kind' => $t['kind'], 'per' => (int)$t['per_side'], 'artist' => (int)$t['artist_id']];
    if ($t['kind'] === 'subject') $o['subject_b'] = $t['subject_b'];
    elseif ($t['kind'] === 'opening') $o['opening_b'] = $t['intro_b'];
    else {
        if ($t['subject_b'] !== '') $o['subject_e'] = $t['subject_b'];
        if ($t['intro_b'] !== '') $o['intro_b'] = $t['intro_b'];
    }
    return $o;
}

/** Saves every kind that was filled in, the chosen one first, into the saved test $id when there is one. Returns how many. */
function ab_save(array $v, ?array $who, int $id = 0, string $skip = ''): int
{
    $same = function (string $new, string $now): string { return preg_replace('/\s+/u', ' ', trim($new)) === preg_replace('/\s+/u', ' ', trim($now)) ? '' : $new; };
    $all = ['subject' => [$same($v['subject_b'], or_get('subject')), ''], 'opening' => ['', $same($v['opening_b'], ab_opening(or_get('intro')))],
        'email' => [$same($v['subject_e'], or_get('subject')), $same($v['intro_b'], or_get('intro'))]];
    $n = 0;
    foreach (array_unique(array_merge([$v['kind']], array_keys($all))) as $k) {
        [$s, $i] = $all[$k];
        if ($k === $skip || $s . $i === '') continue;
        $row = [$k, $s, $i, max(AB_MIN, min(AB_MAX, (int)$v['per'])), $who ? $who['id'] : null, $who ? $who['name'] : ''];
        if ($id && ab_saved($id)) q('UPDATE outreach_tests SET kind = ?, subject_b = ?, intro_b = ?, per_side = ?, artist_id = ?, artist_name = ?, started_at = NOW() WHERE id = ?', array_merge($row, [$id]));
        else q("INSERT INTO outreach_tests (kind, subject_b, intro_b, per_side, artist_id, artist_name, subject_a, intro_a, seed, status, started_at) VALUES (?, ?, ?, ?, ?, ?, '', '', '', 'saved', NOW())", $row);
        $id = 0; $n++;
        or_log('A/B test saved for later', null, AB_KINDS[$k][0]);
    }
    return $n;
}

/** An email's paragraphs, and which one is the opening: the first, after a line like "Hi {first}," */
function ab_paragraphs(string $intro): array
{
    $p = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $intro)));
    return [$p, count($p) > 1 && mb_strlen($p[0]) <= 60 && (preg_match('/^(hi|hello|hey|dear|namaste|good (morning|afternoon|evening))\b/i', $p[0]) || mb_substr($p[0], -1) === ',') ? 1 : 0];
}

function ab_opening(string $intro): string { [$p, $i] = ab_paragraphs($intro); return $p[$i]; }

function ab_with_opening(string $intro, string $new): string { [$p, $i] = ab_paragraphs($intro); $p[$i] = trim($new); return implode("\n\n", $p); }

/** The part of an email that this kind of test compares. */
function ab_part(string $kind, string $subject, string $body): string
{
    $x = $kind === 'subject' ? $subject : ($kind === 'opening' ? ab_opening($body) : $subject . "\n" . $body);
    return trim(preg_replace('/\s+/u', ' ', $x));
}

function ab_brand_keys(string $brands): array { return array_values(array_unique(array_map('mb_strtolower', or_brands($brands)))); }

/** Every real email of a test, oldest first. 'one' is true for the ones that count: a brand's first, with the tested words untouched. */
function ab_rows(int $id): array
{
    $rows = q("SELECT id, brands, category, ab_side, ab_counts, status, sent_at, followups, next_at, reply_at FROM outreach_contacts WHERE ab_test = ? AND test = 0 ORDER BY sent_at IS NULL, sent_at, id", [$id])->fetchAll();
    $seen = [];
    foreach ($rows as &$r) {
        $r['keys'] = ab_brand_keys($r['brands']);
        $r['off'] = !$r['sent_at'] && in_array($r['status'], ['Held', 'Do not contact'], true); // cancelled before it went
        $r['one'] = !$r['off'] && $r['ab_counts'] && !array_intersect_key($seen, array_flip($r['keys']));
        if (!$r['off']) foreach ($r['keys'] as $k) $seen[$k] = 1;
        $r['replied'] = $r['reply_at'] && !in_array($r['status'], ['Bounced', 'You took over'], true);
    }
    unset($r);
    return $rows;
}

/**
 * Gives each email of a send its version. The same send worked out twice gives the same answer, so what was on the screen
 * is what goes. Emails left without a version go out as usual and don't count.
 */
function ab_split(array $t, array $a, array $emails): array
{
    $side = []; $n = ['A' => 0, 'B' => 0]; $cat = [];
    foreach (ab_rows((int)$t['id']) as $r) {
        foreach ($r['keys'] as $k) $side[$k] = $side[$k] ?? $r['ab_side'];
        if ($r['one']) { $n[$r['ab_side']]++; $c = $r['category']; $cat[$c][$r['ab_side']] = ($cat[$c][$r['ab_side']] ?? 0) + 1; }
    }
    $order = [];
    foreach ($emails as $i => $e) $order[$i] = hash('sha256', $t['seed'] . '|' . implode('|', ab_brand_keys($e['brands'])));
    asort($order);
    foreach ($order as $i => $hash) {
        $e = &$emails[$i]; $keys = ab_brand_keys($e['brands']);
        $was = array_values(array_unique(array_values(array_intersect_key($side, array_flip($keys)))));
        if (count($was) > 1) $s = '';                       // two brands with one contact, already in different versions
        elseif ($was) $s = $was[0];
        else {
            $left = array_filter(['A' => (int)$t['per_side'] - $n['A'], 'B' => (int)$t['per_side'] - $n['B']], function ($x) { return $x > 0; });
            if (!$left) $s = '';
            elseif (count($left) === 1) $s = key($left);
            else {
                $c = $cat[$e['category']] ?? []; $d = ($c['A'] ?? 0) - ($c['B'] ?? 0) ?: $n['A'] - $n['B'];
                $s = $d > 0 ? 'B' : ($d < 0 ? 'A' : (hexdec($hash[0]) % 2 ? 'A' : 'B'));
            }
            if ($s !== '') { $n[$s]++; $cat[$e['category']][$s] = ($cat[$e['category']][$s] ?? 0) + 1; }
        }
        if ($s !== '') {
            foreach ($keys as $k) $side[$k] = $s;
            $x = strtolower($s);
            $e = ['subject' => mb_substr(or_fill($t['subject_' . $x], $e, $a), 0, 250), 'body' => or_fill($t['intro_' . $x], $e, $a), 'ab_test' => (int)$t['id'], 'ab_side' => $s, 'ab_counts' => 1] + $e;
        }
        unset($e);
    }
    return $emails;
}

/** What makes a send the one that was on the screen: who gets what version. */
function ab_sign(array $emails): string
{
    return sha1(json_encode(array_map(function ($e) { return [$e['email'], $e['brands'], $e['ab_side'] ?? '']; }, $emails)));
}

/** Names an email while it is being checked, so words changed on the page stay with it. */
function ab_mail_key(array $e): string { return substr(sha1($e['email'] . '|' . $e['brands']), 0, 12); }

/** Words changed on the check page: [key => [subject, body]], from what the page sent. */
function ab_edits(string $json): array
{
    $o = [];
    foreach ((array)json_decode($json, true) as $k => $x) {
        if (!preg_match('/^[0-9a-f]{12}$/', (string)$k) || !is_array($x) || !is_string($x[0] ?? null) || !is_string($x[1] ?? null)) continue;
        $o[$k] = [trim(preg_replace('/\s+/u', ' ', clean_text($x[0], 250))), trim(clean_text(str_replace("\r\n", "\n", $x[1]), 5000))];
    }
    return $o;
}

/** Puts those words in. An email whose tested part was rewritten still goes, but doesn't count. */
function ab_put_edits(array $emails, array $edits, ?array $t): array
{
    foreach ($emails as &$e) {
        if (!$x = $edits[ab_mail_key($e)] ?? null) continue;
        if ($x === [$e['subject'], $e['body']]) continue;
        if ($t && ($e['ab_side'] ?? '') !== '' && ab_part($t['kind'], $x[0], $x[1]) !== ab_part($t['kind'], $e['subject'], $e['body'])) $e['ab_counts'] = 0;
        [$e['subject'], $e['body']] = $x; $e['edited'] = true;
    }
    unset($e);
    return $emails;
}

/** An email already in line was rewritten: does it still count? Returns the change to save with it. */
function ab_after_edit(array $was, string $subject, string $body): array
{
    $t = $was['ab_test'] && $was['ab_counts'] ? ab_test((int)$was['ab_test']) : null;
    return $t && ab_part($t['kind'], $subject, $body) !== ab_part($t['kind'], $was['subject'], $was['body']) ? ['ab_counts' => 0] : [];
}

// ---------- the result ----------

/** How likely a gap this big is when both versions are equally good (two-sided test of two shares). */
function ab_luck(int $n1, int $r1, int $n2, int $r2): float
{
    if (!$n1 || !$n2) return 1.0;
    $p = ($r1 + $r2) / ($n1 + $n2); $se = sqrt($p * (1 - $p) * (1 / $n1 + 1 / $n2));
    if ($se <= 0) return 1.0;
    $x = abs($r1 / $n1 - $r2 / $n2) / $se / M_SQRT2; $k = 1 / (1 + 0.3275911 * $x);
    return min(1.0, max(0.0, $k * (0.254829592 + $k * (-0.284496736 + $k * (1.421413741 + $k * (-1.453152027 + $k * 1.061405429)))) * exp(-$x * $x)));
}

/** With this many brands each, the reply rate B needs for a fair chance (4 in 5) of being told from 10%. */
function ab_shows(int $n): int
{
    for ($p = 11; $p < 100; $p++) { $q = $p / 100; if ($n >= 7.85 * (0.09 + $q * (1 - $q)) / (($q - 0.1) ** 2)) return $p; }
    return 100;
}

/** Where a test stands: numbers for each version, and state: empty, early, waiting, won, none, few or stopped. */
function ab_stand(array $t): array
{
    if ($t['result'] !== null && is_array($r = json_decode($t['result'], true))) return $r;
    $rows = ab_rows((int)$t['id']);
    $won = q("SELECT c.id FROM outreach_contacts c JOIN erp_deals d ON d.contact_id = c.id WHERE c.ab_test = ? AND d.stage IN ('Confirmed','Done','Paid')", [$t['id']])->fetchAll(PDO::FETCH_COLUMN);
    $o = ['out' => 0, 'queued' => 0];
    foreach (['A', 'B'] as $s) $o[$s] = ['queued' => 0, 'sent' => 0, 'replied' => 0, 'first' => 0, 'bounced' => 0, 'won' => 0];
    $wait = 0; $until = 0; $days = (int)or_get('gap') * ((int)or_get('max') + 1);
    foreach ($rows as $r) {
        if (!$r['one']) { if (!$r['off'] && !$r['ab_counts']) $o['out']++; continue; }
        if (!$r['sent_at']) { $o['queued']++; $o[$r['ab_side']]['queued']++; continue; }
        $s = &$o[$r['ab_side']]; $s['sent']++;
        if ($r['replied']) { $s['replied']++; if (!(int)$r['followups']) $s['first']++; }
        if ($r['status'] === 'Bounced') $s['bounced']++;
        if (in_array($r['id'], $won)) $s['won']++;
        unset($s);
        $end = strtotime($r['sent_at'] . ' +' . $days . ' days');
        if (!$r['replied'] && in_array($r['status'], ['Emailed', 'Sending'], true) && $end > time()) { $wait++; $until = max($until, $end); }
    }
    $o['wait'] = $wait; $o['until'] = $until ? date('Y-m-d', $until) : '';
    $o['luck'] = ab_luck($o['A']['sent'], $o['A']['replied'], $o['B']['sent'], $o['B']['replied']);
    $o['ahead'] = $o['A']['replied'] * $o['B']['sent'] <=> $o['B']['replied'] * $o['A']['sent'];
    $o['ahead'] = $o['ahead'] > 0 ? 'A' : ($o['ahead'] < 0 ? 'B' : '');
    $full = min($o['A']['sent'], $o['B']['sent']) >= (int)$t['per_side'];
    if ($t['status'] === 'stopped') $o['state'] = 'stopped';
    elseif (!$o['A']['sent'] && !$o['B']['sent']) $o['state'] = 'empty';
    elseif (!$full) $o['state'] = 'early';
    elseif ($wait) $o['state'] = 'waiting';
    elseif ($o['A']['replied'] + $o['B']['replied'] < 10) $o['state'] = 'few';
    else $o['state'] = $o['luck'] < 0.05 && $o['ahead'] !== '' ? 'won' : 'none';
    // The result is worked out once and kept, so later replies can't turn it round
    if (in_array($o['state'], ['won', 'none', 'few'], true) && $t['status'] === 'running') {
        q("UPDATE outreach_tests SET status = 'done', result = ?, ended_at = NOW() WHERE id = ? AND status = 'running'", [json_encode($o), $t['id']]);
        or_log('A/B test finished', null, AB_KINDS[$t['kind']][0]);
    }
    return $o;
}

/** The fewest brands each a running test can be cut to: those already emailed or in line stay in it. */
function ab_low(array $o): int { return max(AB_MIN, $o['A']['sent'] + $o['A']['queued'], $o['B']['sent'] + $o['B']['queued']); }

function ab_rate(array $s): string { return $s['sent'] ? rtrim(rtrim(number_format($s['replied'] / $s['sent'] * 100, 1), '0'), '.') . '%' : '—'; }

/** The state in words, for the heading and the list. */
function ab_title(array $o): string
{
    return ['empty' => 'Ready to start', 'early' => 'Too early to tell', 'waiting' => 'Waiting for replies', 'won' => 'Version ' . $o['ahead'] . ' won', 'none' => 'No clear winner', 'few' => 'Too few replies', 'stopped' => 'Stopped early'][$o['state']];
}

function ab_luck_text(float $p): string
{
    return 'If both were equally good, a gap this big would turn up by luck ' . ($p < 0.01 ? 'less than 1 time in 100.' : 'about 1 time in ' . max(2, (int)round(1 / $p)) . '.');
}

function ab_badge(string $s): string { return '<span class="ab-l' . ($s === 'B' ? ' b' : '') . '"><span class="sr">Version </span>' . $s . '</span>'; }

/** Makes the chosen version the wording for every new email. Only the tested part changes, so later edits in Settings stay. */
function ab_choose(array $t, string $s): void
{
    if ($s === 'B') {
        if ($t['kind'] !== 'opening') or_set('subject', $t['subject_b']);
        if ($t['kind'] === 'email') or_set('intro', $t['intro_b']);
        if ($t['kind'] === 'opening') or_set('intro', ab_with_opening(or_get('intro') ?: $t['intro_a'], ab_opening($t['intro_b'])));
    }
    q('UPDATE outreach_tests SET choice = ? WHERE id = ?', [$s, $t['id']]);
    or_log('A/B test: chose version ' . $s, null, AB_KINDS[$t['kind']][0]);
}
