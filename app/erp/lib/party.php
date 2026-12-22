<?php
// Clients and vendors: one set of rules for the client page and the "new client" box on an invoice.

const PARTY_BLANK = ['kind' => 'client', 'name' => '', 'gstin' => '', 'pan' => '', 'address' => '', 'city' => '', 'state_code' => '', 'email' => '', 'phone' => ''];

/** Reads the fields from a form. $prefix is '' on the client page and 'np_' in the invoice's new-client box. */
function party_from_post(string $prefix = '', string $kind = 'client'): array
{
    $g = function ($k, $max) use ($prefix) { return post($prefix . $k, $max); };
    $v = ['kind' => in_array($_POST[$prefix . 'kind'] ?? $kind, ['client', 'vendor', 'both'], true) ? ($_POST[$prefix . 'kind'] ?? $kind) : 'client',
          'name' => $g('name', 200), 'gstin' => strtoupper(str_replace(' ', '', $g('gstin', 20))), 'pan' => strtoupper(str_replace(' ', '', $g('pan', 12))),
          'address' => $g('address', 1000), 'city' => $g('city', 80), 'state_code' => $g('state_code', 2), 'email' => $g('email', 190), 'phone' => $g('phone', 40)];
    if ($v['gstin'] !== '' && gstin_valid($v['gstin'])) {
        if ($v['state_code'] === '') $v['state_code'] = substr($v['gstin'], 0, 2);
        if ($v['pan'] === '') $v['pan'] = substr($v['gstin'], 2, 10);
    }
    return $v;
}

function party_error(array $v, int $id = 0): string
{
    if ($v['name'] === '') return 'Add the client’s name.';
    if ($v['gstin'] !== '' && !gstin_valid($v['gstin'])) return 'That GSTIN doesn’t look right: it should be 15 characters, like 27AAAAA0000A1Z5.';
    if ($v['gstin'] !== '' && substr($v['gstin'], 0, 2) !== $v['state_code']) return 'The GSTIN starts with ' . substr($v['gstin'], 0, 2) . ' (' . state_name(substr($v['gstin'], 0, 2)) . ') but the state chosen is different.';
    if ($v['pan'] !== '' && !pan_valid($v['pan'])) return 'That PAN doesn’t look right: it should be like AAAAA0000A.';
    if (!isset(GST_STATES[$v['state_code']])) return 'Choose the state.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return 'That email doesn’t look right.';
    if ($v['gstin'] !== '') {
        $dupe = q('SELECT id, name FROM erp_parties WHERE gstin = ? AND id <> ? LIMIT 1', [$v['gstin'], $id])->fetch();
        if ($dupe) return $dupe['name'] . ' already has this GSTIN.';
    }
    return '';
}

function party_save(array $v, int $id = 0): int
{
    $args = [$v['kind'], $v['name'], $v['gstin'], $v['pan'], $v['address'], $v['city'], $v['state_code'], $v['email'], $v['phone']];
    if ($id) {
        q('UPDATE erp_parties SET kind = ?, name = ?, gstin = ?, pan = ?, address = ?, city = ?, state_code = ?, email = ?, phone = ? WHERE id = ?', array_merge($args, [$id]));
        return $id;
    }
    q('INSERT INTO erp_parties (kind, name, gstin, pan, address, city, state_code, email, phone, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())', $args);
    return (int)db()->lastInsertId();
}

/** What an uploaded GST certificate is: 'pdf', 'jpg' or 'png', or '' if it is none of these. */
function cert_type(string $tmp): string
{
    if ((string)file_get_contents($tmp, false, null, 0, 5) === '%PDF-') return 'pdf';
    $info = @getimagesize($tmp);
    if ($info && $info['mime'] === 'image/jpeg') return 'jpg';
    if ($info && $info['mime'] === 'image/png') return 'png';
    return '';
}

/** Checks an uploaded GST certificate (PDF, JPG or PNG, up to 8 MB). Returns '' if there is none or it is fine. */
function party_cert_error(string $field): string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return 'The GST certificate is too large for the server. Use a file under 8 MB.';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The GST certificate didn’t upload. Try again.';
    if ($f['size'] > 8 * 1048576) return 'The GST certificate must be under 8 MB.';
    if (cert_type($f['tmp_name']) === '') return 'The GST certificate must be a PDF, JPG or PNG.';
    return '';
}

/** Keeps the certificate in the private folder, out of the website. */
function party_cert_store(int $id, string $field): void
{
    if (party_cert_error($field) !== '' || empty($_FILES[$field]['tmp_name']) || !is_uploaded_file($_FILES[$field]['tmp_name'])) return;
    $ext = cert_type($_FILES[$field]['tmp_name']);
    $dir = CIRCULR_PRIVATE . '/gst-certs';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $name = 'party-' . $id . '.' . $ext;
    if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $name)) {
        @chmod($dir . '/' . $name, 0600);
        q('UPDATE erp_parties SET cert_file = ? WHERE id = ?', [$name, $id]);
    }
}

/** The fields, with hooks the certificate reader fills in. */
function party_fields(array $v, string $prefix = ''): string
{
    $n = function ($k) use ($prefix) { return h($prefix . $k); };
    return '<label>Name (as printed on the invoice)<input name="' . $n('name') . '" value="' . h($v['name']) . '" maxlength="200" data-f="name"></label>'
        . '<label>GSTIN<input name="' . $n('gstin') . '" value="' . h($v['gstin']) . '" maxlength="15" class="mono up" placeholder="Leave empty if not registered" data-gstin data-f="gstin"></label>'
        . '<label>PAN<input name="' . $n('pan') . '" value="' . h($v['pan']) . '" maxlength="10" class="mono up" placeholder="Filled from the GSTIN" data-f="pan"></label>'
        . '<label>State<select name="' . $n('state_code') . '" data-state data-f="state"><option value="">Choose…</option>' . state_options((string)$v['state_code']) . '</select></label>'
        . '<label class="span2">Address (each line as it should print)<textarea name="' . $n('address') . '" rows="3" data-f="address">' . h($v['address']) . '</textarea></label>'
        . '<label>City<input name="' . $n('city') . '" value="' . h($v['city']) . '" maxlength="80" data-f="city"></label>'
        . '<label>Email (optional)<input type="email" name="' . $n('email') . '" value="' . h($v['email']) . '" maxlength="190"></label>'
        . '<label>Phone (optional)<input name="' . $n('phone') . '" value="' . h($v['phone']) . '" maxlength="40"></label>';
}

/** The upload button that reads a GST certificate in the browser and fills the fields above. */
function cert_reader(string $field): string
{
    return '<div class="span2 certbox" data-cert>'
        . '<label class="certpick"><span class="btn sm">Upload GST certificate (PDF, JPG or PNG)</span>'
        . '<input type="file" name="' . h($field) . '" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" class="sr" data-cert-file></label>'
        . '<span class="hint" data-cert-msg>The ERP reads the GSTIN, PAN, name and address from it. A photo or scan takes a little longer. Check the details before saving.</span></div>';
}
