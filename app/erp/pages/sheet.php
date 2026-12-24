<?php
// A quote sheet shared by link: anyone with the link can read and download it. Nothing else in the ERP is reachable from here.
$t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$r = preg_match('/^[0-9a-f]{32}$/', $t) ? q('SELECT * FROM outreach_sheets WHERE token = ?', [$t])->fetch() : null;
if (!$r) { http_response_code(404); erp_plain('This link no longer works', 'Please ask Circulr Entertainment for a new one: +91 92820 41414.'); return; }
$s = sheet_load($r);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= h($s['title']) ?> · Circulr Entertainment</title>
<link rel="icon" href="/img/favicon-32.png"><link rel="stylesheet" href="/erp/assets/erp.css?v=<?= ERP_ASSET_VER ?>"><link rel="stylesheet" href="/erp/assets/sheets.css?v=<?= ERP_ASSET_VER ?>"></head><body class="qs-public"><main>
<div class="qs-top"><button class="btn pri" type="button" data-qs-pdf>Download PDF</button></div>
<section class="card" data-qs="<?= h(sheet_json($s)) ?>"><?= sheet_html($s) ?></section></main>
<script src="/erp/assets/sheets.js?v=<?= ERP_ASSET_VER ?>"></script></body></html>
<?php
