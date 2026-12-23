<?php
$month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : '';
$cat = clean_text($_GET['c'] ?? '', 60);
$from = $month !== '' ? $month . '-01' : '';
$to = $month !== '' ? date('Y-m-t', strtotime($from)) : '';
$all = expense_rows($from, $to);
$byCat = [];
foreach ($all as $r) {
    $byCat[$r['category']] = $byCat[$r['category']] ?? ['n' => 0, 'total' => 0.0, 'gst' => 0.0, 'cost' => 0.0];
    $byCat[$r['category']]['n']++;
    $byCat[$r['category']]['total'] += (float)$r['total'];
    $byCat[$r['category']]['cost'] += expense_cost($r);
}
uasort($byCat, function ($a, $b) { return $b['total'] <=> $a['total']; });
$rows = $cat === '' ? $all : array_values(array_filter($all, function ($r) use ($cat) { return $r['category'] === $cat; }));

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-expenses' . ($month !== '' ? '-' . $month : '') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', ['Date', 'Category', 'Paid to', 'What for', 'Bill no', 'GSTIN', 'Amount', 'CGST', 'SGST', 'IGST', 'Total', 'GST claimed', 'Paid by'])) . "\r\n");
    foreach ($rows as $r) {
        $half = $r['gst_intra'] ? round((float)$r['gst'] / 2, 2) : 0.0;
        fwrite($out, implode(',', array_map('csv_cell', [$r['exp_date'], $r['category'], $r['payee'], $r['description'], $r['bill_no'], $r['gstin'], $r['amount'],
            $half, $r['gst_intra'] ? round((float)$r['gst'] - $half, 2) : 0, $r['gst_intra'] ? 0 : $r['gst'], $r['total'], $r['itc'] ? 'Yes' : 'No', $r['pay_mode']])) . "\r\n");
    }
    exit;
}
$sum = function (array $rows, string $k): float { return array_sum(array_map(function ($r) use ($k) { return (float)$r[$k]; }, $rows)); };
$claimed = array_sum(array_map(function ($r) { return $r['itc'] ? (float)$r['gst'] : 0.0; }, $all));
$period = $month !== '' ? date('F Y', strtotime($from)) : 'All dates';

page_start('Expenses', 'expenses');
echo head_row('BUSINESS EXPENSES', 'Expenses', btn(url('invoice_import', ['kind' => 'expense']), 'Upload bills') . btn(url('expense_edit'), '+ Add expense', true));
?>
<form class="filters" method="get"><input type="hidden" name="p" value="expenses">
  <label class="inline">Month <input type="month" name="m" value="<?= h($month) ?>"></label>
  <label class="inline">Category <select name="c"><option value="">All</option><?php foreach (expense_categories() as $c) echo '<option value="' . h($c) . '"' . ($c === $cat ? ' selected' : '') . '>' . h($c) . '</option>'; ?></select></label>
  <button class="btn sm" type="submit">Show</button><?php if ($month !== '' || $cat !== ''): ?><a class="btn sm" href="<?= h(url('expenses')) ?>">Show all</a><?php endif; ?>
  <a class="btn sm" href="<?= h(url('expenses', ['m' => $month, 'c' => $cat, 'csv' => 1])) ?>">Download (CSV)</a>
</form>
<div class="kpis">
  <div class="kpi dark"><div class="lab">Total spent</div><div class="val"><?= money($sum($all, 'total')) ?></div><div class="sub"><?= h($period) ?> · <?= count($all) ?> expense<?= count($all) === 1 ? '' : 's' ?></div></div>
  <div class="kpi"><div class="lab">GST claimed on expenses</div><div class="val"><?= money($claimed) ?></div><div class="sub">Counted as input credit in GST reports</div></div>
</div>
<div class="grid-main exp-grid">
<section class="card flush">
  <div class="card-h"><h2><?= h($cat !== '' ? $cat : 'All expenses') ?></h2><span class="muted small"><?= h($period) ?></span></div>
<?php if (!$rows): ?><p class="empty">Nothing here yet.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Paid to</th><th scope="col">Date</th><th scope="col">Category</th><th scope="col" class="r">GST</th><th scope="col" class="r">Total</th><th scope="col">Bill</th></tr></thead><tbody>
<?php foreach ($rows as $r): $hasFile = expense_file_path($r) !== ''; ?>
  <tr><td><a href="<?= h(url('expense_edit', ['id' => $r['id']])) ?>"><?= h(expense_label($r)) ?></a><?= $r['payee'] !== '' && $r['description'] !== '' ? '<br><span class="muted small">' . h($r['description']) . '</span>' : '' ?></td><td><?= h(nice_date($r['exp_date'])) ?></td><td><?= h($r['category']) ?></td>
  <td class="r"><?= money((float)$r['gst']) ?></td><td class="r"><b><?= money((float)$r['total']) ?></b></td>
  <td><?= $hasFile ? '<a target="_blank" rel="noopener" href="' . h(url('invoicefile', ['k' => 'expense', 'id' => $r['id']])) . '">Open</a>' : '<span class="muted">None</span>' ?></td></tr>
<?php endforeach; ?></tbody><tfoot><tr><th scope="row" colspan="3">Total</th><td class="r"><?= money($sum($rows, 'gst')) ?></td><td class="r"><b><?= money($sum($rows, 'total')) ?></b></td><td></td></tr></tfoot></table></div><?php endif; ?>
</section>
<section class="card stack"><h2>By category</h2>
<?php if (!$byCat): ?><p class="muted">Categories appear here once you add expenses.</p><?php endif; ?>
<?php foreach ($byCat as $c => $t): ?><div class="row"><span><a href="<?= h(url('expenses', ['m' => $month, 'c' => $c])) ?>"><?= h($c) ?></a> <span class="muted small">(<?= $t['n'] ?>)</span></span><b><?= money($t['total']) ?></b></div><?php endforeach; ?>
</section>
</div>
<?php
page_end();
