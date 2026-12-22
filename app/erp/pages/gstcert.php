<?php
// Opens a client's or vendor's GST certificate from the private folder.
$p = party(get_int('id'));
$file = $p && $p['cert_file'] !== '' ? CIRCULR_PRIVATE . '/gst-certs/' . basename($p['cert_file']) : '';
if ($file === '' || !is_file($file)) { http_response_code(404); exit('Not found'); }
header_remove('Content-Security-Policy');
header('Content-Security-Policy: sandbox');
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
header('Content-Type: ' . (['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="GST certificate - ' . preg_replace('/[^A-Za-z0-9 .-]/', '', $p['name']) . '.' . $ext . '"');
readfile($file);
exit;
