<?php
/*
 * Backups. Once a day the whole database is copied to circulr-private/backups (the web can't reach it), started by
 * the first page anyone opens or by the Outreach script's check. The newest BACKUP_KEEP copies are kept.
 * "Everything" adds the uploaded papers. Passwords for the database and sign-in sessions are never in it.
 * Every night the owner's Google script collects a copy through api/backup.php (see "The nightly copy" below).
 */

const BACKUP_KEEP = 30;
const BACKUP_FOLDERS = ['invoice-files', 'gst-certs', 'contracts', 'tds', 'bin', 'artist-photos', 'artist-profiles'];

/** Newest first: [name, path, size, time]. */
function backup_list(): array
{
    $out = [];
    foreach (glob(doc_dir('backups') . '/erp-*.sql.gz') ?: [] as $f) $out[] = ['name' => basename($f), 'path' => $f, 'size' => (int)filesize($f), 'at' => (int)filemtime($f)];
    usort($out, function ($a, $b) { return strcmp($b['name'], $a['name']); });
    return $out;
}

/**
 * Writes one copy of every table. Returns its path. Throws if anything goes wrong, leaving no half-made file.
 * $leaving = the path for a copy that leaves the hosting (by email and Drive): nothing in it can be used to sign in.
 */
function backup_make(string $leaving = ''): string
{
    @set_time_limit(300);
    $path = $leaving ?: doc_dir('backups') . '/erp-' . date('Ymd-His') . '.sql.gz';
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
            if ($leaving && in_array($t, ['erp_owner', 'erp_login_attempts'], true)) { // the sign-in on the hosting it is put back on stays as it is
                $out("\n" . preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $make) . ";\n");
                continue;
            }
            $out("\nDROP TABLE IF EXISTS $T;\n$make;\n");
            // A page at a time, so a big table doesn't fill the memory
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $st = $pdo->query('SELECT * FROM ' . $T);
            $hide = [];
            if ($leaving) for ($i = 0; $i < $st->columnCount(); $i++) if ($st->getColumnMeta($i)['name'] === 'pass_hash') $hide[] = $i;
            $buf = '';
            while ($r = $st->fetch(PDO::FETCH_NUM)) {
                foreach ($hide as $i) $r[$i] = '';
                if ($leaving && $t === 'erp_bin') $r = preg_replace('/"pass_hash":"[^"]*"/', '"pass_hash":""', $r); // a deleted user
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
    if ($leaving) return $path;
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
    backup_tar($files, function (string $s) { echo $s; if (connection_aborted()) exit; });
    exit;
}

/** Packs files ([name inside => path]) as a .tar.gz, handing it over in pieces. */
function backup_tar(array $files, callable $out): void
{
    $z = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 4]);
    foreach ($files as $name => $path) {
        $size = (int)filesize($path);
        $in = @fopen($path, 'rb');
        $at = strlen($name) > 99 ? strpos($name, '/', strlen($name) - 100) : false; // a long path is kept in two parts
        if (!$in || (strlen($name) > 99 && ($at === false || $at > 154))) continue;
        $h = str_pad($at === false ? $name : substr($name, $at + 1), 100, "\0") . "0000600\0" . "0000000\0" . "0000000\0" . sprintf('%011o', $size) . "\0" . sprintf('%011o', filemtime($path)) . "\0" . '        ' . '0' . str_repeat("\0", 100) . "ustar\0" . '00' . str_repeat("\0", 80) . str_pad($at === false ? '' : substr($name, 0, $at), 167, "\0");
        $sum = array_sum(unpack('C*', $h));
        $h = substr_replace($h, sprintf('%06o', $sum) . "\0 ", 148, 8);
        $out(deflate_add($z, $h, ZLIB_NO_FLUSH));
        $left = $size;
        while ($left > 0) { // always exactly the size promised in the header
            $x = fread($in, min(262144, $left));
            if ($x === false || $x === '') $x = str_repeat("\0", min(262144, $left));
            $left -= strlen($x);
            $out(deflate_add($z, $x, ZLIB_NO_FLUSH));
        }
        fclose($in);
        if ($size % 512) $out(deflate_add($z, str_repeat("\0", 512 - $size % 512), ZLIB_NO_FLUSH));
    }
    $out(deflate_add($z, str_repeat("\0", 1024), ZLIB_FINISH));
}

/** A warning for the owner's dashboard, or ''. */
function backup_warning(): string
{
    if (erp_user()) return '';
    $ok = setting('backup_ok');
    $old = $ok === '' || strtotime($ok) < time() - 3 * 86400;
    $night = night_warning();
    if ($night !== '') return $night;
    if (setting('backup_error') !== '' && $old) return 'The daily backup isn’t working: ' . setting('backup_error') . '.';
    if (setting('night_ok') !== '') return ''; // a copy leaves the hosting every night
    $got = setting('backup_got');
    if ($ok !== '' && ($got === '' || strtotime($got) < time() - 14 * 86400)) return ($got === '' ? 'You haven’t downloaded a backup yet.' : 'Your last downloaded backup is from ' . nice_date(substr($got, 0, 10)) . '.') . ' Keep one on your own computer too.';
    return '';
}

// ---------- The nightly copy: collected by a Google script in the owner's account, which emails it and puts it in Drive ----------

const NIGHT_PART = 15728640;      // files are packed into parts of about this size, small enough to email and to fetch in one go
const NIGHT_BIGGEST = 41943040;   // Google can't fetch more than 50 MB at once
const NIGHT_WEB_MOST = 1073741824;

