<?php
// Who is booked, on hold or not available, month by month, and who is free on a date.
$P = $_SERVER['REQUEST_METHOD'] === 'POST';
$m = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string)($_GET['m'] ?? '')) ? $_GET['m'] : (real_date((string)($_GET['on'] ?? '')) ? substr($_GET['on'], 0, 7) : date('Y-m'));
$art = get_int('artist');
$on = real_date((string)($_GET['on'] ?? '')) ? $_GET['on'] : '';
if ($P) {
    if (post('act') === 'unblock') {
        $b = q('SELECT b.*, p.name FROM erp_blocks b JOIN erp_products p ON p.id = b.product_id WHERE b.id = ?', [(int)post('id', 10)])->fetch();
        if ($b) {
            $pdo = db();
            $pdo->beginTransaction();
            $row = $b; unset($row['name']);
            bin_put('block', $b['name'], nice_date($b['date_from']) . ' to ' . nice_date($b['date_to']) . ' ' . $b['reason'], ['block' => $row]);
            q('DELETE FROM erp_blocks WHERE id = ?', [$b['id']]);
            $pdo->commit();
            flash($b['name'] . ' is available again on those dates.');
        }
    } else {
        $a = q('SELECT * FROM erp_products WHERE id = ?', [(int)post('product_id', 10)])->fetch();
        $from = post('date_from', 10);
        $to = post('date_to', 10) ?: $from;
        if (!$a) flash('Choose the artist.', 'err');
        elseif (!real_date($from) || !real_date($to) || $to < $from) flash('Check the dates: the last day can’t be before the first.', 'err');
        else {
            $c = array_filter(calendar_items($from, $to), function ($x) use ($a) { return $x['product_id'] === (int)$a['id'] && in_array($x['state'], ['booked', 'hold'], true); });
            q('INSERT INTO erp_blocks (product_id, date_from, date_to, reason, created_at) VALUES (?, ?, ?, ?, NOW())', [$a['id'], $from, $to, post('reason', 200)]);
            flash($a['name'] . ' is marked as not available from ' . nice_date($from) . ' to ' . nice_date($to) . '.' . ($c ? ' Careful: ' . clash_line(reset($c)) . '.' : ''), $c ? 'warn' : 'ok');
            $m = substr($from, 0, 7);
        }
    }
    redirect('calendar', array_filter(['m' => $m, 'artist' => $art ?: null]));
}
$first = $m . '-01';
$last = date('Y-m-t', strtotime($first));
$items = calendar_items($first, $last);
if ($art) $items = array_filter($items, function ($x) use ($art) { return $x['product_id'] === $art; });
$days = [];
foreach ($items as $x) for ($t = strtotime(max($first, $x['from'])); $t <= strtotime(min($last, $x['to'])); $t = strtotime('+1 day', $t)) $days[(int)date('j', $t)][] = $x;
$order = ['booked' => 0, 'hold' => 1, 'away' => 2, 'post' => 3, 'ask' => 4];
foreach ($days as &$l) usort($l, function ($a, $b) use ($order) { return $order[$a['state']] <=> $order[$b['state']] ?: strcmp($a['artist'], $b['artist']); });
unset($l);
$artists = q("SELECT id, name, category FROM erp_products WHERE active = 1 AND category NOT IN ('Service', 'Services') ORDER BY name")->fetchAll();
$go = function (string $rel) use ($first, $art) { return url('calendar', array_filter(['m' => date('Y-m', strtotime($rel, strtotime($first))), 'artist' => $art ?: null])); };
$chip = function (array $x): string {
    $t = '<b>' . h($x['artist']) . '</b><small>' . h(BUSY_LABELS[$x['state']] . ' · ' . $x['title']) . '</small>';
    return $x['deal'] ? '<a class="cal-' . $x['state'] . '" href="' . h(url('deal', ['id' => $x['deal']])) . '">' . $t . '</a>' : '<span class="cal-' . $x['state'] . '">' . $t . '</span>';
};
page_start('Artist calendar', 'calendar');
echo head_row('BOOKED, ON HOLD OR FREE', 'Artist calendar', btn(url('deals'), 'All deals') . btn(url('deal_edit', $art ? ['artist' => $art] : []), '+ New deal', true)); ?>
<div class="filters"><a class="btn sm" href="<?= h($go('-1 month')) ?>">← <?= date('M', strtotime('-1 month', strtotime($first))) ?></a><h2 class="cal-m"><?= date('F Y', strtotime($first)) ?></h2><a class="btn sm" href="<?= h($go('+1 month')) ?>"><?= date('M', strtotime('+1 month', strtotime($first))) ?> →</a>
<?php if ($m !== date('Y-m')): ?><a class="pill" href="<?= h(url('calendar', array_filter(['artist' => $art ?: null]))) ?>">This month</a><?php endif; ?><span class="gap"></span>
<form method="get" class="filters"><input type="hidden" name="p" value="calendar"><input type="hidden" name="m" value="<?= h($m) ?>"><label class="inline">Artist<select name="artist" data-autosubmit><option value="">Everyone</option><?php foreach ($artists as $a) echo '<option value="' . (int)$a['id'] . '"' . ((int)$a['id'] === $art ? ' selected' : '') . '>' . h($a['name']) . '</option>'; ?></select></label></form></div>
<section class="card flush"><div class="cal" role="table" aria-label="<?= date('F Y', strtotime($first)) ?>">
<div class="cal-h" role="row"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $w) echo '<span role="columnheader">' . $w . '</span>'; ?></div>
<div class="cal-g" role="row"><?php echo str_repeat('<div class="off" role="cell"></div>', (int)date('N', strtotime($first)) - 1);
for ($n = 1; $n <= (int)date('t', strtotime($first)); $n++): $ds = $m . sprintf('-%02d', $n); ?><div role="cell" class="<?= $ds === date('Y-m-d') ? 'today' : '' ?><?= empty($days[$n]) ? ' none' : '' ?>"><a class="cal-d" href="<?= h(url('calendar', array_filter(['on' => $ds, 'artist' => $art ?: null]))) ?>#free" aria-label="<?= h(long_date($ds)) ?>: who is free"><span><?= $n ?></span><i><?= date('D', strtotime($ds)) ?></i></a><?php foreach ($days[$n] ?? [] as $x) echo $chip($x); ?></div><?php endfor; echo str_repeat('<div class="off" role="cell"></div>', 7 - (int)date('N', strtotime($last))); ?></div></div>
<div class="card-f cal-key"><?php foreach (BUSY_LABELS as $k => $l) echo '<span class="cal-' . $k . '">' . $l . '</span>'; ?><span class="hint">Click a date to see who is free.</span></div></section>
<div class="grid2">
<section class="card stack" id="free"><h2>Who is free on a date?</h2><form method="get" class="inline-form"><input type="hidden" name="p" value="calendar"><label class="inline">Date<input type="date" name="on" value="<?= h($on) ?>" required></label><button class="btn sm pri" type="submit">Check</button></form>
<?php if ($on !== ''): $by = ['booked' => [], 'hold' => [], 'away' => []]; $not = []; foreach (calendar_items($on, $on) as $x) if (isset($by[$x['state']])) { $by[$x['state']][] = $x; $not[$x['product_id']] = 1; } $free = array_filter($artists, function ($a) use ($not) { return !isset($not[(int)$a['id']]); }); ?>
  <h3><?= h(long_date($on)) ?></h3><?php foreach ($by as $k => $l) if ($l) { echo '<div class="cal-list">'; foreach ($l as $x) echo $chip($x); echo '</div>'; } ?>
  <p><b><?= count($free) ?></b> of <?= count($artists) ?> artists are free.<?= !array_filter($by) ? ' Nobody is booked, on hold or blocked.' : '' ?></p>
  <?php if ($art && ($me = array_values(array_filter($artists, function ($a) use ($art) { return (int)$a['id'] === $art; })))): ?><p class="flash <?= isset($not[$art]) ? 'err' : 'ok' ?>"><?= h($me[0]['name']) ?> is <?= isset($not[$art]) ? 'not free' : 'free' ?>.</p><?php endif; ?>
  <details><summary>See who is free</summary><p class="free"><?php foreach ($free as $a) echo '<a class="pill" href="' . h(url('deal_edit', ['artist' => $a['id'], 'on' => $on])) . '">' . h($a['name']) . '</a>'; ?></p><p class="hint">Click a name to start a deal for that date.</p></details><?php endif; ?></section>
