<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

define('ROOT_PATH', __DIR__);
require ROOT_PATH . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(ROOT_PATH);
$dotenv->load();
$dotenv->required(['APP_KEY','DB_HOST','DB_NAME','DB_USER','DB_PASSWORD'])->notEmpty();

$app = new \App\Core\App();
$db = \App\Core\Database::getInstance();

// List all pharmacies and products
echo "=== PHARMACIES ===\n";
$rows = $db->rows("SELECT id, name FROM pharmacies LIMIT 5");
print_r($rows);

echo "\n=== PRODUCTS ===\n";
$rows = $db->rows("SELECT id, pharmacy_id, name, barcode, is_active FROM products LIMIT 10");
print_r($rows);

echo "\n=== PRODUCTS with pharmacy_id=1 ===\n";
$rows = $db->rows("SELECT id, name, barcode, is_active FROM products WHERE pharmacy_id = 1");
print_r($rows);

echo "\n=== ALL PRODUCTS ===\n";
$rows = $db->rows("SELECT id, pharmacy_id, name, is_active FROM products");
print_r($rows);
