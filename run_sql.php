<?php
require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$cfg = require __DIR__ . '/config/app.php';
$db  = $cfg['db'];

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password'], $db['options']);

// Run migration
$sql = file_get_contents(__DIR__ . '/database/migrations/002_accounting.sql');
try {
    $pdo->exec($sql);
    echo "Migration 002_accounting.sql ran successfully.\n";
} catch (Exception $e) {
    echo "Migration Error: " . $e->getMessage() . "\n";
}

// Add missing permissions
$missingPerms = [
    ['sales.refund', 'Process refunds'],
    ['sales.cancel', 'Cancel a completed sale'],
];
$permStmt = $pdo->prepare('INSERT IGNORE INTO permissions (name, description) VALUES (?, ?)');
foreach ($missingPerms as [$name, $desc]) {
    $permStmt->execute([$name, $desc]);
}
echo "Ensured refund/cancel permissions exist.\n";

// Grant to all roles
$roles = $pdo->query("SELECT id FROM roles")->fetchAll(PDO::FETCH_COLUMN);
$permIds = $pdo->query("SELECT id FROM permissions WHERE name IN ('sales.refund', 'sales.cancel')")->fetchAll(PDO::FETCH_COLUMN);

$rpStmt = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
foreach ($roles as $roleId) {
    foreach ($permIds as $permId) {
        $rpStmt->execute([(int)$roleId, (int)$permId]);
    }
}
echo "Granted refund/cancel permissions to all roles.\n";

// Seed accounts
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
    ['6000', 'Salaries Expense', 'expense'],
    ['6100', 'Rent Expense', 'expense'],
    ['6200', 'Utilities Expense', 'expense'],
];

foreach ($pharmacies as $p) {
    $pharmacyId = (int) $p['id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM accounts WHERE pharmacy_id = ?");
    $stmt->execute([$pharmacyId]);
    if ($stmt->fetchColumn() > 0) continue;
    
    $insertStmt = $pdo->prepare("INSERT INTO accounts (pharmacy_id, code, name, type) VALUES (?, ?, ?, ?)");
    foreach ($defaultAccounts as $acc) {
        $insertStmt->execute([$pharmacyId, $acc[0], $acc[1], $acc[2]]);
    }
    echo "Seeded accounts for pharmacy $pharmacyId.\n";
}

echo "Done.\n";
