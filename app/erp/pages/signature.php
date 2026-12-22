<?php
// Serves the signature image from circulr-private (never from public_html), to the signed-in owner only.
$f = CIRCULR_PRIVATE . '/signature.img';
$info = is_file($f) ? @getimagesize($f) : false;
if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true)) { http_response_code(404); exit; }
header('Content-Type: ' . $info['mime']);
header('Content-Length: ' . filesize($f));
readfile($f);
