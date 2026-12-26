<?php
// What clients deducted from you, what you deducted from others, and the certificates for both.
$per = period_get('fy0');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'deposit') {
        $i = q("SELECT * FROM erp_invoices WHERE id = ? AND kind = 'purchase' AND tds > 0", [(int)post('id', 10)])->fetch();
        $on = post('paid_on', 10);
        if ($i && $on !== '' && !real_date($on)) flash('Check the date.', 'err');
        elseif ($i) {
            q('UPDATE erp_invoices SET tds_paid_on = ?, tds_challan = ? WHERE id = ?', [$on ?: null, post('challan', 60), $i['id']]);
            flash($on !== '' ? 'TDS on ' . invoice_label($i) . ' marked as deposited.' : 'Deposit date taken off.');
        }
    } elseif ($act === 'cert' || $act === 'uncert') {
        $side = post('side', 3) === 'in' ? 'in' : 'out';
        $pid = (int)post('party', 10);
        $qr = post('quarter', 7);
        $c = q('SELECT * FROM erp_tds_certs WHERE side = ? AND party_id = ? AND quarter = ?', [$side, $pid, $qr])->fetch();
        if ($act === 'uncert' && $c) {
            $f = tds_cert_file($c);
            $pdo = db();
            $pdo->beginTransaction();
            bin_put('tdscert', (party($pid)['name'] ?? 'Certificate') . ', ' . tds_quarter_name($qr), $c['number'], ['cert' => $c], $f !== '' ? ['doc' => $f] : []);
            q('DELETE FROM erp_tds_certs WHERE id = ?', [$c['id']]);
            $pdo->commit();
            flash('Certificate moved to the Bin. You can restore it for ' . BIN_DAYS . ' days.');
        } elseif ($act === 'cert') {
            if ($e = doc_upload_error('doc', false)) flash($e, 'err');
            elseif (!tds_quarter_ok($qr) || !party($pid)) flash('That person or quarter isn’t in the ERP.', 'err');
            elseif (!real_date(post('got_on', 10))) flash('Add the date.', 'err');
            else {
                q('INSERT INTO erp_tds_certs (side, party_id, quarter, got_on, number, created_at) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE got_on = VALUES(got_on), number = VALUES(number)', [$side, $pid, $qr, post('got_on', 10), post('number', 60)]);
                $cid = (int)q('SELECT id FROM erp_tds_certs WHERE side = ? AND party_id = ? AND quarter = ?', [$side, $pid, $qr])->fetchColumn();
                if (($n = doc_store('doc', 'tds', 'tds-' . $cid)) !== '') q('UPDATE erp_tds_certs SET file = ? WHERE id = ?', [$n, $cid]);
                flash('Certificate saved.');
            }
        }
    }
    redirect('tds', $per['q']);
}
$in = can('invoices') ? tds_rows('in', $per['a'], $per['b']) : [];
$out = can('bills') ? tds_rows('out', $per['a'], $per['b']) : [];
$gi = tds_groups($in, 'in');
$go = tds_groups($out, 'out');
$sum = function (array $l): float { return array_sum(array_map('floatval', array_column($l, 'tds'))); };
$todo = array_filter($out, function ($r) { return !$r['tds_paid_on']; });
$missing = array_filter($gi, function ($g) { return !$g['cert']; });
$certForm = function (array $g, string $side): string {
    $c = $g['cert'];
    $id = $side . $g['party_id'] . $g['quarter'];
    if (!can($side === 'in' ? 'invoices' : 'bills', 'edit')) return $c ? '<span class="chip s-paid">' . ($side === 'in' ? 'Received' : 'Given') . '</span>' : '<span class="chip s-issued">Missing</span>';
    $hid = csrf_field() . '<input type="hidden" name="side" value="' . $side . '"><input type="hidden" name="party" value="' . $g['party_id'] . '"><input type="hidden" name="quarter" value="' . h($g['quarter']) . '">';
    return ($c ? '<span class="chip s-paid">' . ($side === 'in' ? 'Received' : 'Given') . ' ' . h(nice_date($c['got_on'])) . '</span>' . (tds_cert_file($c) !== '' ? ' <a class="small" target="_blank" rel="noopener" href="' . h(url('docfile', ['k' => 'tds', 'id' => $c['id']])) . '">Open</a>' : '') : '<span class="chip s-issued">Missing</span>')
        . '<details class="t-cert"><summary class="small">' . ($c ? 'Change' : 'Add certificate') . '</summary><form method="post" enctype="multipart/form-data" class="stack">' . $hid . '<input type="hidden" name="act" value="cert"><label>' . ($side === 'in' ? 'Received on' : 'Given on') . '<input type="date" name="got_on" value="' . h($c['got_on'] ?? date('Y-m-d')) . '" required></label><label>Certificate no. (optional)<input name="number" maxlength="60" value="' . h($c['number'] ?? '') . '"></label><label>File (PDF, JPG or PNG, optional)<input type="file" name="doc" accept="application/pdf,.pdf,image/jpeg,.jpg,.jpeg,image/png,.png"></label><button class="btn sm" type="submit">Save</button></form>'
        . ($c ? '<form method="post" data-confirm="Move this certificate to the Bin?">' . $hid . '<input type="hidden" name="act" value="uncert"><button class="linkbtn small" type="submit">Remove</button></form>' : '') . '</details>';
};
page_start('TDS', 'tds');
echo head_row('TAX DEDUCTED AT SOURCE · ' . strtoupper($per['label']), 'TDS');
echo period_bar('tds', $per); ?>
<div class="kpis"><div class="kpi dark"><div class="lab">Clients deducted from you</div><div class="val"><?= money($sum($in)) ?></div><div class="sub">You can claim this against your income tax</div></div>
<div class="kpi"><div class="lab">Certificates missing from clients</div><div class="val<?= $missing ? ' neg' : '' ?>"><?= count($missing) ?></div><div class="sub">Worth <?= money($sum($missing)) ?></div></div>
<div class="kpi"><div class="lab">You deducted from others</div><div class="val"><?= money($sum($out)) ?></div><div class="sub"><?= count($out) ?> bill<?= count($out) === 1 ? '' : 's' ?></div></div>
<div class="kpi"><div class="lab">Still to deposit</div><div class="val<?= $todo ? ' neg' : '' ?>"><?= money($sum($todo)) ?></div><div class="sub"><?= $todo ? 'Earliest is due ' . h(nice_date(tds_due(min(array_column($todo, 'inv_date'))))) : 'Nothing waiting' ?></div></div></div>
<?php if (can('invoices')): ?><section class="card flush"><div class="card-h"><h2>Clients deducted from you</h2></div><?php if (!$gi): ?><p class="empty">Nothing recorded. When a client pays less because of TDS, open the invoice and fill in “TDS the client deducted”.</p><?php else: ?><div class="tw"><table class="t neat"><thead><tr><th scope="col">Client</th><th scope="col">Quarter</th><th scope="col">Invoices</th><th scope="col" class="r">TDS</th><th scope="col">Certificate</th></tr></thead><tbody><?php foreach ($gi as $g): ?><tr><th scope="row"><?= h($g['name']) ?></th><td class="nowrap"><?= h(tds_quarter_name($g['quarter'])) ?></td><td><?php foreach ($g['docs'] as $d) echo '<a class="mono small" href="' . h(url('invoice', ['id' => $d['id']])) . '">' . h(invoice_label($d)) . '</a> '; ?></td><td class="r"><b><?= money($g['tds']) ?></b></td><td><?= $certForm($g, 'in') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><?php endif; ?>
<?php if (can('bills')): ?><section class="card flush"><div class="card-h"><h2>You deducted from artists and vendors</h2></div><?php if (!$out): ?><p class="empty">No TDS on bills in this period.</p><?php else: ?><div class="tw"><table class="t neat"><thead><tr><th scope="col">Bill</th><th scope="col">PAN</th><th scope="col">Bill date</th><th scope="col" class="r">TDS</th><th scope="col">Deposited with the government</th></tr></thead><tbody><?php foreach ($out as $r): $late = !$r['tds_paid_on'] && tds_due($r['inv_date']) < date('Y-m-d'); ?><tr><td><b><?= h($r['party_name']) ?></b><br><a class="mono small" href="<?= h(url('invoice', ['id' => $r['id']])) ?>"><?= h(invoice_label($r)) ?></a></td><td class="mono"><?= $r['pan'] ? h($r['pan']) : '<span class="neg small">Missing</span>' ?></td><td class="nowrap"><?= h(nice_date($r['inv_date'])) ?></td><td class="r"><b><?= money((float)$r['tds']) ?></b><br><span class="muted small"><?= h(rtrim(rtrim((string)$r['tds_rate'], '0'), '.')) ?>%</span></td><td><?= $r['tds_paid_on'] ? '<span class="chip s-paid">' . h(nice_date($r['tds_paid_on'])) . '</span>' . ($r['tds_challan'] ? ' <span class="small muted">' . h($r['tds_challan']) . '</span>' : '') : '<span class="chip s-' . ($late ? 'overdue' : 'issued') . '">Due ' . h(nice_date(tds_due($r['inv_date']))) . '</span>' ?>
<?php if (can('bills', 'edit')): ?><details class="t-cert"><summary class="small"><?= $r['tds_paid_on'] ? 'Change' : 'Mark as deposited' ?></summary><form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="deposit"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><label>Deposited on<input type="date" name="paid_on" value="<?= h($r['tds_paid_on'] ?: date('Y-m-d')) ?>"></label><label>Challan no. (optional)<input name="challan" maxlength="60" value="<?= h((string)$r['tds_challan']) ?>"></label><button class="btn sm" type="submit">Save</button></form></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php if ($go): ?><section class="card flush"><div class="card-h"><h2>Certificates you give them</h2></div><div class="tw"><table class="t neat"><thead><tr><th scope="col">Artist or vendor</th><th scope="col">Quarter</th><th scope="col" class="r">TDS</th><th scope="col">Certificate</th></tr></thead><tbody><?php foreach ($go as $g): ?><tr><th scope="row"><?= h($g['name']) ?></th><td class="nowrap"><?= h(tds_quarter_name($g['quarter'])) ?></td><td class="r"><b><?= money($g['tds']) ?></b></td><td><?= $certForm($g, 'out') ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; endif; ?>
<p class="hint">Due dates here are the usual ones: the 7th of the next month, and 30 April for March. Rates, sections and form numbers change, so check them with your CA before you file.</p>
<?php
page_end();
