<?php
// Booking requests from the website form. All logic lives outside public_html in ~/circulr-app.
require dirname(__DIR__, 2) . '/circulr-app/bootstrap.php';
require CIRCULR_APP . '/lib/bookings.php';
send_security_headers();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
if (!origin_ok()) json_out(['ok' => false, 'error' => 'origin'], 403);
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) json_out(['ok' => false, 'error' => 'type'], 415);

$raw = file_get_contents('php://input', false, null, 0, 20000);
$in = json_decode((string)$raw, true);
if (!is_array($in)) json_out(['ok' => false, 'error' => 'json'], 400);

// Spam traps: a hidden field people never fill in, and forms sent within 2 seconds of opening.
if (!empty($in['website']) || (isset($in['elapsed']) && (int)$in['elapsed'] < 2000)) json_out(['ok' => true]);

[$d, $err] = booking_validate($in);
if ($err) json_out(['ok' => false, 'error' => 'invalid', 'fields' => $err], 422);

$ipHash = client_ip_hash();
if (booking_rate_limited($ipHash)) json_out(['ok' => false, 'error' => 'too_many'], 429);

$id = null;
try { $id = booking_save($d, $ipHash); } catch (Throwable $e) { error_log('booking save: ' . $e->getMessage()); }
$mailed = booking_email($d, $id);
$sheet = booking_to_sheet($d);
if ($id && $mailed) booking_mark($id, 'emailed');
if ($id && $sheet) booking_mark($id, 'sheet_copied');

if (!$id && !$mailed && !$sheet) json_out(['ok' => false, 'error' => 'not_stored'], 503);
json_out(['ok' => true]);
