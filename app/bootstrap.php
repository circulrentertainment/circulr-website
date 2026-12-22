<?php
/**
 * Shared start-up for every Circulr PHP endpoint.
 * Lives in ~/circulr-app on the server (outside public_html). Public entry files
 * in public_html only `require` this file.
 */
declare(strict_types=1);

const CIRCULR_APP = __DIR__;
define('CIRCULR_PRIVATE', getenv('CIRCULR_PRIVATE') ?: dirname(__DIR__) . '/circulr-private');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', CIRCULR_PRIVATE . '/php-errors.log');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/http.php';

function config(?string $key = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = CIRCULR_PRIVATE . '/config.php';
        $cfg = is_file($file) ? (require $file) : [];
        if (!is_array($cfg)) $cfg = [];
    }
    if ($key === null) return $cfg;
    $v = $cfg;
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return null;
        $v = $v[$k];
    }
    return $v;
}
