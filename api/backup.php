<?php
// The owner's nightly backup script collects its copies here (see circulr-app/erp/lib/backup.php).
// Every request needs the backup key made in the ERP. Only its hash is stored.
require dirname(__DIR__, 2) . '/circulr-app/erp/erp.php';
send_security_headers();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
$key = is_array($in) && is_string($in['key'] ?? null) ? $in['key'] : '';
if (!db()) json_out(['ok' => false, 'error' => 'The ERP database is not connected.'], 503);
if (!night_on() || !hash_equals(setting('night_key'), hash('sha256', $key))) json_out(['ok' => false, 'error' => 'The backup key is wrong. Make a new one in the ERP: Admin, Backups.'], 403);
try {
    switch ($in['act'] ?? '') {
        case 'ping': set_setting('night_seen', date('Y-m-d H:i:s')); json_out(['ok' => true]);
        case 'plan': json_out(['ok' => true] + night_plan());
        case 'part': night_send(($in['what'] ?? '') === 'web' ? 'web' : 'erp', max(1, (int)($in['n'] ?? 1)));
        case 'done':
            $why = clean_text($in['error'] ?? '', 300);
            if (!empty($in['erp'])) set_setting('night_ok', date('Y-m-d H:i:s')); // the records arrived, even if the website's copy did not
            set_setting('night_error', $why);
            set_setting('night_last', clean_text($in['summary'] ?? '', 300));
            erp_log($why === '' ? 'night_backup' : 'night_backup_problem', $why !== '' ? $why : clean_text($in['summary'] ?? '', 200));
            json_out(['ok' => true]);
        default: json_out(['ok' => false, 'error' => 'act'], 400);
    }
} catch (Throwable $e) {
    error_log('backup: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The ERP couldn’t make the backup: ' . clean_text($e->getMessage(), 150)], 500);
}
