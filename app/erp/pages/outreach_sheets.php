<?php
// Every quote sheet. Owner only: they hold artists' prices.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !erp_app()) { // the phone app's PIN: only from the ERP itself
    if (post('act') === 'pin') {
        $was = setting('app_pin') !== ''; $why = app_pin_save(post('pin', 10));
        if ($why === '') erp_log('app_pin_set');
        flash($why !== '' ? $why : ($was ? 'The PIN is changed. Every phone needs the new one.' : 'The phone app is on. Scan the code or open the link on your phone, then enter your PIN.'), $why !== '' ? 'err' : 'ok');
    }
    if (post('act') === 'pin_off') { set_setting('app_pin', ''); erp_log('app_off'); flash('The phone app is off.'); }
    redirect('outreach_sheets');
}
$rows = sheet_rows_all();
$groups = array_filter(['Your quote sheets' => array_filter($rows, function ($s) { return !$s['parent']; }), 'Made for clients' => array_filter($rows, function ($s) { return (bool)$s['parent']; })]);
if (erp_app()) {
    page_start('Quote sheets', 'outreach');
    echo app_hint() . head_row('CIRCULR', 'Quote sheets', btn(url('outreach_sheet', ['new' => 1]), '+ New') . btn(url('outreach_sheet', ['new' => 'file']), 'Upload'));
    if (!$rows) echo '<p class="card">No quote sheets yet. Tap Upload to bring one in, or New to type one.</p>';
    foreach ($groups as $name => $in) {
        echo (count($groups) > 1 ? '<h2 class="app-h">' . h($name) . '</h2>' : '') . '<div class="app-list">';
        foreach ($in as $s) echo '<a href="' . h(url('outreach_sheet', ['id' => $s['id']])) . '"><b>' . h($s['title']) . '</b><span>' . count($s['data']['rows']) . (count($s['data']['rows']) === 1 ? ' artist' : ' artists') . ' · Edited ' . h(nice_date(substr($s['updated_at'], 0, 10))) . ($s['token'] !== '' ? ' · Share link on' : '') . '</span></a>';
        echo '</div>';
    }
    page_end();
    return;
}
page_start('Quote Sheets', 'outreach');
echo '<link rel="stylesheet" href="/erp/assets/sheets.css?v=' . ERP_ASSET_VER . '">' . head_row('ARTISTS', 'Quote Sheets', btn(url('outreach_sheet', ['new' => 1]), '+ New quote sheet') . btn(url('outreach_sheet', ['new' => 'file']), 'Upload a quote sheet', true)) . pf_auto();
?>
<div class="qx"><section class="card flush"><?php if (!$rows): ?><p class="empty">No quote sheets yet. Click “Upload a quote sheet” to bring in the ones you have.</p><?php else: ?><table class="t neat qx-t"><thead><tr><th scope="col">Quote sheet</th><th scope="col" class="qx-d">Artists</th><th scope="col" class="qx-d">Last edited</th><th scope="col" class="qx-d">Share link</th><th scope="col"><span class="sr">Edit</span></th></tr></thead><tbody>
<?php foreach ($groups as $name => $in): if (count($groups) > 1) echo '<tr class="qx-g"><th colspan="5" scope="colgroup">' . h($name) . '</th></tr>';
foreach ($in as $s): $n = count($s['data']['rows']); $on = $s['token'] !== ''; $ed = h(nice_date(substr($s['updated_at'], 0, 10))); ?>
<tr><th scope="row"><a class="or-name sm" href="<?= h(url('outreach_sheet', ['id' => $s['id']])) ?>"><b><?= h($s['title']) ?></b><?php $sub = $s['sub'] !== '' ? $s['sub'] : ($n ? '' : 'Waiting for your prices'); if ($sub !== ''): ?><span title="<?= h($sub) ?>"><?= h($sub) ?></span><?php endif; ?></a><span class="qx-m"><?= $n . ($n === 1 ? ' artist' : ' artists') ?> · <?= $ed ?> · Share link <?= $on ? 'on' : 'off' ?></span></th><td class="qx-d"><?= $n ?></td><td class="qx-d nowrap"><?= $ed ?></td><td class="qx-d"><span class="qx-s<?= $on ? ' on' : '' ?>"><?= $on ? 'On' : 'Off' ?></span></td>
<td class="nowrap"><?php $up = !$n && !$s['parent']; ?><a class="btn sm" href="<?= h(url('outreach_sheet', $up ? ['new' => 'file', 'into' => $s['id']] : ['id' => $s['id'], 'edit' => 1])) ?>" aria-label="<?= h(($up ? 'Upload ' : 'Edit ') . $s['title']) ?>"><?= $up ? 'Upload' : 'Edit' ?></a></td></tr>
<?php endforeach; endforeach; ?></tbody></table><?php endif; ?></section>
<?= app_card() ?></div>
<script src="/erp/assets/qrcode.js?v=<?= ERP_ASSET_VER ?>"></script>
<?php
page_end(['profile.js']);
