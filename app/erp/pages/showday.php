<?php
$id = get_int('id');
$d = deal($id);
if (!$d) { flash('That deal isn’t in the ERP.', 'warn'); redirect('deals'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $typed = post('map', 400);
    $s = showday_from_post();
    q('UPDATE erp_deals SET showday = ?, updated_at = NOW() WHERE id = ?', [json_encode($s, JSON_UNESCAPED_UNICODE), $id]);
    erp_log('showday_saved', deal_label($d));
    if ($typed !== '' && $s['map'] === '') flash('Saved, but the Google Maps link was left out. It should start with https://', 'warn');
    else flash('Show-day sheet saved.');
    redirect('showday', ['id' => $id]);
}
$new = (string)($d['showday'] ?? '') === '';
$s = showday($d);
$H = showday_head($d);
$field = function (string $k, int $rows = 0) use ($s): string {
    [$l, $eg, $n] = SHOW_TEXTS[$k];
    return $rows ? '<label class="span2">' . h($l) . '<textarea name="' . $k . '" rows="' . $rows . '" maxlength="' . $n . '" placeholder="' . h($eg) . '">' . h($s[$k]) . '</textarea></label>'
        : '<label' . ($k === 'map' || $k === 'address' ? ' class="span2"' : '') . '>' . h($l) . '<input name="' . $k . '" value="' . h($s[$k]) . '" maxlength="' . $n . '" placeholder="' . h($eg) . '"' . ($k === 'map' ? ' inputmode="url"' : '') . '></label>';
};
$times = $s['times'] ?: [['', '']];
$people = $s['people'] ?: [['', '', '']];
page_start('Show-day sheet', 'deals');
echo head_row('SHOW-DAY SHEET', deal_label($d), btn(url('deal', ['id' => $id]), 'Back to the deal')); ?>
<form method="post" class="grid-main" data-showday="<?= h(json_encode($H + ['heads' => array_map(function ($f) { return $f[0]; }, SHOW_TEXTS)], JSON_UNESCAPED_UNICODE)) ?>"><?= csrf_field() ?>
<div class="stack">
  <section class="card stack"><h2><?= h($H['artist']) ?></h2><p class="muted sd-top"><?= h(implode(' · ', array_filter([$H['date'], $H['venue'], $H['city']], 'strlen'))) ?> &nbsp;<a class="small" href="<?= h(url('deal_edit', ['id' => $id])) ?>">Change on the deal</a></p>
    <p class="hint">For the artist and crew. It never shows a fee, the client’s bill or your notes on the deal. Anything left empty is left out.</p></section>
  <section class="card stack"><h2>Timings</h2>
    <div class="stack sd-list" data-sd-list="times"><?php foreach ($times as [$t, $w]): ?><div class="sd-row"><label>Time<input type="time" name="times[0][]" value="<?= h($t) ?>"></label><label>What happens<input name="times[1][]" value="<?= h($w) ?>" maxlength="80"></label><button type="button" class="x" data-sd-drop aria-label="Remove this line">×</button></div><?php endforeach; ?></div>
    <div><button type="button" class="linkbtn" data-sd-add="times">+ Add a time</button></div>
    <div class="fields"><?= $field('length') . $field('dress') ?></div></section>
  <section class="card stack"><h2>Venue</h2><div class="fields"><?= $field('address') . $field('map') ?></div></section>
  <section class="card stack"><h2>Who to call</h2>
    <div class="stack sd-list" data-sd-list="people" data-most="<?= SHOW_PEOPLE ?>"><?php foreach ($people as [$r, $n, $p]): ?><div class="sd-row three"><label>Role<input name="people[0][]" value="<?= h($r) ?>" maxlength="60"></label><label>Name<input name="people[1][]" value="<?= h($n) ?>" maxlength="100"></label><label>Phone<input name="people[2][]" value="<?= h($p) ?>" maxlength="40" inputmode="tel"></label><button type="button" class="x" data-sd-drop aria-label="Remove this person">×</button></div><?php endforeach; ?></div>
    <div><button type="button" class="linkbtn" data-sd-add="people">+ Add a person</button></div></section>
  <section class="card stack"><h2>Travel and stay</h2><div class="fields"><?= $field('travel', 4) . $field('hotel', 3) ?></div></section>
  <section class="card stack"><h2>At the venue</h2><?php if (($s['from'] ?? '') !== ''): ?><p class="flash info">Sound, light and stage is copied from <?= h($s['from']) ?>. Check it still fits.</p><?php endif; ?><div class="fields"><?= $field('tech', 5) . $field('food', 2) . $field('notes', 3) ?></div></section>
</div>
<aside class="card dark stack sticky sd-side"><div class="eyebrow">THE SHEET</div>
  <div class="sd-pdf" data-sd-view role="img" aria-label="The show-day sheet as it will look"><p>Making the picture…</p></div>
  <button class="btn pri" type="submit">Save</button>
  <button class="btn" type="button" data-sd-pdf>Download PDF</button>
  <button class="btn" type="button" data-sd-send hidden>Send PDF</button>
  <a class="btn" target="_blank" rel="noopener" href="https://wa.me/" data-sd-wa>Send as a WhatsApp message</a>
  <p class="why">WhatsApp opens with the message ready, and you choose who gets it. To send the PDF from a computer, download it and attach it in the chat.</p></aside></form>
<?php
page_end(['sheets.js', 'showday.js']);
