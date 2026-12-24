<?php
/**
 * Circulr Sponsorship ERP. Independent of the billing ERP: its own code, sign-in, files and tables (spo_...).
 * Lives in ~/circulr-sponsorships, outside public_html. Works on PHP 7.4 and 8.x.
 */
declare(strict_types=1);

const SPO_ASSETS = '1';
const PRE = 'spo_';
const IDLE = 7200;
const MAX_SESSION = 43200;
define('SPO_DIR', __DIR__);
define('SPO_PRIVATE', getenv('CIRCULR_PRIVATE') ?: dirname(__DIR__) . '/circulr-private');
define('SPO_FILES', SPO_PRIVATE . '/sponsorship-files');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', SPO_PRIVATE . '/sponsorship-errors.log');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/logic.php';
require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/seed.php';
require_once __DIR__ . '/cue.php';

/** The database. A 'sponsorships_db' entry in config.php puts this ERP in a database of its own. */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    $file = SPO_PRIVATE . '/config.php';
    $cfg = is_file($file) ? (require $file) : [];
    $c = is_array($cfg) ? ($cfg['sponsorships_db'] ?? $cfg['db'] ?? null) : null;
    if (!is_array($c) || empty($c['name']) || empty($c['user'])) return null;
    try {
        $p = new PDO('mysql:host=' . (($c['host'] ?? '') ?: 'localhost') . ';dbname=' . $c['name'] . ';charset=utf8mb4', $c['user'], (string)($c['pass'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        $p->exec("SET time_zone = '+05:30'");
        db_ready($p);
        $pdo = $p;
    } catch (Throwable $e) {
        error_log('db: ' . $e->getMessage());
    }
    return $pdo;
}

/** Runs a query. {name} is one of our tables. */
function q(string $sql, array $a = []): PDOStatement
{
    $s = db()->prepare(preg_replace('/\{(\w+)\}/', PRE . '$1', $sql));
    $s->execute(array_values($a));
    return $s;
}
function val(string $sql, array $a = []) { return q($sql, $a)->fetchColumn(); }

/** Rows that are not in the bin. */
function rows(string $t, string $where = '1', array $a = [], string $order = 'id'): array { return q("SELECT * FROM {{$t}} WHERE gone IS NULL AND ($where) ORDER BY $order", $a)->fetchAll(); }
function one(string $t, int $id): ?array { return $id ? (q("SELECT * FROM {{$t}} WHERE id = ? AND gone IS NULL", [$id])->fetch() ?: null) : null; }

/** id => row, read once per page. Includes rows in the bin, so old records still show their names. */
function by_id(string $t, bool $fresh = false): array
{
    static $c = [];
    if ($t === '') { $c = []; return []; }
    if ($fresh || !isset($c[$t])) { $c[$t] = []; foreach (q("SELECT * FROM {{$t}}") as $r) $c[$t][(int)$r['id']] = $r; }
    return $c[$t];
}
function name_of(string $t, $id): string { return (string)(by_id($t)[(int)$id][NAME_OF[$t] ?? 'name'] ?? ''); }

/** Adds a row (id 0) or changes one. Only columns in the schema are written. */
function put(string $t, array $r, int $id = 0): int
{
    $r = array_intersect_key($r, SCHEMA[$t][2] + ['demo' => 1, 'gone' => 1, 'made' => 1]);
    if ($id) {
        if ($r) q("UPDATE {{$t}} SET " . implode(', ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($r))) . ' WHERE id = ?', array_merge(array_values($r), [$id]));
        by_id('');
        return $id;
    }
    by_id('');
    $r += ['made' => date('Y-m-d H:i:s')];
    // What hangs on a dummy record is dummy too, so clearing leaves nothing behind.
    if (!isset($r['demo'])) foreach (['partner_id' => 'partners', 'contract_id' => 'contracts', 'deal_id' => 'deals', 'invoice_id' => 'invoices'] as $k => $of) if (!empty($r[$k])) { $r['demo'] = (int)val("SELECT demo FROM {{$of}} WHERE id = ?", [$r[$k]]); break; }
    q("INSERT INTO {{$t}} (`" . implode('`, `', array_keys($r)) . '`) VALUES (' . implode(', ', array_fill(0, count($r), '?')) . ')', array_values($r));
    return (int)db()->lastInsertId();
}

function setting(string $k, string $or = '', ?string $new = null): string
{
    static $all = null;
    if ($all === null) $all = q('SELECT k, v FROM {settings}')->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($new !== null) { q('INSERT INTO {settings} (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $new]); $all[$k] = $new; }
    return (string)($all[$k] ?? $or);
}

function clean($v, int $max = 255): string
{
    $v = is_scalar($v) ? (string)$v : '';
    return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? ''), 0, $max);
}
function post(string $k, int $max = 255): string { return clean($_POST[$k] ?? '', $max); }
function get(string $k, int $max = 100): string { return clean($_GET[$k] ?? '', $max); }
function num($v): float { $v = str_replace([',', '₹', ' '], '', is_scalar($v) ? (string)$v : ''); return is_numeric($v) ? (float)$v : 0.0; }
function real_date(string $d): bool { return (bool)preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
function new_token(): string { return bin2hex(random_bytes(16)); }

/** Something worth seeing later on the sponsor's page. */
function note(int $partner, string $kind, string $text, string $who = '', ?int $demo = null, string $at = ''): void
{
    put('activity', ['partner_id' => $partner ?: null, 'kind' => $kind, 'text' => mb_substr($text, 0, 255), 'who' => $who !== '' ? $who : (me()['name'] ?? 'System')] + ($demo === null ? [] : ['demo' => $demo]) + ($at !== '' ? ['made' => $at] : []));
}

// Pages open without signing in: they carry a private link instead.
const OPEN_PAGES = ['login', 'setup', 'portal', 'proposal', 'sign', 'pass'];
const GUEST_PAGES = ['home', 'deliveries', 'delivery', 'tasks', 'events', 'event', 'file', 'logout', 'account', 'edit'];
const PAGES = ['home', 'pipeline', 'deal', 'inventory', 'asset', 'mailings', 'mailing', 'partners', 'partner', 'contracts', 'contract', 'reader', 'renewals', 'deliveries', 'delivery', 'tasks', 'events', 'event', 'hospitality', 'leads',
    'invoices', 'invoice', 'reports', 'report', 'activation', 'audience', 'cue', 'team', 'settings', 'bin', 'find', 'edit', 'export', 'file', 'account', 'logout'];

function spo_main(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; worker-src 'self' blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    if (force_https()) return;
    if (!db()) { plain('The database is not connected', 'Check the database details in circulr-private/config.php.'); return; }
    $p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
    if (!in_array($p, array_merge(PAGES, OPEN_PAGES), true)) $p = 'home';
    $open = in_array($p, OPEN_PAGES, true);
    session_open($open && $p !== 'login' && $p !== 'setup' ? 'guest' : 'erp');
    if (!$open || $p === 'login') {
        if (!has_owner()) go('setup');
        if (!$open && !me()) go('login');
    }
    if ($p === 'setup' && has_owner()) go('login');
    if (!$open && !allowed($p)) { http_response_code(403); page('Not for your access', ''); echo '<section class="card"><p>Your access covers tasks, deliveries and events. Ask the owner if you need more.</p></section>'; page_end(); return; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (!$open || in_array($p, ['portal', 'proposal', 'sign', 'pass'], true)) { act($p, post('do', 40)); return; }
    }
    require SPO_DIR . '/pages/' . $p . '.php';
}
