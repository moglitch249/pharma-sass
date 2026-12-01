<?php

declare(strict_types=1);

/**
 * Seed: System permissions and default plan definitions.
 *
 * Run once after migration: php database/seed.php
 *
 * Idempotent — safe to run multiple times.
 */

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$cfg = require __DIR__ . '/../config/app.php';
$db  = $cfg['db'];

$dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password'], $db['options']);

// -----------------------------------------------------------
// 1. Permissions
// -----------------------------------------------------------

$permissions = [
    // Products
    ['products.view',   'View products and catalog'],
    ['products.create', 'Create new products'],
    ['products.update', 'Edit existing products'],
    ['products.delete', 'Delete or deactivate products'],

    // Inventory
    ['inventory.view',     'View stock levels and movements'],
    ['inventory.adjust',   'Adjust stock quantities'],
    ['inventory.transfer', 'Transfer stock between branches'],

    // Sales
    ['sales.view',   'View sales and invoices'],
    ['sales.create', 'Create new sales (POS)'],
    ['sales.cancel', 'Cancel a completed sale'],
    ['sales.refund', 'Process refunds'],

    // Customers
    ['customers.view',   'View customer profiles'],
    ['customers.create', 'Create new customers'],
    ['customers.update', 'Edit customer information'],

    // Employees
    ['employees.view',   'View employee list'],
    ['employees.manage', 'Create, update, and deactivate employees'],

    // Reports
    ['reports.view',        'View standard reports and dashboard'],
    ['reports.view_profit', 'View profit, COGS, and financial reports'],

    // Settings
    ['settings.manage', 'Manage pharmacy settings, discounts, and loyalty'],
];

$stmt = $pdo->prepare(
    'INSERT INTO permissions (name, description) VALUES (?, ?) ON CONFLICT (name) DO NOTHING'
);

foreach ($permissions as [$name, $description]) {
    $stmt->execute([$name, $description]);
}

echo 'Seeded ' . count($permissions) . ' permissions.' . PHP_EOL;

// -----------------------------------------------------------
// 2. Subscription Plans
// -----------------------------------------------------------

$plans = [
    [
        'name'     => 'starter',
        'price'    => 99.0000,
        'features' => json_encode([
            'max_users'          => 3,
            'max_branches'       => 1,
            'api_access'         => false,
            'advanced_reports'   => false,
            'advanced_analytics' => false,
            'online_store'       => false,
        ]),
    ],
    [
        'name'     => 'professional',
        'price'    => 249.0000,
        'features' => json_encode([
            'max_users'          => 15,
            'max_branches'       => 3,
            'api_access'         => true,
            'advanced_reports'   => true,
            'advanced_analytics' => false,
            'online_store'       => false,
        ]),
    ],
    [
        'name'     => 'business',
        'price'    => 499.0000,
        'features' => json_encode([
            'max_users'          => -1, // unlimited
            'max_branches'       => -1,
            'api_access'         => true,
            'advanced_reports'   => true,
            'advanced_analytics' => true,
            'online_store'       => true,
        ]),
    ],
];

$planStmt = $pdo->prepare(
    'INSERT INTO subscription_plans (name, price, features)
     VALUES (:name, :price, :features)
     ON CONFLICT (name) DO UPDATE SET price = EXCLUDED.price, features = EXCLUDED.features'
);

foreach ($plans as $plan) {
    $planStmt->execute($plan);
}

echo 'Seeded ' . count($plans) . ' subscription plans.' . PHP_EOL;
echo PHP_EOL . 'Done.' . PHP_EOL;
