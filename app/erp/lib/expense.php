<?php
// Business expenses: what it was for, by category, with the bill or receipt kept alongside.

const EXPENSE_CATEGORIES = ['Travel & transport', 'Hotels & stay', 'Food & hospitality', 'Venue & production', 'Equipment & rentals',
    'Marketing & advertising', 'Printing & stationery', 'Office rent & utilities', 'Phone & internet', 'Software & subscriptions',
    'Salaries & freelancers', 'Professional fees', 'Bank charges', 'Taxes & government fees', 'Insurance', 'Repairs & maintenance', 'Miscellaneous'];
const EXPENSE_MODES = ['UPI', 'Bank transfer', 'Card', 'Cash', 'Cheque'];
const EXPENSE_BLANK = ['id' => 0, 'exp_date' => '', 'category' => '', 'payee' => '', 'gstin' => '', 'bill_no' => '', 'description' => '',
    'amount' => 0, 'gst' => 0, 'gst_intra' => 1, 'itc' => 0, 'total' => 0, 'pay_mode' => '', 'source_file' => ''];

/** The usual categories, then any you have added yourself. */
function expense_categories(): array
{
    $own = q('SELECT DISTINCT category FROM erp_expenses ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
    $list = EXPENSE_CATEGORIES;
    foreach ($own as $c) if (!in_array(mb_strtolower($c), array_map('mb_strtolower', $list), true)) $list[] = $c;
    return $list;
}

function expense(int $id): ?array
{
    return q('SELECT * FROM erp_expenses WHERE id = ?', [$id])->fetch() ?: null;
}

function expense_label(array $e): string
{
    return $e['payee'] !== '' ? $e['payee'] : ($e['description'] !== '' ? $e['description'] : $e['category']);
}

/** Expenses between two dates (either may be ''), newest first. */
function expense_rows(string $from = '', string $to = '', string $category = ''): array
{
    $w = ['1 = 1']; $a = [];
    if ($from !== '') { $w[] = 'exp_date >= ?'; $a[] = $from; }
    if ($to !== '') { $w[] = 'exp_date <= ?'; $a[] = $to; }
    if ($category !== '') { $w[] = 'category = ?'; $a[] = $category; }
    return q('SELECT * FROM erp_expenses WHERE ' . implode(' AND ', $w) . ' ORDER BY exp_date DESC, id DESC', $a)->fetchAll();
}

/** What an expense really costs: GST you claim back isn't a cost. */
function expense_cost(array $e): float
{
    return (float)$e['total'] - ($e['itc'] ? (float)$e['gst'] : 0.0);
}

function expense_file_path(array $e): string
{
    $f = (string)($e['source_file'] ?? '');
    return preg_match('/^exp-\d+\.(pdf|jpg|png)$/', $f) && is_file(invoice_file_dir() . '/' . $f) ? invoice_file_dir() . '/' . $f : '';
}

function expense_from_post(): array
{
    $cat = post('category', 60);
    if ($cat === '__new') $cat = preg_replace('/\s+/', ' ', post('new_category', 60));
    foreach (expense_categories() as $c) if (mb_strtolower($c) === mb_strtolower($cat)) $cat = $c;
    $amount = round(to_num($_POST['amount'] ?? 0), 2);
    $gst = round(to_num($_POST['gst'] ?? 0), 2);
    return ['exp_date' => post('exp_date', 10), 'category' => $cat, 'payee' => post('payee', 200), 'gstin' => strtoupper(str_replace(' ', '', post('gstin', 20))),
        'bill_no' => post('bill_no', 40), 'description' => post('description', 255), 'amount' => $amount, 'gst' => $gst,
        'gst_intra' => ($_POST['tax_type'] ?? 'intra') === 'inter' ? 0 : 1, 'itc' => empty($_POST['itc']) ? 0 : 1, 'total' => round($amount + $gst, 2),
        'pay_mode' => in_array($_POST['pay_mode'] ?? '', EXPENSE_MODES, true) ? $_POST['pay_mode'] : ''];
}

function expense_error(array $v, int $id = 0): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v['exp_date'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return 'Add the date.';
    if ($v['category'] === '') return 'Choose a category.';
    if ($v['amount'] <= 0) return 'Type the amount.';
    if ($v['gst'] < 0) return 'GST can’t be less than zero.';
    if ($v['gstin'] !== '' && !gstin_valid($v['gstin'])) return 'That GSTIN doesn’t look right. Correct it, or leave it empty.';
    if ($v['gstin'] !== '' && $v['gstin'] === strtoupper(setting('biz_gstin'))) return 'That GSTIN is your own. Type the seller’s, or leave it empty.';
    if ($v['itc'] && $v['gst'] <= 0) return 'Type the GST amount before claiming it, or untick the GST claim.';
    if ($v['bill_no'] !== '') {
        foreach (q('SELECT id, payee, gstin FROM erp_expenses WHERE bill_no = ? AND id <> ?', [$v['bill_no'], $id])->fetchAll() as $r) {
            if (($v['gstin'] !== '' && $r['gstin'] === $v['gstin']) || name_key($r['payee']) === name_key($v['payee'])) return 'Bill ' . $v['bill_no'] . ' from ' . ($v['payee'] ?: 'this seller') . ' is already in your expenses.';
        }
        foreach (q("SELECT bill_name, bill_gstin FROM erp_invoices WHERE kind = 'purchase' AND number = ? AND status <> 'cancelled'", [$v['bill_no']])->fetchAll() as $r) {
            if (($v['gstin'] !== '' && $r['bill_gstin'] === $v['gstin']) || name_key((string)$r['bill_name']) === name_key($v['payee'])) return 'Bill ' . $v['bill_no'] . ' is already saved under Purchase bills. Adding it here too would count it twice.';
        }
    }
    return '';
}

/** Why an uploaded bill can't be used, or ''. */
function doc_upload_error(string $field, bool $required): string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $required ? 'The file didn’t upload. It may be too large: try one under 8 MB.' : '';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The file didn’t upload. It may be too large: try one under 8 MB.';
    if ($f['size'] > 8 * 1048576) return 'The file must be under 8 MB.';
    return cert_type($f['tmp_name']) === '' ? 'The file must be a PDF, JPG or PNG.' : '';
}

