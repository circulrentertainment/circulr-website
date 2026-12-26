<?php
$id = get_int('id');
$d = $id ? deal($id) : null;
if ($id && !$d) { flash('That deal isn’t in the ERP.', 'warn'); redirect('deals'); }
$v = $d ?: DEAL_BLANK;
if (!$d && real_date((string)($_GET['on'] ?? ''))) $v['event_date'] = $_GET['on'];
if (!$d && ($a = get_int('artist')) && ($p = q('SELECT * FROM erp_products WHERE id = ?', [$a])->fetch())) $v['artists'][] = ['product_id' => $a, 'name' => $p['name'], 'client_fee' => (float)$p['client_fee'], 'artist_fee' => (float)$p['artist_fee']];
if (!$d && ($c = get_int('party')) && party($c)) $v['party_id'] = $c;
$err = '';
$clash = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = deal_from_post($v);
    $v = $new + $v;
    $err = deal_error($new);
    if (!$err && in_array(deal_busy($new), ['booked', 'hold'], true)) $clash = deal_clashes($new, $id);
    if (!$err && $new['stage'] === 'Paid' && $id && ($why = deal_not_paid($id))) $err = $why;
    if (!$err && (!$clash || !empty($_POST['clash_ok']))) {
        $pdo = db();
        $pdo->beginTransaction();
        $id = deal_save($new, $id);
        $pdo->commit();
        $d = deal($id);
        erp_log('deal_saved', deal_label($d));
        flash('Deal saved.');
        redirect('deal', ['id' => $id]);
    }
}
$rows = $v['artists'] ?: [['product_id' => null, 'name' => '', 'work' => '', 'client_fee' => 0, 'artist_fee' => 0]];
$works = work_names();
$wopt = function (string $sel) use ($works): string {
    $o = '<option value="">Choose…</option>';
    foreach ($sel !== '' && !in_array($sel, $works, true) ? array_merge([$sel], $works) : $works as $w) $o .= '<option' . ($w === $sel ? ' selected' : '') . '>' . h($w) . '</option>';
    return $o;
};
$prods = products(false);
$opt = function (int $sel) use ($prods): string {
    $o = '<option value="">Choose…</option>';
    foreach ($prods as $p) if ($p['active'] || (int)$p['id'] === $sel) $o .= '<option value="' . (int)$p['id'] . '"' . ((int)$p['id'] === $sel ? ' selected' : '') . ' data-cf="' . h((float)$p['client_fee'] > 0 ? plain_num($p['client_fee']) : '') . '" data-af="' . h((float)$p['artist_fee'] > 0 ? plain_num($p['artist_fee']) : '') . '">' . h($p['name']) . '</option>';
    return $o;
};
page_start($d ? 'Edit deal' : 'New deal', 'deals');
echo head_row('DEAL', $d ? 'Edit deal' : 'New deal', btn($d ? url('deal', ['id' => $id]) : url('deals'), 'Back'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>'; ?>
<form method="post" class="stack" data-deal><?= csrf_field() ?>
<?php if ($clash && !$err): ?><section class="card warn-card stack" role="alert"><h2>Check the date first</h2><ul class="plain"><?php foreach ($clash as $x) echo '<li><b>' . h(clash_line($x)) . '</b></li>'; ?></ul><label class="check"><input type="checkbox" name="clash_ok" value="1"> I’ve checked. Save it anyway</label><div><button class="btn pri" type="submit">Save deal</button></div></section><?php endif; ?>
<div class="grid-main"><div class="stack">
  <section class="card stack"><h2>What it is</h2><div class="fields">
    <label>Kind<select name="type"><?php foreach (DEAL_TYPES as $k => $l) echo '<option value="' . $k . '"' . ($k === $v['type'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
    <label>Stage<select name="stage"><?php foreach (DEAL_STAGES as $x) echo '<option' . ($x === $v['stage'] ? ' selected' : '') . '>' . $x . '</option>'; ?></select></label>
    <label class="span2">Name (optional)<input name="title" value="<?= h($v['title']) ?>" maxlength="200" placeholder="Annual day, summer campaign…"></label>
    <label>Date<input type="date" name="event_date" value="<?= h((string)$v['event_date']) ?>"></label>
    <label>Last day (only if longer than one day)<input type="date" name="end_date" value="<?= h((string)$v['end_date']) ?>"></label>
    <label>Venue<input name="venue" value="<?= h($v['venue']) ?>" maxlength="200"></label>
    <label>City<input name="city" value="<?= h($v['city']) ?>" maxlength="120"></label>
    <label class="check span2"><input type="checkbox" name="hold" value="1"<?= $v['hold'] ? ' checked' : '' ?>> Hold this date for the artist while we wait for the client</label>
  </div></section>
  <section class="card stack"><h2>Artists and fees</h2><p class="hint">Before GST. Choose the artist and the type of work, and the client fee fills in from your quote sheets. You can change it. If the artist pays you a commission, type the artist fee after taking it off.</p>
    <div data-dealrows<?= price_attr() ?>><?php foreach ($rows as $r): ?><div class="d-row"><label class="d-art">Artist or service<select name="a[product_id][]" data-dprod><?= $opt((int)$r['product_id']) ?></select></label><label class="d-work">Type of work<select name="a[work][]" data-dwork><?= $wopt((string)($r['work'] ?? '')) ?></select></label><label class="d-name">Or type a name<input name="a[name][]" value="<?= h($r['product_id'] ? '' : $r['name']) ?>" maxlength="160"></label>
      <label>Client fee (₹)<input name="a[client_fee][]" value="<?= (float)$r['client_fee'] > 0 ? h(plain_num($r['client_fee'])) : '' ?>" inputmode="decimal" data-cf></label><label>Artist fee (₹)<input name="a[artist_fee][]" value="<?= (float)$r['artist_fee'] > 0 ? h(plain_num($r['artist_fee'])) : '' ?>" inputmode="decimal" data-af></label><button type="button" class="x" data-drop aria-label="Remove this artist">×</button><div class="qfees" data-fees hidden></div></div><?php endforeach; ?></div>
    <div><button type="button" class="linkbtn" data-dadd>+ Add another artist</button></div></section>
  <section class="card stack"><h2>Client</h2><div class="fields">
    <label class="span2">Saved client<select name="party_id"><option value="">Not saved yet: type below</option><?php foreach (parties() as $p) if ($p['kind'] !== 'vendor' || (int)$p['id'] === (int)$v['party_id']) echo '<option value="' . (int)$p['id'] . '"' . ((int)$p['id'] === (int)$v['party_id'] ? ' selected' : '') . '>' . h($p['name']) . '</option>'; ?></select></label>
    <label>Company or brand<input name="org" value="<?= h($v['org']) ?>" maxlength="200"></label><label>Contact person<input name="contact" value="<?= h($v['contact']) ?>" maxlength="160"></label>
    <label>Phone / WhatsApp<input name="phone" value="<?= h($v['phone']) ?>" maxlength="40" inputmode="tel"></label><label>Email<input type="email" name="email" value="<?= h($v['email']) ?>" maxlength="190"></label></div></section>
  <section class="card fields"><label class="span2">Notes<textarea name="notes" rows="4" maxlength="4000"><?= h($v['notes']) ?></textarea></label>
    <?php if (!erp_user()): ?><label class="check span2"><input type="checkbox" name="owner_only" value="1"<?= $v['owner_only'] ? ' checked' : '' ?>> Only I can see this deal <span class="hint">Your team sees only that the artist is busy.</span></label><?php endif; ?></section>
</div>
<aside class="card dark stack sticky"><div class="eyebrow">YOUR MARGIN</div>
  <div class="row"><span>Client pays</span><b data-m="in">—</b></div><div class="row"><span>Artists get</span><b data-m="out">—</b></div>
  <label>Other costs (₹)<input name="other_cost" value="<?= (float)$v['other_cost'] > 0 ? h(plain_num($v['other_cost'])) : '' ?>" inputmode="decimal" data-oc placeholder="Travel, production…"></label><hr>
  <div class="row total"><span>You keep</span><b data-m="left">—</b></div><button class="btn pri" type="submit">Save deal</button></aside></div></form>
<?php
page_end(['fees.js', 'deals.js']);