<section class="card stack"><h2>Dates an artist can’t work</h2><p class="hint">Leave, travel, or a show booked by someone else. You’ll be warned before booking over it.</p>
<form method="post" class="fields"><?= csrf_field() ?><input type="hidden" name="act" value="block"><label class="span2">Artist<select name="product_id" required><option value="">Choose…</option><?php foreach ($artists as $a) echo '<option value="' . (int)$a['id'] . '"' . ((int)$a['id'] === $art ? ' selected' : '') . '>' . h($a['name']) . '</option>'; ?></select></label>
<label>From<input type="date" name="date_from" value="<?= h($on) ?>" required></label><label>To<input type="date" name="date_to"></label><label class="span2">Reason (optional)<input name="reason" maxlength="200" placeholder="On holiday"></label><div class="span2"><button class="btn" type="submit">Block these dates</button></div></form>
<?php $bl = q('SELECT b.*, p.name FROM erp_blocks b JOIN erp_products p ON p.id = b.product_id WHERE b.date_to >= ? ORDER BY b.date_from LIMIT 100', [date('Y-m-d')])->fetchAll(); if ($bl): ?><div class="tw"><table class="t"><tbody><?php foreach ($bl as $b): ?><tr><th scope="row"><?= h($b['name']) ?></th><td><?= h(nice_date($b['date_from']) . ($b['date_to'] > $b['date_from'] ? ' to ' . nice_date($b['date_to']) : '')) ?><br><span class="muted small"><?= h($b['reason']) ?></span></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="unblock"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="linkbtn small" type="submit">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section></div>
<?php
page_end();
