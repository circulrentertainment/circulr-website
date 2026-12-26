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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['act'] ?? '', ['night_key', 'night_off'], true)) {
    if ($_POST['act'] === 'night_key') {
        $k = 'cbk_' . bin2hex(random_bytes(24));
        set_setting('night_key', hash('sha256', $k));
        set_setting('night_made', date('Y-m-d H:i:s'));
        set_setting('night_seen', '');
        set_setting('night_error', '');
        erp_log('night_key', 'New backup key');
        $_SESSION['night_key'] = $k; // shown once
    } else {
        set_setting('night_key', '');
        erp_log('night_key', 'Nightly backup turned off');
        flash('The nightly copy is off. Copies already in your email and Drive are kept.');
    }
    redirect('backups');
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
$nk = $_SESSION['night_key'] ?? '';
unset($_SESSION['night_key']);
$nok = setting('night_ok');
page_start('Backups', 'backups');
echo head_row('A SAFE COPY OF YOUR RECORDS', 'Backups', '<form method="post">' . csrf_field() . '<button class="btn" type="submit">Make a backup now</button></form>' . btn(url('backups', ['get' => 'all']), 'Download everything', true));
if (setting('backup_error') !== '') echo '<div class="flash err" role="alert">The last backup didn’t work: ' . h(setting('backup_error')) . '.</div>'; ?>
<div class="kpis"><div class="kpi dark"><div class="lab">Latest backup</div><div class="val"><?= $list ? h(date('j M, H:i', $list[0]['at'])) : 'None yet' ?></div><div class="sub"><?= $list ? 'Made every day by itself' : 'The first one is made today' ?></div></div>
<div class="kpi"><div class="lab">Last downloaded</div><div class="val"><?= $got !== '' ? h(date('j M', strtotime($got))) : 'Never' ?></div><div class="sub"><?= $nok !== '' ? 'Your nightly copy is on' : 'Once every week or two is good' ?></div></div>
<div class="kpi"><div class="lab">Uploaded papers</div><div class="val"><?= $papers ?></div><div class="sub"><?= $size($psize) ?>: bills, certificates, contracts</div></div></div>
<?php if ($nk !== ''): ?><section class="card warn-card stack"><h2>Your backup key: copy it now</h2><p>This is shown <b>once</b>. In the backup script, paste it between the quotes on the <b>KEY</b> line near the top. Save, choose <b>setUp</b> and click <b>Run</b>.</p><code class="key"><?= h($nk) ?></code><p class="hint">Treat it like a password: it can fetch every record. Don’t send it to anyone or paste it into a chat.</p></section><?php endif; ?>
<section class="card stack" id="night"><h2>Every night at 11 pm</h2>
<?php if (!night_on()): ?><p>Your Google account can collect a copy every night, email it to you and keep it in your Google Drive. It isn’t set up yet.</p>
<?php else: ?><p><?= $nok !== '' ? 'Last copy: <b>' . h(date('j M Y, H:i', strtotime($nok))) . '</b>. ' . h(setting('night_last')) : (setting('night_seen') !== '' ? 'Connected. Waiting for the first copy.' : 'Waiting for the script to connect with the key.') ?></p>
<?php if (setting('night_error') !== ''): ?><p class="flash warn">Last time: <?= h(setting('night_error')) ?></p><?php elseif (night_warning() !== ''): ?><p class="flash warn"><?= h(night_warning()) ?> In the backup script, choose “setUp” and click Run.</p><?php endif; endif; ?>
<div class="inline-form"><form method="post"<?= night_on() ? ' data-confirm="Make a new key? The old one stops working at once, so you’ll need to paste the new one into the script."' : '' ?>><?= csrf_field() ?><input type="hidden" name="act" value="night_key"><button class="btn<?= night_on() ? '' : ' pri' ?>" type="submit"><?= night_on() ? 'Make a new key' : 'Make a backup key' ?></button></form>
<?php if (night_on()): ?><form method="post" data-confirm="Turn off the nightly copy? The key stops working at once."><?= csrf_field() ?><input type="hidden" name="act" value="night_off"><button class="btn" type="submit">Turn off</button></form><?php endif; ?></div></section>
<div class="grid-main"><section class="card flush"><div class="card-h"><h2>Kept on your hosting</h2><span class="muted small">Newest <?= BACKUP_KEEP ?></span></div><?php if (!$list): ?><p class="empty">None yet. Click “Make a backup now”.</p><?php else: ?><div class="tw"><table class="t neat"><thead><tr><th scope="col">Made</th><th scope="col">Size</th><th scope="col"><span class="sr">Download</span></th></tr></thead><tbody><?php foreach ($list as $b): ?><tr><td><?= h(date('j M Y, H:i', $b['at'])) ?></td><td><?= $size($b['size']) ?></td><td><a href="<?= h(url('backups', ['get' => $b['name']])) ?>">Download the records</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<aside class="card stack"><h2>Good to know</h2><p><b>Download everything</b> gives you all the records plus every paper you uploaded. Keep that one on your computer or your Drive.</p><p>The daily copies in this list sit on the same hosting as the ERP. If the hosting itself fails they go with it, so keep the nightly copy on, or download one now and then.</p><p>These files hold clients’ details and bank records. Keep them private.</p><p>Your host may keep its own copies as well: in cPanel, look for <b>JetBackup</b> or <b>Backup</b>.</p><p class="hint">To put a records file back: cPanel, phpMyAdmin, choose the ERP’s database, Import, choose the file. This replaces everything in the ERP with that day’s records, so make a fresh backup first.</p></aside></div>
<?php
page_end();
