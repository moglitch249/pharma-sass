<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();
$cfg = require 'config/app.php';
$db = $cfg['db'];
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']);
$pdo = new PDO($dsn, $db['user'], $db['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pharmacyId = 17; // The pharmacy with data

echo "=== Test 1: Inventory index query (same as Modules/Inventory.php) ===\n";
try {
    $total = $pdo->prepare("SELECT COUNT(*) FROM inventory i JOIN batches b ON b.id = i.batch_id WHERE i.pharmacy_id = ?");
    $total->execute([$pharmacyId]);
    echo "Count: " . $total->fetchColumn() . "\n";

    $stmt = $pdo->prepare(
        "SELECT i.id, i.quantity, i.updated_at,
                b.id AS batch_id, b.batch_number, b.expiry_date, b.purchase_price,
                p.id AS product_id, p.name AS product_name, p.barcode, p.base_unit_name,
                br.name AS branch_name, s.name AS supplier_name
         FROM inventory i
         JOIN batches b ON b.id = i.batch_id
         JOIN products p ON p.id = i.product_id
         JOIN branches br ON br.id = i.branch_id
         LEFT JOIN suppliers s ON s.id = b.supplier_id
         WHERE i.pharmacy_id = ?
         ORDER BY b.expiry_date ASC, p.name ASC
         LIMIT 50 OFFSET 0"
    );
    $stmt->execute([$pharmacyId]);
    $rows = $stmt->fetchAll();
    echo "Rows: " . count($rows) . "\n";
    echo "OK!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}

echo "\n=== Test 2: Returns index query (same as Modules/Returns.php) ===\n";
try {
    $stmt = $pdo->prepare(
        "SELECT r.*, s.invoice_number, c.name AS customer_name, u.name AS returned_by_name
         FROM returns r
         JOIN sales s ON s.id = r.sale_id
         LEFT JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.pharmacy_id = ?
         ORDER BY r.created_at DESC
         LIMIT 50 OFFSET 0"
    );
    $stmt->execute([$pharmacyId]);
    $rows = $stmt->fetchAll();
    echo "Returns: " . count($rows) . "\n";

    if (count($rows) > 0) {
        echo "Fetching return items...\n";
        foreach ($rows as &$row) {
            $items = $pdo->prepare(
                "SELECT ri.*, p.name as product_name
                 FROM return_items ri
                 JOIN sale_items si ON si.id = ri.sale_item_id
                 JOIN products p ON p.id = si.product_id
                 WHERE ri.return_id = ?"
            );
            $items->execute([$row['id']]);
            $row['items'] = $items->fetchAll();
            echo "  Return #{$row['id']}: " . count($row['items']) . " items\n";
        }
    }
    echo "OK!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}

echo "\n=== Test 3: Reports/inventory query (same as inventory page uses) ===\n";
try {
    $stmt = $pdo->prepare(
        "SELECT p.id AS product_id, p.name AS product_name, p.barcode, p.base_unit_name,
                b.batch_number, b.expiry_date, b.purchase_price,
                i.quantity,
                i.quantity * COALESCE((
                    SELECT pu.price / pu.conversion_factor
                    FROM product_units pu
                    WHERE pu.product_id = p.id
                    ORDER BY pu.conversion_factor ASC LIMIT 1
                ), 0) AS stock_value,
                br.name AS branch_name,
                s.name AS supplier_name
         FROM inventory i
         JOIN batches b ON b.id = i.batch_id
         JOIN products p ON p.id = i.product_id
         JOIN branches br ON br.id = i.branch_id
         LEFT JOIN suppliers s ON s.id = b.supplier_id
         WHERE i.pharmacy_id = ?
         ORDER BY b.expiry_date ASC, p.name ASC"
    );
    $stmt->execute([$pharmacyId]);
    $rows = $stmt->fetchAll();
    echo "Rows: " . count($rows) . "\n";
    echo "OK!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== Test 4: Check Named Parameters (PDO emulation) ===\n";
try {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM inventory i JOIN batches b ON b.id = i.batch_id WHERE i.pharmacy_id = :pharmacy_id"
    );
    $stmt->execute(['pharmacy_id' => $pharmacyId]);
    echo "Named param count: " . $stmt->fetchColumn() . "\n";
    
    // Now test with limit/offset as named params
    $stmt = $pdo->prepare(
        "SELECT i.id FROM inventory i JOIN batches b ON b.id = i.batch_id WHERE i.pharmacy_id = :pharmacy_id LIMIT :limit OFFSET :offset"
    );
    $stmt->execute(['pharmacy_id' => $pharmacyId, 'limit' => 50, 'offset' => 0]);
    $rows = $stmt->fetchAll();
    echo "With LIMIT named params: " . count($rows) . " rows\n";
    echo "OK!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\nAll tests done.\n";
