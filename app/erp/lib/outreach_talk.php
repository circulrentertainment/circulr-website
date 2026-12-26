<?php
/*
 * What brands wrote back. The Gmail script brings in the whole conversation with every brand that replied, and puts each new
 * reply in the "Replies" tab of the outreach sheet. A scheduled Claude task writes a summary there, and the script brings that
 * back here. Nothing in this file ever writes to a brand.
 */

// label => colour of its chip
const TALK_LABELS = ['Interested' => 'paid', 'Wants rates' => 'issued', 'Wants a call' => 'issued', 'Has a question' => 'issued', 'Not now' => 'draft', 'Not interested' => 'draft', 'Wrong person' => 'info', 'Other' => 'draft'];
const TALK_FIRST = 'first'; // stands for the first reply until the conversation has come in
const TALK_OF = "archived = 0 AND test = ? AND (status = 'Replied' OR talk_last <> '')";

/** Takes the older emails copied under a reply off it. When there are answers in between them, everything stays. */
function talk_clean(string $t): string
{
    $t = trim(str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $t));
    $cut = strlen($t);
    if (preg_match('/^[ \t]*On\b[^\n]{0,200}(\n[^\n]{0,200}){0,2}\bwrote:[ \t]*$/mu', $t, $m, PREG_OFFSET_CAPTURE)) {
        $rest = preg_replace('/^[ \t]*>.*$/mu', '', substr($t, $m[0][1] + strlen($m[0][0])));
        if (trim($rest) === '' || strpos(substr($t, $m[0][1]), "\n>") === false) $cut = $m[0][1];
    }
    if (preg_match('/^[ \t]*(-{2,}[ \t]*Original Message[ \t]*-{2,}|_{10,}[ \t]*\n+[ \t]*\*?From:|\*?From:\*?[^\n]+\n[ \t]*\*?(Sent|Date):)/miu', $t, $m, PREG_OFFSET_CAPTURE)) $cut = min($cut, $m[0][1]);
    $new = trim(substr($t, 0, $cut));
    return preg_replace('/\n{3,}/', "\n\n", $new !== '' ? $new : $t);
}

/** Was this message ours? You may also have answered from your own inbox or another address at your domain. */
function talk_ours(array $m, bool $test): bool
{
    if (!empty($m['us'])) return true;
    $e = or_email(clean_text($m['from'] ?? '', 190));
    if ($test || $e === '') return false; // in Test Mode your own inbox plays the brand
    $dom = substr((string)strrchr(or_get('mailbox'), '@'), 1);
    return $e === or_email(or_get('inbox')) || ($dom !== '' && !preg_match('/^(gmail|googlemail|yahoo|outlook|hotmail|live|icloud)\./', $dom) && substr($e, -strlen($dom) - 1) === '@' . $dom);
}

