<?php
declare(strict_types=1);

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Cache-Control: no-store');
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** True when the request comes from one of our own pages (or carries no Origin, e.g. same-origin GET). */
function origin_ok(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref === '') return false;
        $p = parse_url($ref);
        $origin = ($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
    }
    $allowed = config('allowed_origins') ?: [];
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host !== '') {
        $allowed[] = 'https://' . $host;
        $allowed[] = 'http://' . $host;
    }
    return in_array(rtrim($origin, '/'), $allowed, true);
}

function client_ip_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return hash('sha256', (string)config('salt') . '|' . $ip);
}

/** Text from user input: trimmed, control characters removed, capped. */
function clean_text($v, int $max = 500): string
{
    $v = is_scalar($v) ? (string)$v : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    $v = trim($v);
    return mb_substr($v, 0, $max);
}
