<?php
declare(strict_types=1);

const BOOKING_FIELDS = [
    // key => [label, max length]
    'request' => ['Request', 120], 'artist' => ['Artist', 160], 'artist_city' => ['Artist city', 120],
    'what' => ['What', 500], 'name' => ['Name', 160], 'org' => ['Organisation', 200],
    'date' => ['Date(s)', 60], 'flexible' => ['Flexible', 3], 'city' => ['City / venue', 200],
    'audience' => ['Audience / guests', 60], 'budget' => ['Budget', 60], 'phone' => ['Phone', 40],
    'email' => ['Email', 190], 'extra' => ['Extra', 2000], 'details' => ['Details', 4000], 'page' => ['Page', 200],
];

/** Cleans and checks a booking. Returns [data, errors]. */
function booking_validate(array $in): array
{
    $d = [];
    foreach (BOOKING_FIELDS as $k => [, $max]) $d[$k] = clean_text($in[$k] ?? '', $max);
    $d['flexible'] = $d['flexible'] === 'Yes' ? 'Yes' : 'No';
    $err = [];
    if ($d['request'] === '') $err[] = 'request';
    if ($d['name'] === '') $err[] = 'name';
    if (!preg_match('/^[+\d][\d\s-]{8,}$/', $d['phone'])) $err[] = 'phone';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err[] = 'email';
    return [$d, $err];
}

/** True when this visitor has sent too many requests recently. */
function booking_rate_limited(string $ipHash, int $max = 5, int $minutes = 10): bool
{
    $pdo = db();
    if ($pdo) {
        $q = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE ip_hash = ? AND received_at > (NOW() - INTERVAL ? MINUTE)');
        $q->execute([$ipHash, $minutes]);
        return (int)$q->fetchColumn() >= $max;
    }
    // No database yet: a small file counter in the private folder.
    $dir = CIRCULR_PRIVATE . '/ratelimit';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $f = $dir . '/' . substr($ipHash, 0, 32);
    $now = time();
    $hits = array_filter(array_map('intval', @file($f, FILE_IGNORE_NEW_LINES) ?: []), fn($t) => $t > $now - $minutes * 60);
    if (count($hits) >= $max) return true;
    $hits[] = $now;
    @file_put_contents($f, implode("\n", $hits), LOCK_EX);
    return false;
}

function booking_save(array $d, string $ipHash): ?int
{
    $pdo = db();
    if (!$pdo) return null;
    $q = $pdo->prepare('INSERT INTO bookings (received_at, request, artist, artist_city, what, name, org, event_date, flexible, city, audience, budget, phone, email, extra, details, page, ip_hash)
        VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $q->execute([$d['request'], $d['artist'], $d['artist_city'], $d['what'], $d['name'], $d['org'], $d['date'], $d['flexible'],
        $d['city'], $d['audience'], $d['budget'], $d['phone'], $d['email'], $d['extra'], $d['details'], $d['page'], $ipHash]);
    return (int)$pdo->lastInsertId();
}

function booking_mark(int $id, string $col): void
{
    if (!in_array($col, ['emailed', 'sheet_copied'], true) || !($pdo = db())) return;
    $pdo->prepare("UPDATE bookings SET $col = 1 WHERE id = ?")->execute([$id]);
}

function booking_email(array $d, ?int $id): bool
{
    $to = (string)config('mail.notify');
    $from = (string)config('mail.from');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) return false;
    $noNl = fn(string $s) => str_replace(["\r", "\n"], ' ', $s);
    $lines = [];
    foreach (BOOKING_FIELDS as $k => [$label]) if ($d[$k] !== '') $lines[] = $label . ': ' . $d[$k];
    if ($id) $lines[] = 'Booking no.: ' . $id;
    $subject = 'New ' . $d['request'] . ' request' . ($d['artist'] !== '' ? ' — ' . $d['artist'] : '') . ' from ' . $d['name'];
    $headers = [
        'From: Circulr Website <' . $from . '>',
        'Reply-To: ' . $noNl($d['email']),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    return @mail($to, mb_encode_mimeheader($noNl($subject), 'UTF-8'), implode("\n", $lines) . "\n", implode("\r\n", $headers), '-f' . $from);
}

/** Sends a copy to the Google Sheet (the Apps Script web app), if one is set. */
function booking_to_sheet(array $d): bool
{
    $url = (string)config('sheet_url');
    if (!preg_match('#^https://script\.google\.com/macros/s/[\w-]+/exec$#', $url) || !function_exists('curl_init')) return false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($d, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: text/plain;charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false || $code >= 400) { error_log("sheet: HTTP $code"); return false; }
    $j = json_decode((string)$body, true);
    return !is_array($j) || !empty($j['ok']);
}
