<?php
declare(strict_types=1);

/** Returns a PDO connection, or null while the database isn't set up yet. */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) return $pdo;
    $pdo = null;
    $c = config('db');
    if (!is_array($c) || empty($c['name']) || empty($c['user'])) return null;
    try {
        $pdo = new PDO(
            'mysql:host=' . ($c['host'] ?: 'localhost') . ';dbname=' . $c['name'] . ';charset=utf8mb4',
            $c['user'],
            (string)($c['pass'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+05:30'");
        migrate($pdo);
    } catch (Throwable $e) {
        error_log('db: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}

/** Runs each file in app/migrations once, in name order. */
function migrate(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(CIRCULR_APP . '/migrations/*.sql') ?: [];
    sort($files);
    foreach ($files as $f) {
        $name = basename($f);
        if (in_array($name, $done, true)) continue;
        foreach (array_filter(array_map('trim', explode(';', (string)file_get_contents($f)))) as $sql) {
            $pdo->exec($sql);
        }
        $pdo->prepare('INSERT INTO migrations (name, ran_at) VALUES (?, NOW())')->execute([$name]);
    }
}
