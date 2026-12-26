<?php
// The outreach Gmail script talks to the ERP here (see circulr-app/erp/lib/outreach.php).
// Every request needs the connection key made in the ERP. Only its hash is stored.
require dirname(__DIR__, 2) . '/circulr-app/erp/erp.php';
send_security_headers();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 4000000), true);
$key = is_array($in) && is_string($in['key'] ?? null) ? $in['key'] : '';
if (!db()) json_out(['ok' => false, 'error' => 'The ERP database is not connected.'], 503);
if (or_get('key') === '' || !hash_equals(or_get('key'), hash('sha256', $key))) json_out(['ok' => false, 'error' => 'The connection key is wrong. Make a new one in the ERP: Outreach, Settings.'], 403);
try {
    if (!q("SELECT GET_LOCK('circulr_outreach', 20)")->fetchColumn()) json_out(['ok' => false, 'error' => 'busy'], 503);
    $run = (int)($in['run'] ?? 0);
    switch ($in['act'] ?? '') {
        case 'ping': $out = ['mode' => or_get('mode')]; break;
        case 'hello': $out = or_hello($in); break;
        case 'found': $out = ['alert' => or_found($run, $in)]; break;
        case 'next': $out = or_next($run); break;
        case 'result': or_result($in); $out = []; break;
        case 'feed': $out = (!empty($in['contacts']) || !empty($in['none']) ? or_feed_add($in) : []) + (is_array($in['tags'] ?? null) ? ['tagged' => or_feed_tags(array_filter($in['tags'], 'is_array'))] : []) + ['brands' => or_feed_brands()]; break;
        case 'labels': $out = or_labels($in); break;
        case 'talks': $out = talk_api($in); break;
        case 'counts': $out = count_api($in); break;
        case 'end': or_set('last', clean_text($in['summary'] ?? '', 300)); $out = []; break;
        default: json_out(['ok' => false, 'error' => 'act'], 400);
    }
    if (($in['act'] ?? '') === 'end') backup_daily(); // the script checks in all day, so the daily copy is made even when nobody opens the ERP
    json_out(['ok' => true] + $out);
} catch (Throwable $e) {
    error_log('outreach: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The ERP had a problem with that. Nothing more was sent.'], 500);
}