/** Saves one conversation. Returns an alert to send when a brand has written again, or []. */
function talk_save(array $in): array
{
    $c = or_contact((int)($in['id'] ?? 0));
    if (!$c || $c['archived']) return [];
    $new = 0;
    foreach (array_slice(array_filter((array)($in['messages'] ?? []), 'is_array'), 0, 100) as $m) {
        $id = clean_text($m['id'] ?? '', 60); $at = (int)($m['at'] ?? 0);
        if ($id === '' || $at <= 0) continue;
        $ours = talk_ours($m, (bool)$c['test']);
        $n = q('INSERT IGNORE INTO outreach_messages (contact_id, msg, at, ours, name, email, body, files) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$c['id'], $id, date('Y-m-d H:i:s', $at), $ours ? 1 : 0,
            clean_text($m['name'] ?? '', 190), or_email(clean_text($m['from'] ?? '', 190)), mb_substr(talk_clean(clean_text($m['text'] ?? '', 40000)), 0, 12000), clean_text($m['files'] ?? '', 500)])->rowCount();
        if ($n && !$ours) $new++;
    }
    $them = q('SELECT msg, at, name, email, body FROM outreach_messages WHERE contact_id = ? AND ours = 0 ORDER BY at DESC, id DESC', [$c['id']])->fetchAll();
    $o = ['talk_at' => date('Y-m-d H:i:s')];
    if ($them) {
        $o += ['talk_last' => $them[0]['msg'], 'talk_when' => $them[0]['at'], 'talk_ours' => (int)q('SELECT ours FROM outreach_messages WHERE contact_id = ? ORDER BY at DESC, id DESC LIMIT 1', [$c['id']])->fetchColumn()];
        if ($c['done_for'] === TALK_FIRST) $o['done_for'] = count($them) === 1 ? $them[0]['msg'] : '';
    }
    or_update((int)$c['id'], $o);
    // The first time a conversation comes in there is no alert: the reply itself had one
    if (!$new || $c['talk_at'] === null || $c['talk_last'] === $them[0]['msg']) return [];
    or_log('Wrote again', $c, $c['brands'], (bool)$c['test']);
    return ['to' => or_get('inbox'), 'subject' => ($c['test'] ? '[TEST] ' : '') . $c['brands'] . ' wrote again about ' . $c['artist'],
        'text' => ($them[0]['name'] ?: $them[0]['email']) . ' at ' . $c['brands'] . ' wrote:' . "\n\n" . mb_substr($them[0]['body'], 0, 600) . "\n\nOpen it in the ERP: https://circulrentertainment.com" . url('outreach_contact', ['id' => $c['id']])];
}

function talk_messages(int $id): array { return q('SELECT * FROM outreach_messages WHERE contact_id = ? ORDER BY at, id', [$id])->fetchAll(); }

function talk_ref(array $c): string { return $c['id'] . '-' . $c['talk_last']; }

/** A summary written in the sheet. Returns what the sheet says about it. */
function talk_summary(array $in): string
{
    [$id, $msg] = explode('-', clean_text($in['ref'] ?? '', 80), 2) + ['', ''];
    $c = or_contact((int)$id);
    if (!$c || $msg === '') return 'Not in the ERP any more';
    if ($c['talk_last'] !== $msg) return 'A newer reply came';
    $text = preg_replace('/\s+/u', ' ', clean_text($in['summary'] ?? '', 900));
    if ($text === '') return 'Waiting for summary';
    $label = '';
    foreach (array_keys(TALK_LABELS) as $l) if (strcasecmp($l, clean_text($in['label'] ?? '', 40)) === 0) $label = $l;
    or_update((int)$c['id'], ['sum_for' => $msg, 'sum_label' => $label ?: 'Other', 'sum_text' => $text, 'sum_next' => preg_replace('/\s+/u', ' ', clean_text($in['next'] ?? '', 400)), 'sum_need' => preg_match('/^no\b/i', clean_text($in['need'] ?? '', 10)) ? 0 : 1]);
    return 'In the ERP';
}

