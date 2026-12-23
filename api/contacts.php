<?php
// The daily contact search adds people to Outreach here (see circulr-app/erp/lib/outreach.php).
// Its key can only do two things: read which brands have nobody yet, and add people to brands already in the ERP.
// It can't see contacts, change or remove anything, or write or send an email.
require dirname(__DIR__, 2) . '/circulr-app/erp/erp.php';
send_security_headers();
$key = (string)($_SERVER['HTTP_X_IMPORT_KEY'] ?? '');
if (!db()) json_out(['ok' => false, 'error' => 'The ERP database is not connected.'], 503);
if (or_get('feed_key') === '' || !hash_equals(or_get('feed_key'), hash('sha256', $key))) json_out(['ok' => false, 'error' => 'The import key is wrong. Make a new one in the ERP: Outreach, Settings.'], 403);
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        or_set('feed_seen', date('Y-m-d H:i:s'));
        json_out(['ok' => true, 'brands' => or_feed_brands()]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 1000000), true);
    if (!is_array($in)) json_out(['ok' => false, 'error' => 'Send JSON.'], 400);
    if (!q("SELECT GET_LOCK('circulr_outreach', 20)")->fetchColumn()) json_out(['ok' => false, 'error' => 'busy'], 503);
    json_out(or_feed_add($in) + ['ok' => true]);
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('contacts: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The ERP had a problem with that. Nothing was added.'], 500);
}
