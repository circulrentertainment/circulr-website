<?php
/*
 * Backups. Once a day the whole database is copied to circulr-private/backups (the web can't reach it), started by
 * the first page anyone opens or by the Outreach script's check. The newest BACKUP_KEEP copies are kept.
 * "Everything" adds the uploaded papers. Passwords for the database and sign-in sessions are never in it.
 */

const BACKUP_KEEP = 30;
const BACKUP_FOLDERS = ['invoice-files', 'gst-certs', 'contracts', 'tds', 'bin'];

/** Newest first: [name, path, size, time]. */
function backup_list(): array
{
    $out = [];
    foreach (glob(doc_dir('backups') . '/erp-*.sql.gz') ?: [] as $f) $out[] = ['name' => basename($f), 'path' => $f, 'size' => (int)filesize($f), 'at' => (int)filemtime($f)];
    usort($out, function ($a, $b) { return strcmp($b['name'], $a['name']); });
    return $out;
}

/** Writes one copy of every table. Returns its path. Throws if anything goes wrong, leaving no half-made file. */
function backup_make(): string
{
    @set_time_limit(300);
    $path = doc_dir('backups') . '/erp-' . date('Ymd-His') . '.sql.gz';
    $tmp = $path . '.part';
    $z = gzopen($tmp, 'wb6');
    if (!$z) throw new RuntimeException('could not write to circulr-private/backups');
    $out = function (string $s) use ($z) { if (gzwrite($z, $s) !== strlen($s)) throw new RuntimeException('the disk may be full'); };
    $pdo = db();
    try {
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $out("-- Circulr ERP backup, " . date('j F Y, H:i') . "\n-- To restore: phpMyAdmin, choose the database, Import, choose this file.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $T = '`' . str_replace('`', '``', $t) . '`';
            $make = $pdo->query('SHOW CREATE TABLE ' . $T)->fetch(PDO::FETCH_NUM)[1];
            $out("\nDROP TABLE IF EXISTS $T;\n$make;\n");
            // A page at a time, so a big table doesn't fill the memory
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $st = $pdo->query('SELECT * FROM ' . $T);
            $buf = '';
            while ($r = $st->fetch(PDO::FETCH_NUM)) {
                $v = '(' . implode(',', array_map(function ($x) use ($pdo) { return $x === null ? 'NULL' : (is_int($x) || is_float($x) ? (string)$x : $pdo->quote((string)$x)); }, $r)) . ')';
                if ($buf !== '' && strlen($buf) + strlen($v) > 400000) { $out($buf . ";\n"); $buf = ''; }
                $buf .= $buf === '' ? 'INSERT INTO ' . $T . ' VALUES ' . $v : ',' . $v;
            }
            $st->closeCursor();
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            if ($buf !== '') $out($buf . ";\n");
        }
        $out("\nSET FOREIGN_KEY_CHECKS = 1;\n-- End of backup\n");
        $pdo->exec('COMMIT');
        if (!gzclose($z)) throw new RuntimeException('the file could not be finished');
        $z = null;
        if (!rename($tmp, $path)) throw new RuntimeException('the file could not be named');
        @chmod($path, 0600);
    } catch (Throwable $e) {
        if ($z) @gzclose($z);
        @unlink($tmp);
        try { $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true); $pdo->exec('ROLLBACK'); } catch (Throwable $x) {}
        throw $e;
    }
    foreach (array_slice(backup_list(), BACKUP_KEEP) as $old) @unlink($old['path']);
    return $path;
}

