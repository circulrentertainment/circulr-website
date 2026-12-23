<?php
// Daily copies of the ERP, and downloads for safe keeping. Owner only.
if (isset($_GET['get'])) {
    $list = backup_list();
    $f = null;
    foreach ($list as $b) if ($b['name'] === $_GET['get']) $f = $b;
    if ($_GET['get'] === 'all') {
        if ($why = backup_now(true)) { flash($why, 'err'); redirect('backups'); }
        set_setting('backup_got', date('Y-m-d H:i:s'));
        erp_log('backup_downloaded', 'Everything');
        backup_send_all(backup_list()[0]['path']);
    }
    if (!$f) { flash('That backup isn’t here any more.', 'warn'); redirect('backups'); }
    set_setting('backup_got', date('Y-m-d H:i:s'));
    erp_log('backup_downloaded', $f['name']);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="circulr-' . $f['name'] . '"');
    header('Content-Length: ' . $f['size']);
    readfile($f['path']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $why = backup_now(true);
    flash($why ?: 'Backup made. Download it and keep it on your own computer too.', $why ? 'err' : 'ok');
    redirect('backups');
}
$list = backup_list();
$size = function (int $n): string { return $n >= 1048576 ? round($n / 1048576, 1) . ' MB' : max(1, round($n / 1024)) . ' KB'; };
$papers = 0; $psize = 0;
foreach (BACKUP_FOLDERS as $d) foreach (glob(CIRCULR_PRIVATE . '/' . $d . '/*') ?: [] as $f) if (is_file($f)) { $papers++; $psize += (int)filesize($f); }
$got = setting('backup_got');
page_start('Backups', 'backups');
echo head_row('A SAFE COPY OF YOUR RECORDS', 'Backups', '<form method="post">' . csrf_field() . '<button class="btn" type="submit">Make a backup now</button></form>' . btn(url('backups', ['get' => 'all']), 'Download everything', true));
if (setting('backup_error') !== '') echo '<div class="flash err" role="alert">The last backup didn’t work: ' . h(setting('backup_error')) . '.</div>'; ?>
<div class="kpis"><div class="kpi dark"><div class="lab">Latest backup</div><div class="val"><?= $list ? h(date('j M, H:i', $list[0]['at'])) : 'None yet' ?></div><div class="sub"><?= $list ? 'Made every day by itself' : 'The first one is made today' ?></div></div>
<div class="kpi"><div class="lab">Last downloaded</div><div class="val"><?= $got !== '' ? h(date('j M', strtotime($got))) : 'Never' ?></div><div class="sub">Once every week or two is good</div></div>
<div class="kpi"><div class="lab">Uploaded papers</div><div class="val"><?= $papers ?></div><div class="sub"><?= $size($psize) ?>: bills, certificates, contracts</div></div></div>
<div class="grid-main"><section class="card flush"><div class="card-h"><h2>Kept on your hosting</h2><span class="muted small">Newest <?= BACKUP_KEEP ?></span></div><?php if (!$list): ?><p class="empty">None yet. Click “Make a backup now”.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Made</th><th scope="col">Size</th><th scope="col"><span class="sr">Download</span></th></tr></thead><tbody><?php foreach ($list as $b): ?><tr><td><?= h(date('j M Y, H:i', $b['at'])) ?></td><td><?= $size($b['size']) ?></td><td><a href="<?= h(url('backups', ['get' => $b['name']])) ?>">Download the records</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<aside class="card stack"><h2>Good to know</h2><p><b>Download everything</b> gives you all the records plus every paper you uploaded. Keep that one on your computer or your Drive.</p><p>The daily copies sit on the same hosting as the ERP. If the hosting itself fails they go with it, so download one now and then.</p><p>These files hold clients’ details and bank records. Keep them private.</p><p>Your host may keep its own copies as well: in cPanel, look for <b>JetBackup</b> or <b>Backup</b>.</p><p class="hint">To put a records file back: cPanel, phpMyAdmin, choose the ERP’s database, Import, choose the file. This replaces everything in the ERP with that day’s records, so make a fresh backup first.</p></aside></div>
<?php
page_end();
