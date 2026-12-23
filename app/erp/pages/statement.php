<?php
// A client's or vendor's account to print, save as PDF and send.
$id = get_int('id');
$p = party($id);
if (!$p) { flash('That client or vendor isn’t in the ERP.', 'warn'); redirect('parties'); }
$per = period_get('fy0');
$all = statement_rows($id, $per['b']);
$open = 0.0; $rows = [];
foreach ($all as $r) if ($r['on'] < $per['a']) $open += $r['amt']; else $rows[] = $r;
$bal = $open;
$end = round($open + array_sum(array_column($rows, 'amt')), 2);
$biz = setting('biz_name', 'Circulr Entertainment');
$to = $per['to'] !== '' ? min($per['to'], date('Y-m-d')) : date('Y-m-d');
$say = abs($end) <= 0.005 ? 'Nothing is owed on either side.' : ($end > 0 ? 'Balance to be paid to ' . $biz . ': ' . money($end) : 'Balance to be paid to ' . $p['name'] . ': ' . money(-$end));
$lines = function (string $s): string { return implode('<br>', array_map('h', array_filter(array_map('trim', preg_split('/\R/', $s)), 'strlen'))); };
$text = 'Hi ' . $p['name'] . ",\n\nPlease find your statement with " . $biz . ' (' . $per['label'] . ") attached.\n\n" . $say . "\n\nPlease tell us if anything looks different on your side.\n\nRegards,\n" . $biz;
$subject = 'Statement of account from ' . $biz;
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= h('STATEMENT - ' . $p['name'] . ' - ' . $per['label']) ?></title>
<link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>">
<link rel="stylesheet" href="/erp/assets/invoice.css?v=<?= ERP_ASSET_VER ?>"></head>
<body class="inv-print long-print"><style>@page{margin:15mm 16mm}</style>
<div class="bar-top noprint"><a href="<?= h(url('party', ['id' => $id])) ?>">← Back</a><span>In the print window choose “Save as PDF”, paper A4, margins Default.</span><button type="button" data-print>Print / Save as PDF</button></div>
<div class="inv-note noprint stack"><?= period_bar('statement', $per, ['id' => (string)$id]) ?></div>
<article class="page stmt"><header class="s-top"><div><div class="biz"><?= h(mb_strtoupper($biz)) ?></div><?= $lines(setting('biz_address')) ?><?= setting('biz_gstin') !== '' ? '<br>GSTIN: ' . h(setting('biz_gstin')) : '' ?></div><img src="/img/circulr-wordmark.png" alt="Circulr"></header>
<h1>Statement of account</h1><div class="c-two"><div>For<br><b><?= h($p['name']) ?></b><br><?= $lines((string)$p['address']) ?><?= $p['gstin'] !== '' ? '<br>GSTIN: ' . h($p['gstin']) : '' ?></div><div>Period<br><b><?= h($per['key'] === 'all' ? 'Up to ' . nice_date($to) : ($per['from'] !== '' ? nice_date($per['from']) . ' to ' : 'Up to ') . nice_date($to)) ?></b></div></div>
<table class="st"><thead><tr><th scope="col">Date</th><th scope="col">Details</th><th scope="col" class="r">Charged</th><th scope="col" class="r">Paid or credited</th><th scope="col" class="r">Balance</th></tr></thead><tbody>
<?php if ($per['from'] !== ''): ?><tr><td><?= h(nice_date($per['from'])) ?></td><td>Balance brought forward</td><td></td><td></td><td class="r"><?= money($bal, false) ?></td></tr><?php endif; ?>
<?php foreach ($rows as $r): $bal = round($bal + $r['amt'], 2); ?><tr><td><?= h(nice_date($r['on'])) ?></td><td><b><?= h($r['what']) ?></b><?= $r['detail'] !== '' ? '<br>' . h($r['detail']) : '' ?></td><td class="r"><?= $r['amt'] > 0 ? money($r['amt'], false) : '' ?></td><td class="r"><?= $r['amt'] < 0 ? money(-$r['amt'], false) : '' ?></td><td class="r"><?= money($bal, false) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5">Nothing in this period.</td></tr><?php endif; ?></tbody></table>
<p class="s-end"><b><?= h($say) ?></b></p><p class="s-foot">All amounts in rupees. A minus balance is owed to <?= h($p['name']) ?>. This is a computer generated statement.</p></article>
<div class="inv-note noprint"><section class="card stack msgbox" data-msg-box><h2>Send it</h2><p class="hint">Save the PDF first, then open the message and attach it.</p><label>Message<textarea rows="9" data-text><?= h($text) ?></textarea></label><input type="hidden" data-subject value="<?= h($subject) ?>"><div class="row-actions"><?= send_links((string)$p['phone'], (string)$p['email'], $subject, $text) ?: '<span class="hint">Add a phone or email to ' . h($p['name']) . ' first.</span>' ?></div></section><br></div>
<script src="/erp/assets/erp.js?v=<?= ERP_ASSET_VER ?>"></script><script src="/erp/assets/msg.js?v=<?= ERP_ASSET_VER ?>"></script>
</body></html>
