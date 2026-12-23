<?php
// Visitor counts from the website (see circulr-app/lib/hits.php). Always answers with an empty page.
require dirname(__DIR__, 2) . '/circulr-app/bootstrap.php';
require CIRCULR_APP . '/lib/hits.php';
send_security_headers();
http_response_code(204);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !origin_ok()) exit;
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
if (hit_is_bot($ua)) exit;
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 2000), true);
$h = is_array($in) ? hit_clean($in) : null;
if (!$h) exit;
try { hit_save($h, hit_visitor((string)($_SERVER['REMOTE_ADDR'] ?? ''), $ua, date('Y-m-d'))); } catch (Throwable $e) { error_log('hit: ' . $e->getMessage()); }
