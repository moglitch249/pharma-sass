<?php

declare(strict_types=1);

/**
 * Migration runner.
 *
 * Usage: php database/migrate.php
 *
 * Applies all *.sql files in database/migrations/ that have not yet been
 * recorded in the migrations table, in alphabetical order.
 */

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$cfg = require __DIR__ . '/../config/app.php';
$db  = $cfg['db'];

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s',
    $db['host'],
    $db['port'],
    $db['name']
);

$db['options'][PDO::MYSQL_ATTR_MULTI_STATEMENTS] = true;
try {
    $pdo = new PDO($dsn, $db['user'], $db['password'], $db['options']);
} catch (PDOException $e) {
    exit('Database connection failed: ' . $e->getMessage() . PHP_EOL);
}

// Ensure the migrations tracking table exists.
$pdo->exec("
    CREATE TABLE IF NOT EXISTS migrations (
        version    VARCHAR(255) PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )
");

// Load already-applied versions.
$applied = $pdo->query("SELECT version FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
$applied = array_flip($applied);

$dir   = __DIR__ . '/migrations';
$files = glob($dir . '/*.sql');
sort($files);

$ran = 0;

foreach ($files as $file) {
    $version = basename($file);

    if (isset($applied[$version])) {
        echo "[skip] {$version}" . PHP_EOL;
        continue;
    }

    echo "[apply] {$version} ... ";

    $sql = file_get_contents($file);

    try {
        $pdo->beginTransaction();
        $pdo->exec($sql);
        $stmt = $pdo->prepare("INSERT INTO migrations (version) VALUES (?)");
        $stmt->execute([$version]);
        $pdo->commit();
        echo "OK" . PHP_EOL;
        $ran++;
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo "FAILED" . PHP_EOL;
        echo "Error: " . $e->getMessage() . PHP_EOL;
        exit(1);
    }
}

if ($ran === 0) {
    echo "Nothing to migrate." . PHP_EOL;
} else {
    echo PHP_EOL . "Migrated {$ran} file(s)." . PHP_EOL;
}