/** Saves an expense and, if one was uploaded, its bill. Check it with expense_error() first. */
function expense_save(array $v, int $id, string $fileField = 'doc'): int
{
    $cols = array_intersect_key($v, array_flip(['exp_date', 'category', 'payee', 'gstin', 'bill_no', 'description', 'amount', 'gst', 'gst_intra', 'itc', 'total', 'pay_mode']));
    if ($id) {
        q('UPDATE erp_expenses SET ' . implode(' = ?, ', array_keys($cols)) . ' = ?, updated_at = NOW() WHERE id = ?', array_merge(array_values($cols), [$id]));
    } else {
        q('INSERT INTO erp_expenses (' . implode(', ', array_keys($cols)) . ', created_at, updated_at) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', NOW(), NOW())', array_values($cols));
        $id = (int)db()->lastInsertId();
    }
    $tmp = $_FILES[$fileField]['tmp_name'] ?? '';
    if ($tmp !== '' && is_uploaded_file($tmp) && ($ext = cert_type($tmp)) !== '') {
        $old = expense_file_path((array)expense($id));
        $name = 'exp-' . $id . '.' . $ext;
        if (!move_uploaded_file($tmp, invoice_file_dir() . '/' . $name)) throw new RuntimeException('could not store the bill');
        @chmod(invoice_file_dir() . '/' . $name, 0600);
        q('UPDATE erp_expenses SET source_file = ? WHERE id = ?', [$name, $id]);
        if ($old !== '' && basename($old) !== $name) @unlink($old);
    }
    return $id;
}

/** From the upload page: saves one checked expense and answers the browser. */
function import_expense(): array
{
    $v = expense_from_post();
    $err = doc_upload_error('doc', true) ?: expense_error($v);
    if ($err) return ['ok' => false, 'error' => $err];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $id = expense_save($v, 0);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('erp expense import: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'This one couldn’t be saved. Nothing was stored for it; try again.'];
    }
    erp_log('expense_uploaded', expense_label($v) . ' ' . $v['total']);
    return ['ok' => true, 'id' => $id, 'url' => url('expense_edit', ['id' => $id]), 'edit' => url('expense_edit', ['id' => $id]), 'party' => expense_label($v), 'category' => $v['category'], 'total' => $v['total']];
}

/** Moves an expense and its bill to the Bin. */
function delete_expense(int $id): void
{
    $e = expense($id);
    if (!$e) return;
    $src = expense_file_path($e);
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('expense', expense_label($e), $e['category'] . ' · ' . money((float)$e['total']) . ($src !== '' ? ' · with its bill' : ''), ['expense' => $e], $src !== '' ? ['doc' => $src] : []);
    q('DELETE FROM erp_expenses WHERE id = ?', [$id]);
    $pdo->commit();
}

/** The fields, for the expense page and for each uploaded bill. */
function expense_fields(array $v): string
{
    $opt = function (array $list, string $sel): string {
        $o = '';
        foreach ($list as $x) $o .= '<option value="' . h($x) . '"' . ($x === $sel ? ' selected' : '') . '>' . h($x) . '</option>';
        return $o;
    };
    $cats = expense_categories();
    if ($v['category'] !== '' && !in_array($v['category'], $cats, true)) $cats[] = $v['category'];
    $num = function ($n): string { return (float)$n != 0 ? number_format((float)$n, 2, '.', '') : ''; };
    return '<label>Category<select name="category" data-category><option value="">Choose…</option>' . $opt($cats, $v['category']) . '<option value="__new">+ New category…</option></select></label>'
        . '<label data-newcat hidden>New category<input name="new_category" maxlength="60"></label>'
        . '<label>Date<input type="date" name="exp_date" value="' . h($v['exp_date']) . '"></label>'
        . '<label class="span2">Paid to<input name="payee" value="' . h($v['payee']) . '" maxlength="200" placeholder="Shop, airline, hotel, person…"></label>'
        . '<label class="span2">What it was for<input name="description" value="' . h($v['description']) . '" maxlength="255"></label>'
        . '<label>Bill no. (optional)<input name="bill_no" value="' . h($v['bill_no']) . '" maxlength="40" class="mono"></label>'
        . '<label>Seller’s GSTIN (optional)<input name="gstin" value="' . h($v['gstin']) . '" maxlength="15" class="mono up"></label>'
        . '<label>Amount before GST (₹)<input name="amount" value="' . $num($v['amount']) . '" inputmode="decimal"></label>'
        . '<label>GST (₹)<input name="gst" value="' . $num($v['gst']) . '" inputmode="decimal" placeholder="0 if none"></label>'
        . '<label>GST charged as<select name="tax_type"><option value="intra">CGST + SGST</option><option value="inter"' . ($v['gst_intra'] ? '' : ' selected') . '>IGST</option></select></label>'
        . '<label>Paid by<select name="pay_mode"><option value="">Not set</option>' . $opt(EXPENSE_MODES, $v['pay_mode']) . '</select></label>'
        . '<label class="check span2"><input type="checkbox" name="itc" value="1"' . ($v['itc'] ? ' checked' : '') . '> Claim this GST as input credit <span class="hint">Needs a bill with your GSTIN on it. Some costs, such as food, usually can’t be claimed: check with your CA.</span></label>';
}