/** What the script sends and gets: conversations and summaries in, conversations to read and rows for the sheet out. */
function talk_api(array $in): array
{
    $list = function (string $k) use ($in): array { return array_slice(array_values(array_filter((array)($in[$k] ?? []), 'is_array')), 0, 200); };
    $out = ['alerts' => [], 'got' => []];
    foreach ($list('talks') as $t) if ($a = talk_save($t)) $out['alerts'][] = $a;
    foreach ($list('filled') as $f) $out['got'][] = talk_summary($f);
    $t = or_live() ? 0 : 1;
    // Busy conversations are read about once an hour, quiet ones twice a day, and none after half a year of silence
    $out['read'] = [];
    foreach (q("SELECT * FROM outreach_contacts WHERE archived = 0 AND test = ? AND (status IN ('Replied', 'You took over') OR talk_last <> '') AND thread_id <> '' AND COALESCE(talk_when, reply_at, sent_at) > NOW() - INTERVAL 180 DAY
        AND (talk_at IS NULL OR talk_at < NOW() - INTERVAL IF(COALESCE(talk_when, reply_at, sent_at) > NOW() - INTERVAL 21 DAY, 55, 700) MINUTE) ORDER BY talk_at IS NOT NULL, talk_at, id LIMIT 12", [$t])->fetchAll() as $c)
        $out['read'][] = ['id' => (int)$c['id'], 'email' => $c['email'], 'cc' => or_brands((string)$c['cc']), 'thread' => $c['thread_id'], 'since' => strtotime($c['sent_at'])];
    if ($out['read']) {
        $out['live'] = $t === 0;
        $out['threads'] = q("SELECT DISTINCT thread_id FROM outreach_contacts WHERE test = ? AND thread_id <> ''", [$t])->fetchAll(PDO::FETCH_COLUMN);
    }
    // New replies for the sheet, leaving out those already there
    $out['write'] = [];
    $have = array_flip(array_filter((array)($in['have'] ?? []), 'is_string'));
    foreach (q('SELECT * FROM outreach_contacts WHERE ' . TALK_OF . " AND talk_last <> '' AND sum_for <> talk_last ORDER BY talk_when DESC", [$t])->fetchAll() as $c) {
        if (isset($have[talk_ref($c)])) continue;
        $say = [];
        foreach (talk_messages((int)$c['id']) as $m) $say[] = '[' . ($m['ours'] ? 'Circulr' : 'Brand: ' . ($m['name'] ?: $m['email'])) . ', ' . date('j M Y, H:i', strtotime($m['at'])) . "]\n" . $m['body'] . ($m['files'] !== '' ? "\n(Attached: " . $m['files'] . ')' : '');
        $x = implode("\n\n", $say);
        $out['write'][] = ['ref' => talk_ref($c), 'brand' => $c['brands'], 'artist' => $c['artist_name'], 'when' => date('Y-m-d H:i', strtotime($c['talk_when'])), 'text' => mb_strlen($x) > 15000 ? '(Earlier part left out) ' . mb_substr($x, -15000) : $x];
        if (count($out['write']) >= 20) break;
    }
    return $out;
}

// ---------- on the pages ----------

/** Where a reply stands: todo, answered (you wrote last), done or none (no reply at all). */
function talk_state(array $c): string
{
    if ($c['talk_last'] === '' && $c['status'] !== 'Replied') return 'none';
    if ($c['status'] === 'Do not contact') return 'done';
    if ($c['done_for'] !== '' && $c['done_for'] === ($c['talk_last'] ?: TALK_FIRST)) return 'done';
    return $c['talk_ours'] ? 'answered' : 'todo';
}

/** The summary fits only the reply it was written for. */
function talk_summed(array $c): bool { return $c['sum_for'] !== '' && $c['sum_for'] === $c['talk_last']; }

function talk_chip(array $c): string { return talk_summed($c) ? '<span class="chip s-' . (TALK_LABELS[$c['sum_label']] ?? 'draft') . '">' . h($c['sum_label']) . '</span>' : ''; }

function talk_button(array $c, string $back): string
{
    $s = talk_state($c);
    if ($s === 'none' || $c['status'] === 'Do not contact') return '';
    return '<form method="post" action="' . h(url('outreach_replies')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="last" value="' . h($c['talk_last'] ?: TALK_FIRST) . '"><input type="hidden" name="back" value="' . h($back) . '"><button class="btn sm" type="submit" name="act" value="' . ($s === 'done' ? 'open' : 'done') . '">' . ($s === 'done' ? 'Not done yet' : 'Mark as done') . '</button></form>';
}

/** How many replies still need the owner. */
function talk_todo(): int
{
    return count(array_filter(q('SELECT * FROM outreach_contacts WHERE ' . TALK_OF, [or_live() ? 0 : 1])->fetchAll(), function ($c) { return talk_state($c) === 'todo'; }));
}