/** Makes today's copy after the page has been sent, if it isn't there yet. Never stops the page. */
function backup_daily(): void
{
    try {
        $today = date('Y-m-d');
        $st = q("SELECT k, v FROM erp_settings WHERE k IN ('backup_ok', 'backup_try')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (substr($st['backup_ok'] ?? '', 0, 10) === $today) return;
        if (strtotime($st['backup_try'] ?? '2000-01-01') > time() - 3600) return; // after a failure, once an hour
        register_shutdown_function(function () {
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
            backup_now();
        });
    } catch (Throwable $e) {
        error_log('backup: ' . $e->getMessage());
    }
}

/** Makes a copy now. Returns '' or what went wrong. Two never run at once. */
function backup_now(bool $force = false): string
{
    try {
        if (!q("SELECT GET_LOCK('circulr_backup', 0)")->fetchColumn()) return 'A backup is already running. Try again in a minute.';
        $ok = (string)q("SELECT v FROM erp_settings WHERE k = 'backup_ok'")->fetchColumn();
        if (!$force && substr($ok, 0, 10) === date('Y-m-d')) { q("SELECT RELEASE_LOCK('circulr_backup')")->fetchColumn(); return ''; }
        set_setting('backup_try', date('Y-m-d H:i:s'));
        backup_make();
        set_setting('backup_ok', date('Y-m-d H:i:s'));
        set_setting('backup_error', '');
        $why = '';
    } catch (Throwable $e) {
        error_log('backup: ' . $e->getMessage());
        $why = 'The backup didn’t finish: ' . $e->getMessage() . '.';
        try { set_setting('backup_error', mb_substr($e->getMessage(), 0, 300)); } catch (Throwable $x) {}
    }
    try { q("SELECT RELEASE_LOCK('circulr_backup')")->fetchColumn(); } catch (Throwable $e) {}
    return $why;
}

/** Sends the newest copy and every uploaded paper as one .tar.gz, straight to the browser. */
function backup_send_all(string $sql): void
{
    $files = ['database/' . basename($sql) => $sql];
    foreach (BACKUP_FOLDERS as $d) foreach (glob(CIRCULR_PRIVATE . '/' . $d . '/*') ?: [] as $f) if (is_file($f)) $files[$d . '/' . basename($f)] = $f;
    if (is_file(CIRCULR_PRIVATE . '/signature.img')) $files['signature.img'] = CIRCULR_PRIVATE . '/signature.img';
    @set_time_limit(600);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="circulr-erp-everything-' . date('Y-m-d') . '.tar.gz"');
    $z = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 4]);
    foreach ($files as $name => $path) {
        $size = (int)filesize($path);
        $in = @fopen($path, 'rb');
        if (!$in || strlen($name) > 99) continue;
        $h = str_pad($name, 100, "\0") . "0000600\0" . "0000000\0" . "0000000\0" . sprintf('%011o', $size) . "\0" . sprintf('%011o', filemtime($path)) . "\0" . '        ' . '0' . str_repeat("\0", 100) . "ustar\0" . '00' . str_repeat("\0", 247);
        $sum = array_sum(unpack('C*', $h));
        $h = substr_replace($h, sprintf('%06o', $sum) . "\0 ", 148, 8);
        echo deflate_add($z, $h, ZLIB_NO_FLUSH);
        $left = $size;
        while ($left > 0) { // always exactly the size promised in the header
            $x = fread($in, min(262144, $left));
            if ($x === false || $x === '') $x = str_repeat("\0", min(262144, $left));
            $left -= strlen($x);
            echo deflate_add($z, $x, ZLIB_NO_FLUSH);
        }
        fclose($in);
        if ($size % 512) echo deflate_add($z, str_repeat("\0", 512 - $size % 512), ZLIB_NO_FLUSH);
        flush();
    }
    echo deflate_add($z, str_repeat("\0", 1024), ZLIB_FINISH);
    exit;
}

/** A warning for the owner's dashboard, or ''. */
function backup_warning(): string
{
    if (erp_user()) return '';
    $ok = setting('backup_ok');
    $old = $ok === '' || strtotime($ok) < time() - 3 * 86400;
    if (setting('backup_error') !== '' && $old) return 'The daily backup isn’t working: ' . setting('backup_error') . '.';
    $got = setting('backup_got');
    if ($ok !== '' && ($got === '' || strtotime($got) < time() - 14 * 86400)) return ($got === '' ? 'You haven’t downloaded a backup yet.' : 'Your last downloaded backup is from ' . nice_date(substr($got, 0, 10)) . '.') . ' Keep one on your own computer too.';
    return '';
}
