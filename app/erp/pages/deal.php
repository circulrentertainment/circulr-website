<?php
$id = get_int('id');
$d = deal($id);
if (!$d) { flash('That deal isn’t in the ERP.', 'warn'); redirect('deals'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'delete') {
        deal_bin($id);
        erp_log('deal_deleted', deal_label($d));
        flash(deal_label($d) . ' moved to the Bin. You can restore it for ' . BIN_DAYS . ' days. Its invoices, bills and quotes are kept.');
        redirect('deals');
    } elseif ($act === 'stage') {
        if (in_array($to = post('stage', 12), DEAL_STAGES, true)) redirect_after_stage($d, $to, true);
    } elseif ($act === 'hold') {
        $d['hold'] = 1 - (int)$d['hold'];
        if ($d['hold'] && !$d['event_date']) flash('Add the date first.', 'warn');
        elseif ($d['hold'] && ($c = deal_clashes($d, $id))) flash('Not held: ' . clash_line($c[0]) . '. To hold it anyway, use Edit.', 'err');
        else { q('UPDATE erp_deals SET hold = ?, updated_at = NOW() WHERE id = ?', [$d['hold'], $id]); flash($d['hold'] ? 'The date is on hold.' : 'The hold is off.'); }
    } elseif ($act === 'check') {
        $done = is_array($_POST['done'] ?? null) ? $_POST['done'] : [];
        $out = [];
        foreach (deal_checks($d) as $i => $x) {
            if (isset($_POST['drop_' . $i])) continue;
            $on = clean_text($_POST['on'][$i] ?? '', 10);
            $out[] = [$x[0], isset($done[$i]) ? (real_date($on) ? $on : ($x[1] ?: date('Y-m-d'))) : ''];
        }
        $add = post('add', 120);
        if ($add !== '' && count($out) < 30) $out[] = [$add, ''];
        $link = post('post_link', 500);
        if ($link !== '' && !preg_match('~^https?://[^\s"<>]+$~i', $link)) flash('The post link should start with https://', 'err');
        else {
            q('UPDATE erp_deals SET checklist = ?, post_link = ?, results = ?, updated_at = NOW() WHERE id = ?', [json_encode($out, JSON_UNESCAPED_UNICODE), $link, post('results', 2000), $id]);
            flash('Campaign saved.');
        }
    } elseif ($act === 'link') {
        $x = (int)post('doc', 10);
        $row = q('SELECT * FROM erp_invoices WHERE id = ?', [$x])->fetch();
        if ($row && can($row['kind'] === 'sale' ? 'invoices' : 'bills', 'edit')) { q('UPDATE erp_invoices SET deal_id = ?, event_id = NULL WHERE id = ?', [$id, $x]); flash(invoice_label($row) . ' linked.'); }
        else flash('Choose an invoice or bill you may change.', 'warn');
    } elseif ($act === 'unlink') {
        $row = q('SELECT * FROM erp_invoices WHERE id = ? AND deal_id = ?', [(int)post('doc', 10), $id])->fetch();
        if ($row && can($row['kind'] === 'sale' ? 'invoices' : 'bills', 'edit')) { q('UPDATE erp_invoices SET deal_id = NULL WHERE id = ?', [$row['id']]); flash(invoice_label($row) . ' is no longer linked. It is still in the ERP.'); }
    }
    redirect('deal', ['id' => $id]);
}
$seeInv = can('invoices');
$seeBill = can('bills');
$sales = $seeInv ? invoice_rows('sale', 'i.deal_id = ?', [$id], 100) : [];
$bills = $seeBill ? invoice_rows('purchase', 'i.deal_id = ? OR (i.deal_id IS NULL AND i.linked_id IN (SELECT id FROM erp_invoices WHERE deal_id = ?))', [$id, $id], 100) : [];
$quotes = !can('quotes') ? [] : quote_rows('q.deal_id = ?', [$id]);
$contracts = contracts_for($id);
$clash = deal_clashes($d, $id);
$busy = deal_busy($d);
$free = $seeInv || $seeBill ? q("SELECT i.id, i.kind, i.number, COALESCE(NULLIF(i.bill_name, ''), p.name) party, i.total FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE i.deal_id IS NULL AND i.event_id IS NULL AND i.status <> 'cancelled' ORDER BY i.inv_date DESC, i.id DESC LIMIT 300")->fetchAll() : [];
$next = ['Enquiry' => ['Quoted', 'Mark as quoted'], 'Quoted' => ['Confirmed', 'Mark as confirmed'], 'Confirmed' => ['Done', 'Mark as done'], 'Done' => ['Paid', 'Mark as paid'], 'Lost' => ['Enquiry', 'Reopen']][$d['stage']] ?? null;
page_start(deal_label($d), 'deals');
echo head_row(strtoupper(DEAL_TYPES[$d['type']] . ' · ' . deal_dates($d)), deal_label($d), btn(url('deal_edit', ['id' => $id]), 'Edit') . ($d['type'] !== 'brand' ? btn(url('showday', ['id' => $id]), 'Show-day sheet') : '') . btn(url('quote_edit', ['deal' => $id]), 'Make a quote') . btn(url('invoice_edit', ['kind' => 'sale', 'deal' => $id]), 'Make an invoice', true));
if ($clash) { echo '<div class="flash ' . (in_array($busy, ['booked', 'hold'], true) ? 'err' : 'warn') . '" role="alert">'; foreach ($clash as $x) echo '<div>' . h(clash_line($x)) . '</div>'; echo '</div>'; } ?>
<ol class="track" aria-label="Stage"><?php $at = array_search($d['stage'], DEAL_STAGES, true); foreach (array_slice(DEAL_STAGES, 0, 5) as $i => $x) echo '<li class="' . ($d['stage'] === 'Lost' ? '' : ($i < $at ? 'past' : ($i === $at ? 'now' : ''))) . '"' . ($i === $at ? ' aria-current="step"' : '') . '>' . $x . '</li>'; ?></ol>
<div class="grid-main"><div class="stack">
  <section class="card"><div class="meta">
    <div><div class="eyebrow">CLIENT</div><b><?= h($d['client'] ?: 'Not added yet') ?></b><?= $d['contact'] !== '' && $d['contact'] !== $d['client'] ? '<br>' . h($d['contact']) : '' ?><?= $d['email'] !== '' ? '<br><a href="mailto:' . h($d['email']) . '">' . h($d['email']) . '</a>' : '' ?><?= $d['phone'] !== '' ? '<br>' . (wa_number($d['phone']) !== '' ? '<a target="_blank" rel="noopener" href="https://wa.me/' . h(wa_number($d['phone'])) . '">' . h($d['phone']) . '</a>' : h($d['phone'])) : '' ?><?= $d['party_id'] && can('parties') ? '<br><a href="' . h(url('party', ['id' => $d['party_id']])) . '">Everything with this client →</a>' : '' ?></div>
    <div><div class="eyebrow">WHEN AND WHERE</div><b><?= h(deal_dates($d)) ?></b><br><?= h(implode(', ', array_filter([$d['venue'], $d['city']], 'strlen'))) ?: '<span class="muted">No place yet</span>' ?><br><span class="chip cal-<?= h($busy ?: 'ask') ?>"><?= h($busy !== '' ? BUSY_LABELS[$busy] : 'Lost') ?></span></div>
    <?php if ($d['booking_id'] || $d['contact_id']): ?><div><div class="eyebrow">CAME FROM</div><?= $d['booking_id'] ? '<a href="' . h(url('bookings')) . '">Website booking</a>' : 'A reply to <a href="' . h(url('outreach_contact', ['id' => $d['contact_id']])) . '">your Outreach email</a>' ?></div><?php endif; ?>
  </div><?= $d['notes'] !== '' ? '<hr><p class="pre small">' . h($d['notes']) . '</p>' : '' ?></section>

  <section class="card flush"><div class="card-h"><h2>Artists and fees</h2><a href="<?= h(url('deal_edit', ['id' => $id])) ?>">Edit</a></div>
  <?php if (!$d['artists']): ?><p class="empty">No artist yet.</p><?php else: ?><div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Artist</th><th scope="col" class="r">Client fee</th><th scope="col" class="r">Artist fee</th><th scope="col" class="r">Margin</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
  <?php foreach ($d['artists'] as $a): ?><tr><th scope="row"><?= $a['product_id'] ? '<a href="' . h(url('artist', ['id' => $a['product_id']])) . '">' . h($a['name']) . '</a>' : h($a['name']) ?><?= $a['work'] !== '' ? '<br><span class="muted small">' . h($a['work']) . '</span>' : '' ?></th><td class="r"><?= money((float)$a['client_fee']) ?></td><td class="r"><?= money((float)$a['artist_fee']) ?></td><td class="r"><b><?= money((float)$a['client_fee'] - (float)$a['artist_fee']) ?></b></td>
  <td class="nowrap"><a class="small" href="<?= h(url('invoice_edit', ['kind' => 'purchase', 'deal' => $id, 'artist' => $a['id']])) ?>">+ Artist’s bill</a><br><a class="small" href="<?= h(url('contract', ['deal' => $id, 'artist' => $a['id']])) ?>">+ Agreement</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

  <?php if ($d['type'] === 'brand'): $C = deal_checks($d); [$n, $of] = deal_checks_done($d); ?>
  <section class="card stack" id="campaign"><div class="card-h" style="padding:0"><h2>Campaign checklist</h2><span class="muted"><?= $n ?> of <?= $of ?> done</span></div>
  <progress class="payprog" max="<?= max(1, $of) ?>" value="<?= $n ?>" aria-label="Campaign progress"></progress>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="act" value="check"><button class="sr" type="submit" tabindex="-1" aria-hidden="true">Save</button>
    <div class="checks"><?php foreach ($C as $i => $x): ?><div><label class="check"><input type="checkbox" name="done[<?= $i ?>]" value="1"<?= $x[1] !== '' ? ' checked' : '' ?>> <?= h($x[0]) ?></label><label class="inline">On <input type="date" name="on[<?= $i ?>]" value="<?= h($x[1]) ?>" aria-label="Date done: <?= h($x[0]) ?>"></label><button class="linkbtn small" type="submit" name="drop_<?= $i ?>" value="1" aria-label="Take off: <?= h($x[0]) ?>">Take off</button></div><?php endforeach; ?></div>
    <div class="fields"><label class="span2">Add a step<input name="add" maxlength="120" placeholder="Story posted, invoice sent…"></label>
    <label class="span2">Post link<input name="post_link" value="<?= h($d['post_link']) ?>" maxlength="500" placeholder="https://www.instagram.com/reel/…" inputmode="url"></label>
    <label class="span2">Results to send to the brand<textarea name="results" rows="3" maxlength="2000" placeholder="Views, likes, comments, shares…"><?= h((string)$d['results']) ?></textarea></label></div>
    <div class="row-actions"><button class="btn pri" type="submit">Save campaign</button><?= $d['post_link'] !== '' ? '<a class="btn" target="_blank" rel="noopener" href="' . h($d['post_link']) . '">Open the post</a>' : '' ?></div></form>
  <?php if ($d['post_link'] !== '' || (string)$d['results'] !== ''): $msg = 'Hi ' . ($d['contact'] ?: $d['client']) . ",\n\n" . (deal_names($d) ?: 'The') . ($d['artists'] ? '’s' : '') . " post is live" . ($d['post_link'] !== '' ? ': ' . $d['post_link'] : '.') . ((string)$d['results'] !== '' ? "\n\nResults so far:\n" . $d['results'] : '') . "\n\nRegards,\n" . setting('biz_name', 'Circulr Entertainment'); ?>
  <div class="stack msgbox" data-msg-box><label>Message for the brand<textarea rows="6" data-text><?= h($msg) ?></textarea></label><input type="hidden" data-subject value="<?= h('Your campaign with ' . (deal_names($d) ?: 'us')) ?>"><div class="row-actions"><?= send_links($d['phone'], $d['email'], 'Your campaign with ' . (deal_names($d) ?: 'us'), $msg) ?: '<span class="hint">Add the client’s phone or email to send it.</span>' ?></div></div><?php endif; ?>
  </section><?php endif; ?>

  <?php foreach ([['sale', $seeInv, $sales, 'Invoices to the client', 'No invoice yet.'], ['purchase', $seeBill, $bills, 'Bills from artists and vendors', 'No bill yet. Add it when the artist’s bill comes in.']] as [$k, $see, $list, $title, $none]) if ($see): ?>
  <section class="card flush"><div class="card-h"><h2><?= $title ?></h2></div><?php if (!$list): ?><p class="empty"><?= $none ?></p><?php else: ?><div class="tw"><table class="t neat tight"><thead><tr><th scope="col">Number</th><th scope="col">Date</th><th scope="col" class="r">Before GST</th><th scope="col" class="r">Still due</th><th scope="col">Status</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
  <?php foreach ($list as $r): ?><tr><td><?= name_btn(url('invoice', ['id' => $r['id']]), invoice_label($r), (string)$r['party_name']) ?></td><td><?= h(nice_date($r['inv_date'])) ?></td><td class="r"><?= money((float)$r['taxable']) ?></td><td class="r"><?= in_array($r['status'], ['draft', 'cancelled'], true) ? '—' : money(max(0, $r['balance'])) ?></td><td><?= status_chip($r['shown_status']) ?></td>
  <td><?php if ((int)$r['deal_id'] === $id): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="unlink"><input type="hidden" name="doc" value="<?= (int)$r['id'] ?>"><button class="linkbtn small" type="submit">Unlink</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <?php endif; ?>
  <?php if ($free): ?><section class="card"><form method="post" class="linkform"><?= csrf_field() ?><input type="hidden" name="act" value="link"><label>Already have an invoice or bill for this deal?<select name="doc" required><option value="">Choose…</option><?php foreach ($free as $x) if (can($x['kind'] === 'sale' ? 'invoices' : 'bills')) echo '<option value="' . (int)$x['id'] . '">' . h(($x['kind'] === 'sale' ? '' : 'Bill: ') . invoice_label($x) . ' · ' . $x['party'] . ' · ' . money((float)$x['total'])) . '</option>'; ?></select></label><button class="btn sm" type="submit">Link it</button></form></section><?php endif; ?>

  <?php if (can('quotes')): ?><section class="card flush"><div class="card-h"><h2>Quotes</h2><a href="<?= h(url('quote_edit', ['deal' => $id])) ?>">+ New quote</a></div><?php if (!$quotes): ?><p class="empty">No quote yet.</p><?php else: ?><div class="tw"><table class="t neat tight"><tbody><?php foreach ($quotes as $r): ?><tr><td><?= name_btn(url('quote', ['id' => $r['id']]), $r['number']) ?></td><td><?= h(nice_date($r['quote_date'])) ?></td><td class="r"><b><?= money((float)$r['total']) ?></b></td><td><?= quote_chip($r['shown']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><?php endif; ?>
  <section class="card flush"><div class="card-h"><h2>Contracts</h2><a href="<?= h(url('contract', ['deal' => $id])) ?>">+ Agreement with the client</a></div><?php if (!$contracts): ?><p class="empty">No contract yet. It is filled in from this deal, and the signed copy is kept here.</p><?php else: ?><div class="tw"><table class="t neat tight"><tbody><?php foreach ($contracts as $r): ?><tr><td><?= name_btn(url('contract', ['id' => $r['id']]), $r['title'], (string)$r['who']) ?></td><td><?= h(nice_date($r['contract_date'])) ?></td><td><?= contract_chip($r) ?></td><td><?= contract_file($r) !== '' ? '<a target="_blank" rel="noopener" href="' . h(url('docfile', ['k' => 'contract', 'id' => $r['id']])) . '">Signed copy</a>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
</div>
<aside class="card dark stack sticky"><div class="eyebrow">STAGE</div><div class="big"><?= h($d['stage']) ?></div>
  <?php if ($next): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="stage"><input type="hidden" name="stage" value="<?= $next[0] ?>"><button class="btn pri wide" type="submit"><?= $next[1] ?></button></form><?php endif; ?>
  <?php if (in_array($d['stage'], ['Enquiry', 'Quoted'], true) && $d['type'] !== 'brand'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="hold"><button class="btn wide" type="submit"><?= $d['hold'] ? 'Take the hold off' : 'Hold the date' ?></button></form><?php endif; ?>
  <?php if (!in_array($d['stage'], ['Lost', 'Paid'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="stage"><input type="hidden" name="stage" value="Lost"><button class="linkbtn small" type="submit">It didn’t happen (mark as lost)</button></form><?php endif; ?>
  <hr><div class="row"><span>Client fee</span><b><?= money($d['client_fee']) ?></b></div><div class="row"><span>Artist fee</span><b>−<?= money($d['artist_fee']) ?></b></div><?php if ((float)$d['other_cost'] > 0): ?><div class="row"><span>Other costs</span><b>−<?= money((float)$d['other_cost']) ?></b></div><?php endif; ?>
  <div class="row total"><span>Your margin</span><b><?= money($d['margin']) ?></b></div><p class="why">As agreed, before GST.<?= $seeInv && $seeBill ? ' Actual profit from invoices and bills is under Profit.' : '' ?></p>
  <?php if ($sales): $m = deal_money($id); if ($m['issued']): ?><div class="row"><span>Invoiced with GST</span><b><?= money($m['billed']) ?></b></div><div class="row"><span>Received</span><b><?= money($m['got']) ?></b></div><div class="row"><span>Still due</span><b><?= money($m['due']) ?></b></div><?php endif; endif; ?>
  <form method="post" data-confirm="<?= h('Move this deal to the Bin? You can restore it for ' . BIN_DAYS . ' days. Its invoices, bills and quotes stay. Its contracts go with it.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="linkbtn small del" type="submit">Delete this deal</button></form>
</aside></div>
<?php
page_end('msg.js');
