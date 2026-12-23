<?php
// Opens a signed contract or a TDS certificate from the private folder.
if (($_GET['k'] ?? '') === 'tds') {
    $c = q('SELECT * FROM erp_tds_certs WHERE id = ?', [get_int('id')])->fetch();
    doc_send($c ? tds_cert_file($c) : '', 'TDS certificate ' . ($c['quarter'] ?? ''));
}
$c = contract(get_int('id'));
doc_send($c ? contract_file($c) : '', $c ? $c['title'] . ' ' . $c['who'] : '');
