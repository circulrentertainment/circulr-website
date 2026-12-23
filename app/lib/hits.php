<?php
declare(strict_types=1);

/*
 * Visitor counts for the public website, kept in our own database.
 * No cookies, and no IP address is stored. "visitor" is a code made from the address, the browser and the date
 * with the secret salt: it changes every day, so nobody can be followed from one day to the next.
 */

const HIT_KINDS = [
    'view',    // a page was opened; source is set on the first page of a visit
    'profile', // an artist's Instagram or YouTube link was tapped
    'pick',    // an artist was added to the shortlist
    'contact', // call, WhatsApp or email was tapped
    'open',    // the booking form was opened; label is the artist or what it was opened for
    'step',    // its questions were reached; label is the type of request
    'start',   // the person began filling it in
    'error',   // Send was pressed but something was missing; label is the question
    'left',    // the form was closed without sending; label is the last question touched
    'sent',    // the request was sent; label is the artist
];

/** Checks one hit from the website. Returns the cleaned row, or null when it isn't one of ours. */
function hit_clean(array $in): ?array
{
    $kind = is_string($in['k'] ?? null) ? $in['k'] : '';
    $page = is_string($in['p'] ?? null) ? $in['p'] : '';
    if (!in_array($kind, HIT_KINDS, true)) return null;
    if (!preg_match('#^/(?:[a-z0-9-]{1,40}/){0,3}$#', $page)) return null;
    $label = clean_text(preg_replace('/\s+/u', ' ', is_string($in['l'] ?? null) ? $in['l'] : '') ?? '', 80);
    $source = $kind === 'view' ? hit_source(is_string($in['r'] ?? null) ? $in['r'] : '') : '';
    $device = in_array($in['d'] ?? '', ['Phone', 'Tablet', 'Computer'], true) ? $in['d'] : '';
    return ['kind' => $kind, 'page' => $page, 'label' => $kind === 'view' ? '' : $label, 'source' => $source, 'device' => $device];
}

/** 'direct', a website's name, or '' when this isn't the first page of a visit. */
function hit_source(string $r): string
{
    $r = strtolower(trim($r));
    if ($r === '' || $r === 'direct') return $r;
    $known = ['google.' => 'Google', 'bing.' => 'Bing', 'duckduckgo.' => 'DuckDuckGo', 'yahoo.' => 'Yahoo', 'instagram.' => 'Instagram', 'facebook.' => 'Facebook', 'fb.' => 'Facebook',
        'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'youtube.' => 'YouTube', 'youtu.be' => 'YouTube', 'linkedin.' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 't.co' => 'X (Twitter)', 'twitter.' => 'X (Twitter)',
        'chatgpt.' => 'ChatGPT', 'claude.ai' => 'Claude', 'perplexity.' => 'Perplexity', 'gemini.' => 'Gemini'];
    $r = preg_replace('/^(www|m|l|lm|out|com)\./', '', $r) ?? $r;
    foreach ($known as $k => $n) if (strpos($r . '.', $k) === 0 || strpos($r, '.' . $k) !== false) return $n;
    return preg_match('/^[a-z0-9][a-z0-9.-]{1,58}$/', $r) ? $r : 'direct';
}

function hit_is_bot(string $ua): bool
{
    return $ua === '' || (bool)preg_match('/bot\b|crawl|spider|slurp|preview|headless|lighthouse|facebookexternalhit|whatsapp\/|curl|wget|python|monitor/i', $ua);
}

function hit_visitor(string $ip, string $ua, string $day): string
{
    return substr(hash('sha256', config('salt') . '|visit|' . $day . '|' . $ip . '|' . $ua), 0, 16);
}

function hit_save(array $h, string $visitor): bool
{
    $pdo = db();
    if (!$pdo) return false;
    // Limits, so nobody can fill the table: per visitor, and for the whole site
    $q = $pdo->prepare('SELECT COUNT(*) FROM site_hits WHERE visitor = ? AND at >= CURDATE()');
    $q->execute([$visitor]);
    if ((int)$q->fetchColumn() >= 300) return false;
    if ((int)$pdo->query('SELECT COUNT(*) FROM site_hits WHERE at >= CURDATE()')->fetchColumn() >= 50000) return false;
    return $pdo->prepare('INSERT INTO site_hits (at, visitor, kind, page, label, source, device) VALUES (NOW(), ?, ?, ?, ?, ?, ?)')
        ->execute([$visitor, $h['kind'], $h['page'], $h['label'], $h['source'], $h['device']]);
}
