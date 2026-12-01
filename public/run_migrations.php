<?php
/**
 * Migration & seeding script for accounting tables + permissions fix.
 * MySQL. Run from project root: php run_migrations.php
 */

// Detect if running from public/ or project root
$rootDir = file_exists(__DIR__ . '/vendor/autoload.php') ? __DIR__ : dirname(__DIR__);

require_once $rootDir . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($rootDir);
$dotenv->load();

$cfg = require $rootDir . '/config/app.php';
$db  = $cfg['db'];

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password'], $db['options']);

echo "Connected to MySQL.\n";

// 1. Run accounting migration
$migrationFile = $rootDir . '/database/migrations/002_accounting.sql';
if (file_exists($migrationFile)) {
    $sql = file_get_contents($migrationFile);
    try {
        $pdo->exec($sql);
        echo "Accounting tables created successfully.\n";
    } catch (Exception $e) {
        echo "Migration note: " . $e->getMessage() . "\n";
    }
} else {
    echo "Migration file not found at: $migrationFile\n";
}

// 2. Add missing permissions (sales.refund, sales.cancel)
$missingPerms = [
    ['sales.refund', 'Process refunds'],
    ['sales.cancel', 'Cancel a completed sale'],
];
$permStmt = $pdo->prepare('INSERT IGNORE INTO permissions (name, description) VALUES (?, ?)');
foreach ($missingPerms as [$name, $desc]) {
    $permStmt->execute([$name, $desc]);
}
echo "Ensured refund/cancel permissions exist.\n";

// 3. Grant sales.refund and sales.cancel to ALL existing roles
$roles = $pdo->query("SELECT id FROM roles")->fetchAll(PDO::FETCH_COLUMN);
$permIds = $pdo->query("SELECT id FROM permissions WHERE name IN ('sales.refund', 'sales.cancel')")->fetchAll(PDO::FETCH_COLUMN);

$rpStmt = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
foreach ($roles as $roleId) {
    foreach ($permIds as $permId) {
        $rpStmt->execute([(int)$roleId, (int)$permId]);
    }
}
echo "Granted refund/cancel permissions to all roles.\n";

// 4. Seed default chart of accounts
$pharmacies = $pdo->query("SELECT id FROM pharmacies")->fetchAll(PDO::FETCH_ASSOC);
$defaultAccounts = [
    ['1000', 'Cash in Hand', 'asset'],
    ['1010', 'Bank Account', 'asset'],
    ['1200', 'Accounts Receivable', 'asset'],
    ['1300', 'Inventory', 'asset'],
    ['2000', 'Accounts Payable', 'liability'],
    ['2100', 'VAT Payable', 'liability'],
    ['3000', 'Owner Equity', 'equity'],
    ['3100', 'Retained Earnings', 'equity'],
    ['4000', 'Sales Revenue', 'revenue'],
    ['4100', 'Service Revenue', 'revenue'],
    ['5000', 'Cost of Goods Sold', 'expense'],
    ['5100', 'Discounts Given', 'expense'],
    ['6000', 'Salaries Expense', 'expense'],
    ['6100', 'Rent Expense', 'expense'],
    ['6200', 'Utilities Expense', 'expense'],
];

foreach ($pharmacies as $p) {
    $pharmacyId = (int) $p['id'];
    
    $existing = $pdo->prepare("SELECT code FROM accounts WHERE pharmacy_id = ?");
    $existing->execute([$pharmacyId]);
    $existingCodes = $existing->fetchAll(PDO::FETCH_COLUMN);
    
    $insertStmt = $pdo->prepare("INSERT INTO accounts (pharmacy_id, code, name, type) VALUES (?, ?, ?, ?)");
    $added = 0;
    foreach ($defaultAccounts as $acc) {
        if (!in_array($acc[0], $existingCodes)) {
            $insertStmt->execute([$pharmacyId, $acc[0], $acc[1], $acc[2]]);
            $added++;
        }
    }
    if ($added > 0) {
        echo "Seeded $added new accounts for pharmacy $pharmacyId.\n";
    }
}

echo "\nAll done!\n";
