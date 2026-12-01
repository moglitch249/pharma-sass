<?php
require 'vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();
$cfg = require 'config/app.php';
$db = \App\Core\Database::getInstance($cfg['db']);

$pharmacyId = 17;
try {
    $rows = $db->rows(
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
         WHERE i.pharmacy_id = :pharmacy_id
         ORDER BY b.expiry_date ASC, p.name ASC",
        ['pharmacy_id' => $pharmacyId]
    );
    echo "Rows: " . count($rows) . "\n";
    if (count($rows) > 0) {
        $productIds = array_unique(array_column($rows, 'product_id'));
        if (!empty($productIds)) {
            $inClause = implode(',', array_fill(0, count($productIds), '?'));
            $units = $db->rows(
                "SELECT * FROM product_units WHERE product_id IN ($inClause)",
                $productIds
            );
            echo "Units found: " . count($units) . "\n";
        }
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
