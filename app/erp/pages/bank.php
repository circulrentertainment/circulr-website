<?php
// Bank statements: upload, check each line, and book it.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('act') === 'upload') {
        header('Content-Type: application/json; charset=utf-8');
        $acc = post('account', 60);
        $lines = $acc === '' ? 'Give the account a name.' : bank_lines_from_json((string)(is_string($_POST['lines'] ?? null) ? $_POST['lines'] : ''));
        if (is_string($lines)) { echo json_encode(['ok' => false, 'error' => $lines], JSON_UNESCAPED_UNICODE); exit; }
        [$new, $dupe] = bank_store($acc, $lines);
        erp_log('bank_uploaded', $new . ' new, ' . $dupe . ' already there');
        flash($new . ' new line' . ($new === 1 ? '' : 's') . ' to check.' . ($dupe ? ' ' . $dupe . ' were already here, so they were left out.' : ''));
        echo json_encode(['ok' => true, 'url' => url('bank')]);
        exit;
    }
    if (post('act') === 'event') { // a new event, typed on a ticket line
        header('Content-Type: application/json; charset=utf-8');
        $ev = ['name' => post('ev_name', 160), 'event_date' => post('ev_date', 10), 'venue' => post('ev_venue', 160), 'state_code' => setting('biz_state', '18'), 'notes' => ''];
        if ($why = event_error($ev)) { echo json_encode(['ok' => false, 'error' => $why], JSON_UNESCAPED_UNICODE); exit; }
        $same = (int)q('SELECT id FROM erp_events WHERE name = ? AND event_date = ? AND venue = ? LIMIT 1', [$ev['name'], $ev['event_date'], $ev['venue']])->fetchColumn();
        $eid = $same ?: event_save($ev, 0);
        if (!$same) erp_log('event_saved', $ev['name']);
        echo json_encode(['ok' => true, 'ref' => 'e:' . $eid, 'label' => event_label($ev), 'old' => (bool)$same], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (post('act') === 'ignore' || post('act') === 'unignore') { // one line, from its own menu
        header('Content-Type: application/json; charset=utf-8');
        $iid = (int)post('id', 12);
        if (post('act') === 'ignore') $why = bank_book($iid, ['kind' => 'skip', 'ref' => '', 'cat' => '', 'who' => '', 'rate' => '', 'qty' => '', 'note' => '']);
        else { $was = bank_line($iid); $why = $was && $was['kind'] === 'skip' ? bank_undo($iid) : 'That line isn’t under Ignored.'; }
        echo json_encode(['ok' => $why === '', 'error' => $why], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $back = array_filter(['f' => clean_text($_GET['f'] ?? '', 6), 'd' => clean_text($_GET['d'] ?? '', 3), 'find' => clean_text($_GET['find'] ?? '', 80), 'per' => clean_text($_GET['per'] ?? '', 10),
        'from' => clean_text($_GET['from'] ?? '', 10), 'to' => clean_text($_GET['to'] ?? '', 10), 'pg' => get_int('pg')], 'strlen');
    if (isset($_POST['undo'])) {
        $was = bank_line((int)post('undo', 12));
        $why = bank_undo((int)post('undo', 12));
        if ($why) flash($why, 'warn'); else { erp_log('bank_undone', post('undo', 12)); flash('The line is back under To check.' . ($was['made'] ? ' Anything it had made is in the Bin.' : '')); }
        redirect('bank', $back);
    }
    if (isset($_POST['split'])) {
        $sid = post('split', 12);
        $why = bank_split((int)$sid, to_num(is_array($_POST['l'][$sid] ?? null) ? clean_text($_POST['l'][$sid]['split'] ?? '', 20) : ''));
        flash($why ?: 'Split in two. Choose what each part is.', $why ? 'err' : 'ok');
        redirect('bank', $back);
    }
    $ids = array_slice(array_map('intval', array_filter((array)($_POST['ids'] ?? []), 'is_scalar')), 0, 500);
    if (!$ids) { flash('Tick the lines first.', 'warn'); redirect('bank', $back); }
    if (post('act') === 'remove') {
        $rows = q("SELECT * FROM erp_bank WHERE kind = '' AND id IN (" . implode(',', $ids) . ') ORDER BY id')->fetchAll();
        if ($rows) {
            $pdo = db();
            $pdo->beginTransaction();
            bin_put('bank', count($rows) . ' line' . (count($rows) === 1 ? '' : 's') . ' from ' . $rows[0]['account'], nice_date($rows[0]['bdate']) . ' to ' . nice_date($rows[count($rows) - 1]['bdate']), ['bank' => $rows]);
            foreach ($rows as $r) q('DELETE FROM erp_bank WHERE id = ?', [$r['id']]);
            $pdo->commit();
        }
        flash(count($rows) . ' line' . (count($rows) === 1 ? '' : 's') . ' moved to the Bin. You can restore them for ' . BIN_DAYS . ' days.');
        redirect('bank', $back);
    }
    $ok = 0; $bad = []; $ign = 0;
    $ignore = post('act') === 'ignore_all';
    foreach ($ids as $id) {
        $x = is_array($_POST['l'][$id] ?? null) ? $_POST['l'][$id] : [];
        $cat = clean_text($x['cat'] ?? '', 60);
        foreach (expense_categories() as $c) if (mb_strtolower($c) === mb_strtolower($cat)) $cat = $c;
        $kind = $ignore ? 'skip' : clean_text($x['kind'] ?? '', 12);
        $why = bank_book($id, ['kind' => $kind, 'ref' => clean_text($x['ref'] ?? '', 20), 'cat' => $cat, 'who' => clean_text($x['who'] ?? '', 200),
            'rate' => clean_text($x['rate'] ?? '5', 8), 'qty' => clean_text($x['qty'] ?? '1', 6), 'note' => clean_text($x['note'] ?? '', 255)]);
        if ($why === '') { if ($kind === 'skip') $ign++; else $ok++; }
        else { $r = bank_line($id); $bad[] = ($r ? nice_date($r['bdate']) . ', ' . money(abs((float)$r['amount'])) : 'A line') . ': ' . $why; }
    }
    if ($ok + $ign) erp_log('bank_booked', $ok . ', ignored ' . $ign);
    $msg = trim(($ok || !$ign ? $ok . ' line' . ($ok === 1 ? '' : 's') . ' saved. ' : '') . ($ign ? $ign . ' moved to Ignored.' : ''));
    if ($bad) $msg .= ' ' . count($bad) . ' still need a look. ' . implode(' ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? ' And ' . (count($bad) - 5) . ' more.' : '');
    flash($msg, $bad ? 'err' : 'ok');
    redirect('bank', $back);
}
bank_heal();
$per = period_get('all');
$f = in_array($_GET['f'] ?? '', ['done', 'skip'], true) ? $_GET['f'] : '';
$done = $f !== ''; // a list of finished lines: Done or Ignored
$dir = in_array($_GET['d'] ?? '', ['in', 'out'], true) ? $_GET['d'] : '';
$find = clean_text($_GET['find'] ?? '', 80);
$w = ['bdate BETWEEN ? AND ?']; $x = [$per['a'], $per['b']];
if ($dir) $w[] = $dir === 'in' ? 'amount > 0' : 'amount < 0';
if ($find !== '') {
    $w[] = '(narration LIKE ? OR ref LIKE ? OR who LIKE ? OR ABS(amount) = ?)';
    $lk = '%' . addcslashes($find, '%_\\') . '%';
    array_push($x, $lk, $lk, $lk, to_num($find));
}
$sql = implode(' AND ', $w);
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="circulr-bank-' . $per['file'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', ['Date', 'Account', 'Bank description', 'Reference', 'Money in', 'Money out', 'Balance', 'What it is', 'Entry or category', 'Who', 'Note'])) . "\r\n");
    foreach (q("SELECT * FROM erp_bank WHERE $sql ORDER BY bdate, id", $x)->fetchAll() as $r) {
        [$label, $detail] = $r['kind'] !== '' ? bank_done($r) : ['To check', ''];
        fwrite($out, implode(',', array_map('csv_cell', [$r['bdate'], $r['account'], $r['narration'], $r['ref'], (float)$r['amount'] > 0 ? $r['amount'] : '', (float)$r['amount'] < 0 ? number_format(-(float)$r['amount'], 2, '.', '') : '',
            $r['balance'], $label, $detail, $r['who'], $r['note']])) . "\r\n");
    }
    exit;
}
$cnt = q("SELECT COALESCE(SUM(kind = ''), 0) todo, COALESCE(SUM(kind NOT IN ('', 'skip')), 0) done, COALESCE(SUM(kind = 'skip'), 0) skipped, COALESCE(SUM(IF(amount > 0, amount, 0)), 0) money_in, COALESCE(SUM(IF(amount < 0, -amount, 0)), 0) money_out FROM erp_bank WHERE $sql", $x)->fetch();
$total = (int)$cnt[['' => 'todo', 'done' => 'done', 'skip' => 'skipped'][$f]];
$pages = max(1, (int)ceil($total / BANK_PAGE));
$pg = min($pages, max(1, get_int('pg')));
$rows = q("SELECT * FROM erp_bank WHERE $sql AND kind " . ['' => "= ''", 'done' => "NOT IN ('', 'skip')", 'skip' => "= 'skip'"][$f] . " ORDER BY bdate " . ($done ? 'DESC, id DESC' : ', id') . ' LIMIT ' . BANK_PAGE . ' OFFSET ' . ($pg - 1) * BANK_PAGE, $x)->fetchAll();
$any = (int)q('SELECT COUNT(*) FROM erp_bank')->fetchColumn();
$acc = (string)(q('SELECT account FROM erp_bank ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 'Current account');
$keep = array_filter(['f' => $f, 'd' => $dir, 'find' => $find], 'strlen');
$self = $keep + $per['q'] + ($pg > 1 ? ['pg' => $pg] : []);
page_start('Bank statement', 'bank');
echo head_row('MONEY IN AND OUT OF THE BANK', 'Bank statement', $any ? '<a class="btn" href="' . h(url('bank', array_diff_key($keep, ['f' => 1]) + $per['q'] + ['csv' => 1])) . '">Download (CSV)</a>' : '');
?>
<?php if (can('bank', 'add')): ?><section class="card stack" data-bank>
  <h2>Upload a statement</h2>
  <p class="hint">Excel or CSV from your net banking works best. PDF, JPG and PNG also work. It is read in your browser: the file itself isn’t kept, only its transactions. If it asks for a password to open, save a copy without one first. Uploading the same dates twice is fine.</p>
  <div class="fields"><label>Which account?<input name="account" value="<?= h($acc) ?>" maxlength="60" data-account></label></div>
  <label class="drop" data-drop><span class="btn pri">Choose the statement</span><span>or drop it here</span>
    <input type="file" class="sr" accept=".csv,.txt,.xls,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png" data-file></label>
  <p class="hint" data-msg role="status"></p>
  <div class="stack" data-preview hidden></div>
  <form data-send hidden><?= csrf_field() ?><button class="btn pri" type="submit">Add these lines to check</button></form>
</section><?php endif; ?>
<?php if ($any):
echo period_bar('bank', $per, $keep); ?>
<form class="filters" method="get"><input type="hidden" name="p" value="bank"><?php foreach ($per['q'] + ($f ? ['f' => $f] : []) as $k => $v) echo '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">'; ?>
  <a class="pill<?= $done ? '' : ' on' ?>" href="<?= h(url('bank', array_diff_key($keep, ['f' => 1]) + $per['q'])) ?>">To check (<span data-n="todo"><?= (int)$cnt['todo'] ?></span>)</a>
  <a class="pill<?= $f === 'done' ? ' on' : '' ?>" href="<?= h(url('bank', ['f' => 'done'] + $keep + $per['q'])) ?>">Done (<?= (int)$cnt['done'] ?>)</a>
  <a class="pill<?= $f === 'skip' ? ' on' : '' ?>" href="<?= h(url('bank', ['f' => 'skip'] + $keep + $per['q'])) ?>">Ignored (<span data-n="skip"><?= (int)$cnt['skipped'] ?></span>)</a>
  <label class="inline">Show <select name="d" data-autosubmit><option value="">In and out</option><option value="in"<?= $dir === 'in' ? ' selected' : '' ?>>Money in</option><option value="out"<?= $dir === 'out' ? ' selected' : '' ?>>Money out</option></select></label>
  <label class="inline">Find <input name="find" value="<?= h($find) ?>" placeholder="Name, reference, amount"></label><button class="btn sm" type="submit">Find</button>
</form>
<div class="kpis">
  <div class="kpi"><div class="lab">Money in</div><div class="val"><?= money((float)$cnt['money_in']) ?></div><div class="sub"><?= h($per['label']) ?></div></div>
  <div class="kpi"><div class="lab">Money out</div><div class="val"><?= money((float)$cnt['money_out']) ?></div><div class="sub"><?= h($per['label']) ?></div></div>
  <?php foreach (bank_balances() as $b): ?><div class="kpi dark"><div class="lab"><?= h($b['account']) ?></div><div class="val"><?= money((float)$b['balance']) ?></div><div class="sub">On the statement, <?= h(nice_date($b['bdate'])) ?></div></div><?php endforeach; ?>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $f === 'skip' ? 'No ignored transactions here.' : ($f === 'done' ? 'Nothing done yet.' : 'Nothing left to check here.') ?></p>
<?php elseif ($done): ?>
<?php if ($f === 'skip'): ?><p class="hint bank-help">These transactions don’t count in your books. They stay here until you move them back.</p><?php endif; ?>
<form method="post" action="<?= h(url('bank', $self)) ?>"><?= csrf_field() ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Date</th><th scope="col">Bank description</th><th scope="col" class="r">In</th><th scope="col" class="r">Out</th><th scope="col">What it is</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): [$label, $detail, $href] = bank_done($r); $a = (float)$r['amount']; ?>
<tr><td class="nowrap"><?= h(nice_date($r['bdate'])) ?></td><td class="narr"><?= h($r['narration']) ?></td><td class="r"><?= $a > 0 ? money($a) : '' ?></td><td class="r"><?= $a < 0 ? money(-$a) : '' ?></td>
<td><?= h($label) ?><?= $detail !== '' ? '<br>' . ($href ? '<a class="small" href="' . h($href) . '">' . h($detail) . '</a>' : '<span class="muted small">' . h($detail) . '</span>') : '' ?><?= $r['note'] !== '' ? '<br><span class="muted small">' . h($r['note']) . '</span>' : '' ?></td>
<td><button class="linkbtn small" type="submit" name="undo" value="<?= (int)$r['id'] ?>"<?= $r['made'] ? ' data-confirm="Undo this line? What it made goes to the Bin."' : '' ?>><?= $f === 'skip' ? 'Move back to check' : 'Undo' ?></button></td></tr>
<?php endforeach; ?></tbody></table></div></form>
<?php else: $ctx = bank_context(); $refs = bank_refs($ctx); $kinds = [bank_kinds(false), bank_kinds(true)]; ?>
<form method="post" action="<?= h(url('bank', $self)) ?>" data-lines data-refs="<?= h(json_encode($refs, JSON_UNESCAPED_UNICODE)) ?>" data-cats="<?= h(json_encode(['expense' => expense_categories(), 'income' => BANK_INCOME, 'own' => BANK_OWN, 'tax' => ['GST', 'TDS or income tax']], JSON_UNESCAPED_UNICODE)) ?>"><?= csrf_field() ?>
<div class="bulk"><label class="check"><input type="checkbox" data-checkall> Select all on this page</label>
  <button class="btn sm" type="button" data-copy>Copy the first ticked line’s choice to the rest</button>
  <button class="btn sm" type="submit" name="act" value="ignore_all">Ignore ticked lines</button>
  <button class="btn sm danger" type="submit" name="act" value="remove" data-confirm="Move the ticked lines to the Bin? Use this if you uploaded the wrong file.">Remove</button>
  <button class="btn sm pri" type="submit" name="act" value="book">Save ticked lines</button></div>
<p class="hint bank-help">Lines the ERP is sure about are ticked already. Nothing counts in your books until you save it.</p>
<?php foreach ($rows as $r): $a = (float)$r['amount']; $in = $a > 0; $s = bank_suggest($r, $ctx); if (!isset($kinds[(int)$in][$s['kind']])) $s = ['kind' => '', 'ref' => '', 'category' => '', 'why' => '', 'sure' => false] + $s; $n = 'l[' . (int)$r['id'] . ']'; $m = array_map(function ($y) { return [$y['link'], $y['label']]; }, bank_matches($r, $ctx)); ?>
<div class="bline" data-line="<?= $in ? 'in' : 'out' ?>" data-have="<?= h(json_encode($m, JSON_UNESCAPED_UNICODE)) ?>" data-ref="<?= h($s['ref']) ?>" data-cat="<?= h($s['category']) ?>">
  <div class="b-top"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Save this line"<?= $s['sure'] ? ' checked' : '' ?>>
    <div class="b-what"><b><?= h(nice_date($r['bdate'])) ?></b> <span class="narr"><?= h($r['narration']) ?></span><?= $s['why'] !== '' ? ' <span class="chip ' . ($s['sure'] ? 's-paid' : 's-draft') . '">' . h($s['why']) . '</span>' : '' ?></div>
    <b class="b-amt <?= $in ? 'pos' : 'neg' ?>"><?= $in ? '+' : '−' ?><?= money(abs($a)) ?></b></div>
  <div class="b-form">
    <label>What is it?<select name="<?= $n ?>[kind]" data-k><option value="">Choose…</option><?php foreach ($kinds[(int)$in] as $k => $l) echo '<option value="' . $k . '"' . ($k === $s['kind'] ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></label>
    <label data-c="ref" class="b-ref" hidden><span data-reflabel>Which one?</span><select name="<?= $n ?>[ref]"></select></label>
    <?php if ($in): ?><div class="b-new" data-c="ev" hidden>
      <label>Event name<input data-ev="name" maxlength="160" placeholder="F1 Watch Party, Trivia Night…"></label>
      <label>Event date<input type="date" data-ev="date" value="<?= h($r['bdate']) ?>"></label>
      <label>Venue (optional)<input data-ev="venue" maxlength="160"></label>
      <button class="btn sm pri" type="button" data-ev-save>Save event</button>
    </div><p class="hint b-evmsg" data-evmsg role="status" hidden></p><?php endif; ?>
    <label data-c="cat" hidden>Category<select name="<?= $n ?>[cat]"></select></label>
    <label data-c="who" hidden><span data-wholabel>Paid to</span><input name="<?= $n ?>[who]" value="<?= h($s['who']) ?>" maxlength="200"></label>
    <label data-c="qty" hidden>Vouchers<input name="<?= $n ?>[qty]" value="1" inputmode="numeric"></label>
    <label data-c="rate" hidden>GST included<select name="<?= $n ?>[rate]"><?php foreach (VOUCHER_GST_RATES as $g) echo '<option value="' . $g . '"' . ($g === '5' ? ' selected' : '') . '>' . $g . '%</option>'; ?></select></label>
    <label data-c="note" hidden>Note<input name="<?= $n ?>[note]" maxlength="255"></label>
    <details class="b-split"><summary class="small">Split</summary><div class="row-actions"><label>First part (₹)<input name="<?= $n ?>[split]" inputmode="decimal"></label><button class="btn sm" type="submit" name="split" value="<?= (int)$r['id'] ?>">Split in two</button></div></details>
  </div>
</div>
<?php endforeach; ?>
<div class="bulk"><span class="check"></span><button class="btn pri" type="submit" name="act" value="book">Save ticked lines</button></div>
</form>
<?php endif;
if ($pages > 1): ?><div class="card-f"><?= $pg > 1 ? '<a href="' . h(url('bank', ['pg' => $pg - 1] + $self)) . '">← Back</a> ' : '' ?>Page <?= $pg ?> of <?= $pages ?><?= $pg < $pages ? ' <a href="' . h(url('bank', ['pg' => $pg + 1] + $self)) . '">Next →</a>' : '' ?></div><?php endif; ?>
</section>
<?php endif;
page_end(['import.js', 'bank.js']);
