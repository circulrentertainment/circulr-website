<?php
// Opens the original file an invoice, bill or expense was uploaded from, out of the private folder.
$isExp = ($_GET['k'] ?? '') === 'expense';
$isNote = ($_GET['k'] ?? '') === 'note';
$inv = $isExp ? expense(get_int('id')) : ($isNote ? note(get_int('id')) : invoice(get_int('id')));
$file = $inv ? ($isExp ? expense_file_path($inv) : ($isNote ? note_file_path($inv) : invoice_file_path($inv))) : '';
$label = $inv ? ($isExp ? 'Expense ' . expense_label($inv) : ($isNote ? note_label($inv) : invoice_label($inv))) : '';
if ($file === '') { http_response_code(404); exit('Not found'); }
header_remove('Content-Security-Policy');
header('Content-Security-Policy: sandbox');
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
header('Content-Type: ' . (['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="' . trim(preg_replace('/[^A-Za-z0-9 .-]+/', '-', $label), '-') . '.' . $ext . '"');
readfile($file);
exit;
