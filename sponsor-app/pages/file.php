<?php
$f = one('files', (int)get('id')); if (!$f || $f['path'] === '' || (!sees_money() && !in_array($f['kind'], ['proof', 'artwork'], true))) { http_response_code(404); plain('That file is not here', 'It may be in the Bin.'); return; } send_file($f);
