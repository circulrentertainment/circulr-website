<?php
// The Bin: deleted invoices, bills, drafts, expenses, clients, vendors, payments and their files.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($act === 'restore') {
        $e = bin_entry($id);
        $why = bin_restore($id);
        if ($why) flash('Couldn’t restore ' . ($e ? $e['label'] : 'that item') . ': ' . $why, 'err');
        else { erp_log('bin_restored', bin_name($e)); flash(bin_name($e) . ' restored.'); }
    } elseif ($act === 'purge_one') {
        $e = bin_entry($id);
        if ($e && bin_purge($id)) { erp_log('bin_deleted', bin_name($e)); flash(bin_name($e) . ' deleted for good.'); }
    } elseif ($act === 'empty') {
        $n = bin_purge(null, true);
        erp_log('bin_emptied', (string)$n);
        flash($n ? 'Bin emptied: ' . $n . ' item' . ($n === 1 ? '' : 's') . ' deleted for good.' : 'The bin was already empty.');
    }
    redirect('bin', ['k' => $_GET['k'] ?? '']);
}
bin_purge(); // drop anything past 30 days before listing
$kind = isset(BIN_KINDS[$_GET['k'] ?? '']) ? $_GET['k'] : '';
$rows = bin_list($kind);
$all = (int)q('SELECT COUNT(*) FROM erp_bin')->fetchColumn();
$counts = []; foreach (q('SELECT kind, COUNT(*) n FROM erp_bin GROUP BY kind')->fetchAll() as $c) $counts[$c['kind']] = (int)$c['n'];

page_start('Bin', 'bin');
echo head_row('DELETED · KEPT ' . BIN_DAYS . ' DAYS', 'Bin', $all ? '<form method="post" data-confirm="Empty the bin? All ' . $all . ' item' . ($all === 1 ? '' : 's') . ' in it, and their files, are deleted for good. This can’t be undone.">'
    . csrf_field() . '<input type="hidden" name="act" value="empty"><button class="btn danger" type="submit">Empty bin</button></form>' : '');
?>
<p class="lead">Everything you delete comes here first, with its files. Restore anything within <?= BIN_DAYS ?> days of deleting it. After that it is deleted for good automatically. Only you can see this page.</p>
<div class="filters">
  <a class="pill<?= $kind === '' ? ' on' : '' ?>" href="<?= h(url('bin')) ?>">All (<?= $all ?>)</a>
  <?php foreach (BIN_KINDS as $k => $l) if (!empty($counts[$k])) echo '<a class="pill' . ($k === $kind ? ' on' : '') . '" href="' . h(url('bin', ['k' => $k])) . '">' . h($l) . 's (' . $counts[$k] . ')</a>'; ?>
</div>
<section class="card flush">
<?php if (!$rows): ?><p class="empty"><?= $all ? 'Nothing of this kind in the bin.' : 'The bin is empty.' ?></p><?php else: ?>
<div class="tw"><table class="t neat"><thead><tr><th scope="col">What</th><th scope="col">Name</th><th scope="col">Details</th><th scope="col">Deleted</th><th scope="col">Deleted for good</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): $left = bin_days_left($r['deleted_at']); ?>
<tr><td><span class="chip s-issued"><?= h(BIN_KINDS[$r['kind']] ?? $r['kind']) ?></span></td>
<th scope="row"><?= h($r['label']) ?></th><td><?= h($r['detail']) ?></td>
<td><?= h(nice_date(substr($r['deleted_at'], 0, 10))) ?></td>
<td><?= $left <= 1 ? '<b>' . ($left ? 'Tomorrow' : 'Today') . '</b>' : 'In ' . $left . ' days' ?></td>
<td class="row-actions">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="restore"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm" type="submit">Restore</button></form>
  <form method="post" data-confirm="<?= h('Delete ' . $r['label'] . ' for good? This can’t be undone.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="purge_one"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="linkbtn small del" type="submit">Delete for good</button></form>
</td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php
page_end();