/** Splits files into parts. Returns [parts, names left out]. */
function night_parts(array $files, int $first = 0): array
{
    $parts = [[]];
    $size = $first;
    $out = [];
    foreach ($files as $name => $path) {
        $n = (int)@filesize($path);
        $at = strlen($name) > 99 ? strpos($name, '/', strlen($name) - 100) : 0;
        if ($n > NIGHT_BIGGEST || !is_readable($path) || $at === false || $at > 154) { $out[] = $name; continue; }
        if ($size > 0 && $size + $n > NIGHT_PART) { $parts[] = []; $size = 0; }
        $parts[count($parts) - 1][$name] = $path;
        $size += $n;
    }
    return [$parts, $out];
}

function night_erp_files(): array
{
    $files = [];
    foreach (BACKUP_FOLDERS as $d) foreach (glob(CIRCULR_PRIVATE . '/' . $d . '/*') ?: [] as $f) if (is_file($f)) $files[$d . '/' . basename($f)] = $f;
    if (is_file(CIRCULR_PRIVATE . '/signature.img')) $files['signature.img'] = CIRCULR_PRIVATE . '/signature.img';
    return $files;
}

/** Every file of the live website, and the ERP's own code. Not its private settings, which hold the database password. */
function night_web_files(): array
{
    $files = [];
    foreach (['website' => dirname(CIRCULR_APP) . '/public_html', 'erp-code' => CIRCULR_APP] as $as => $root) {
        if (!is_dir($root)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $f) {
            if (!$f->isFile() || $f->isLink() || $f->getFilename() === 'error_log' || strtolower($f->getExtension()) === 'log') continue;
            $files[$as . '/' . substr($f->getPathname(), strlen($root) + 1)] = $f->getPathname();
        }
    }
    ksort($files, SORT_STRING);
    return $files;
}

/** What there is to collect tonight. The website's mark changes only when a file on it does. */
function night_plan(): array
{
    @set_time_limit(120);
    [$erp, $out1] = night_parts(night_erp_files(), 2097152);
    $web = night_web_files();
    $total = array_sum(array_map(function ($p) { return (int)@filesize($p); }, $web));
    if (!$web) return ['erp' => count($erp), 'web' => 0, 'mark' => '', 'left_out' => array_slice($out1, 0, 20), 'why' => 'The website folder couldn’t be read.'];
    if ($total > NIGHT_WEB_MOST) return ['erp' => count($erp), 'web' => 0, 'mark' => '', 'left_out' => array_slice($out1, 0, 20), 'why' => 'The website folder is ' . round($total / 1073741824, 1) . ' GB, which is too big to copy every night.'];
    $m = hash_init('sha256');
    foreach ($web as $name => $path) hash_update($m, $name . "\0" . (string)@md5_file($path) . "\n");
    [$parts, $out2] = night_parts($web);
    return ['erp' => count($erp), 'web' => count($parts), 'mark' => hash_final($m), 'left_out' => array_slice(array_merge($out1, $out2), 0, 20), 'why' => ''];
}

/** Packs one part and sends it with its exact size, so the script can tell a cut-off download from a whole one. */
function night_send(string $what, int $n): void
{
    @set_time_limit(300);
    $dir = doc_dir('backups');
    $tmp = $dir . '/night-' . bin2hex(random_bytes(6));
    $made = [$tmp . '.tar.gz'];
    register_shutdown_function(function () use (&$made) { foreach ($made as $f) if (is_file($f)) @unlink($f); });
    if ($what === 'erp') {
        [$parts] = night_parts(night_erp_files(), 2097152);
        $files = $parts[$n - 1] ?? null;
        if ($files !== null && $n === 1) {
            $made[] = $tmp . '.sql.gz';
            $files = ['database/erp-' . date('Ymd-His') . '.sql.gz' => backup_make($tmp . '.sql.gz'), 'HOW-TO-RESTORE.txt' => $made[] = $tmp . '.txt'] + $files;
            file_put_contents($tmp . '.txt', NIGHT_README);
        }
    } else {
        [$parts] = night_parts(night_web_files());
        $files = $parts[$n - 1] ?? null;
    }
    if (!$files) json_out(['ok' => false, 'error' => 'There is no such part.'], 404);
    $f = fopen($made[0], 'wb');
    if (!$f) throw new RuntimeException('could not write to circulr-private/backups');
    backup_tar($files, function (string $s) use ($f) { if (fwrite($f, $s) !== strlen($s)) throw new RuntimeException('the disk may be full'); });
    fclose($f);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/gzip');
    header('X-Backup-Size: ' . filesize($made[0]));
    header('Content-Length: ' . filesize($made[0]));
    readfile($made[0]);
    exit;
}

const NIGHT_README = "CIRCULR ERP: PUTTING A BACKUP BACK\n\n1. database/erp-....sql.gz holds all the records. In cPanel open phpMyAdmin, choose the ERP's database, Import, and choose this file.\n   It replaces everything in the ERP with that day's records, so make a fresh backup first.\n2. The other folders are your uploaded papers. In cPanel's File Manager put them in circulr-private.\n\nYour sign-in is left out on purpose, so nobody can get into the ERP with this file. On the same hosting your own sign-in keeps working.\nOn new hosting you set it up again with the set-up code. Your team's passwords have to be set again under Users.\n\nKeep this file private: it holds clients' details and bank records.\n";

function night_on(): bool
{
    return setting('night_key') !== '';
}

/** A warning when the nightly copy was set up and has stopped, or ''. */
function night_warning(): string
{
    if (!night_on()) return '';
    $ok = setting('night_ok') ?: setting('night_made');
    if (strtotime($ok) > time() - 2 * 86400) return '';
    return 'The nightly backup hasn’t arrived since ' . nice_date(substr($ok, 0, 10)) . (setting('night_error') !== '' ? ': ' . setting('night_error') : '.') . ' Open Backups to see what to do.';
}
