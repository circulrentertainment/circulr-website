<?php
// The finished profile PDF: opens it, hands the page over to be made into a PDF, and keeps the result. Owner only.
$json = function (array $o, int $code = 200): void { http_response_code($code); header('Content-Type: application/json'); echo json_encode($o, JSON_UNESCAPED_UNICODE); exit; };

// One artist out of a profiles file: fills what's empty, and never changes what's already here
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'load') {
    $x = json_decode((string)($_POST['one'] ?? ''), true);
    $name = is_array($x) ? clean_text($x['name'] ?? '', 120) : '';
    if ($name === '') $json(['ok' => false, 'why' => 'Not a profiles file.'], 400);
    $a = q('SELECT * FROM outreach_artists WHERE name = ?', [$name])->fetch();
    if (!$a && is_array($x['add'] ?? null)) {
        $g = isset(OR_GENDERS[$x['add']['gender'] ?? '']) ? $x['add']['gender'] : '';
        [, $she, $her] = OR_GENDERS[$g] ?? OR_GENDERS['other'];
        $o = ['name' => $name, 'gender' => $g, 'she' => $she, 'her' => $her];
        foreach (['first_name' => 60, 'act' => 80, 'instagram' => 80, 'ig_url' => 250, 'fit' => 500, 'audience' => 500] as $k => $n) $o[$k] = clean_text($x['add'][$k] ?? '', $n);
        if ($o['ig_url'] !== '' && !or_url($o['ig_url'])) $o['ig_url'] = '';
        q('INSERT INTO outreach_artists (' . implode(', ', array_keys($o)) . ') VALUES (' . implode(', ', array_fill(0, count($o), '?')) . ')', array_values($o));
        $a = or_artist((int)db()->lastInsertId());
    }
    if (!$a) $json(['ok' => false, 'why' => 'not in Outreach']);
    $set = [];
    // Their sentences come from the artist's details. The file's own are used only while those are empty.
    foreach (['fit' => 'say', 'audience' => 'aud'] as $k => $w) if (is_array($x['pf'] ?? null) && $a[$k] === '' && is_string($x[$w] ?? null)) $x['pf'][$w] = $x[$w];
    if ((string)$a['pf'] === '' && is_array($x['pf'] ?? null)) $set['pf'] = json_encode(pf_data(['pf' => json_encode($x['pf'])]), JSON_UNESCAPED_UNICODE);
    if ($a['photo'] === '' && doc_upload_error('photo', true) === '' && cert_type($_FILES['photo']['tmp_name']) !== 'pdf') $set['photo'] = doc_store('photo', 'artist-photos', 'a' . $a['id'] . '-' . bin2hex(random_bytes(6)));
    if ($set) q('UPDATE outreach_artists SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ?', array_merge(array_values($set), [$a['id']]));
    $json(['ok' => true, 'id' => (int)$a['id'], 'state' => pf_state(or_artist((int)$a['id']))]);
}

$a = or_artist(get_int('id'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$a) $json(['ok' => false], 404);
    if (post('mark', 32) !== pf_mark($a)) $json(['ok' => false, 'why' => 'It changed in the meantime.'], 409);
    if (($e = doc_upload_error('pdf', true)) !== '' || cert_type($_FILES['pdf']['tmp_name']) !== 'pdf') $json(['ok' => false, 'why' => $e ?: 'Not a PDF.'], 400);
    q('UPDATE outreach_artists SET pf_pdf = ?, pf_mark = ? WHERE id = ?', [doc_store('pdf', 'artist-profiles', 'p' . $a['id']), pf_mark($a), $a['id']]);
    $json(['ok' => true]);
}
if (!empty($_GET['part'])) {
    if (!$a) $json(['ok' => false], 404);
    $json(['ok' => true, 'html' => pf_poster($a, true), 'mark' => pf_mark($a), 'state' => pf_state($a)]);
}
if (!$a || pf_pdf_file($a) === '') { flash('There’s no profile PDF yet. Open the artist’s profile to make it.', 'warn'); redirect($a ? 'outreach_profile' : 'outreach_artists', $a ? ['id' => $a['id']] : []); }
doc_send(pf_pdf_file($a), $a['name'] . ' - Circulr Entertainment');
