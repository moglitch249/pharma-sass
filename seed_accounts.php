<?php
require_once __DIR__ . '/app/Core/App.php';
require_once __DIR__ . '/app/Core/Database.php';

use App\Core\Database;

$cfg = require __DIR__ . '/config/app.php';
Database::init($cfg['db']);
$db = Database::getInstance();

// Seed default chart of accounts for pharmacies that don't have accounts yet
$pharmacies = $db->query("SELECT id FROM pharmacies");

$defaultAccounts = [
    // Assets (1000 - 1999)
    ['1000', 'Cash in Hand', 'asset'],
    ['1010', 'Bank Account', 'asset'],
    ['1200', 'Accounts Receivable (Customers)', 'asset'],
    ['1300', 'Inventory', 'asset'],
    // Liabilities (2000 - 2999)
    ['2000', 'Accounts Payable (Suppliers)', 'liability'],
    ['2100', 'VAT Payable', 'liability'],
    // Equity (3000 - 3999)
    ['3000', 'Owner Equity', 'equity'],
    ['3100', 'Retained Earnings', 'equity'],
    // Revenue (4000 - 4999)
    ['4000', 'Sales Revenue', 'revenue'],
    // Expenses (5000 - 5999)
    ['5000', 'Cost of Goods Sold (COGS)', 'expense'],
    ['5100', 'Rent Expense', 'expense'],
    ['5200', 'Salaries Expense', 'expense'],
    ['5300', 'Utilities Expense', 'expense'],
    ['5400', 'General Expenses', 'expense']
];

$count = 0;
foreach ($pharmacies as $pharmacy) {
    $pharmaId = $pharmacy['id'];
    
    // Check if accounts exist
    $hasAccounts = $db->value("SELECT COUNT(*) FROM accounts WHERE pharmacy_id = ?", [$pharmaId]);
    if ($hasAccounts == 0) {
        foreach ($defaultAccounts as $acc) {
            $db->query(
                "INSERT INTO accounts (pharmacy_id, code, name, type) VALUES (?, ?, ?, ?)",
                [$pharmaId, $acc[0], $acc[1], $acc[2]]
            );
        }
        $count++;
    }
}

echo "Seeded accounts for $count pharmacies.\n";

