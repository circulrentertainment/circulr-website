<?php
// Serves an artist's profile photo from circulr-private, to the signed-in owner only.
$a = or_artist(get_int('id'));
$f = $a ? pf_photo_file($a) : '';
$info = $f !== '' ? @getimagesize($f) : false;
if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg'], true)) { http_response_code(404); exit; }
header('Content-Type: ' . $info['mime']);
header('Content-Length: ' . filesize($f));
readfile($f);
