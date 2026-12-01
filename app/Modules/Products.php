<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Products module.
 *
 * Covers: catalog CRUD, category management, product units, barcode search.
 * All queries are tenant-scoped via pharmacy_id from Auth::pharmacyId().
 */
final class Products
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -----------------------------------------------------------
    // GET /api/products
    // -----------------------------------------------------------

    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $filters = $request->only(['category_id', 'is_prescription', 'is_active']);

        $where  = ['p.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if (isset($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (isset($filters['is_prescription'])) {
            $where[] = 'p.is_prescription = :is_prescription';
            $params['is_prescription'] = filter_var($filters['is_prescription'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('is_active', $filters)) {
            $where[] = 'p.is_active = :is_active';
            $params['is_active'] = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        }

        $whereClause = implode(' AND ', $where);

        $total = (int) $this->db->value(
            "SELECT COUNT(*) FROM products p WHERE {$whereClause}",
            $params
        );

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $products = $this->db->rows(
            "SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE {$whereClause}
             ORDER BY p.name ASC
             LIMIT :limit OFFSET :offset",
            $params
        );

        if (!empty($products)) {
            $productIds = array_column($products, 'id');
            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
            $units = $this->db->rows(
                "SELECT id, product_id, name, conversion_factor, price, barcode 
                 FROM product_units 
                 WHERE product_id IN ($placeholders)
                 ORDER BY conversion_factor ASC",
                $productIds
            );

            $unitsByProduct = [];
            foreach ($units as $unit) {
                $unit['conversion_factor'] = (float) $unit['conversion_factor'];
                $unit['price'] = (float) $unit['price'];
                $unitsByProduct[$unit['product_id']][] = $unit;
            }

            foreach ($products as &$product) {
                $product['units'] = $unitsByProduct[$product['id']] ?? [];
            }
        }

        Response::json([
            'data'  => $products,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $perPage),
        ]);
    }

    // -----------------------------------------------------------
    // GET /api/products/search  (POS fast-lookup)
    // -----------------------------------------------------------

    public function search(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $q          = trim((string) $request->query('q', ''));
        $branchId   = (int) $request->query('branch_id', 0);

        // Strip leading zero for GTIN-14 if it's 14 digits, to match EAN-13
        if (strlen($q) === 14 && str_starts_with($q, '0') && ctype_digit($q)) {
            $q = substr($q, 1);
        }

        if (mb_strlen($q) < 1) {
            Response::json([]);
        }

        // Support barcode exact match (scanner input) or fuzzy name search.
        // Single query handles both cases. ILIKE is case-insensitive in PostgreSQL.
        $likeQ = '%' . $q . '%';

        $rows = $this->db->rows(
            "SELECT
                p.id,
                p.name,
                p.scientific_name,
                p.barcode,
                p.base_unit_name,
                p.is_prescription,
                pu.id as unit_id,
                pu.name as unit_name,
                pu.conversion_factor as unit_cf,
                pu.price as unit_price,
                pu.barcode as unit_barcode,
                COALESCE(
                    (SELECT SUM(i.quantity)
                     FROM inventory i
                     JOIN batches b ON b.id = i.batch_id
                     WHERE i.product_id = p.id
                       AND i.pharmacy_id = p.pharmacy_id
                       AND (:branch_id1 = 0 OR i.branch_id = :branch_id2)
                       AND b.expiry_date > CURRENT_DATE),
                    0
                ) AS stock_base_units
             FROM products p
             LEFT JOIN product_units pu ON pu.product_id = p.id
             WHERE p.pharmacy_id = :pharmacy_id
               AND p.is_active = TRUE
               AND (
                   p.barcode = :exact1
                   OR p.name LIKE :q1
                   OR p.scientific_name LIKE :q2
                   OR p.sku = :exact2
                   OR pu.barcode = :exact3
               )
             ORDER BY p.id",
            [
                'pharmacy_id' => $pharmacyId,
                'branch_id1'  => $branchId,
                'branch_id2'  => $branchId,
                'exact1'      => $q,
                'exact2'      => $q,
                'exact3'      => $q,
                'q1'          => $likeQ,
                'q2'          => $likeQ,
            ]
        );

        $products = [];
        foreach ($rows as $row) {
            $pid = $row['id'];
            if (!isset($products[$pid])) {
                $products[$pid] = [
                    'id'               => $row['id'],
                    'name'             => $row['name'],
                    'scientific_name'  => $row['scientific_name'],
                    'barcode'          => $row['barcode'],
                    'base_unit_name'   => $row['base_unit_name'],
                    'is_prescription'  => (bool)$row['is_prescription'],
                    'stock_base_units' => $row['stock_base_units'],
                    'units'            => []
                ];
            }
            if (!empty($row['unit_id'])) {
                $products[$pid]['units'][] = [
                    'id'                => $row['unit_id'],
                    'name'              => $row['unit_name'],
                    'conversion_factor' => $row['unit_cf'],
                    'price'             => $row['unit_price'],
                    'barcode'           => $row['unit_barcode']
                ];
            }
        }

        // Fetch active batches for these products
        if (!empty($products)) {
            $productIds = array_keys($products);
            $inClause = implode(',', array_fill(0, count($productIds), '?'));
            
            // Build params: pharmacyId, then productIds. 
            // NOTE: array_values is important for sequential binding.
            $batchParams = array_values($productIds);
            array_unshift($batchParams, $pharmacyId);
            
            $branchCondition = '';
            if ($branchId > 0) {
                $branchCondition = ' AND i.branch_id = ?';
                $batchParams[] = $branchId;
            }

            $batchesRows = $this->db->rows(
                "SELECT b.id, b.product_id, b.batch_number, b.expiry_date, SUM(i.quantity) as quantity
                 FROM inventory i
                 JOIN batches b ON b.id = i.batch_id
                 WHERE i.pharmacy_id = ? AND i.product_id IN ($inClause) AND i.quantity > 0 {$branchCondition}
                 GROUP BY b.id, b.product_id, b.batch_number, b.expiry_date
                 ORDER BY b.expiry_date ASC",
                $batchParams
            );

            foreach ($batchesRows as $batch) {
                $pid = $batch['product_id'];
                if (isset($products[$pid])) {
                    if (!isset($products[$pid]['batches'])) {
                        $products[$pid]['batches'] = [];
                    }
                    $products[$pid]['batches'][] = [
                        'id' => $batch['id'],
                        'batch_number' => $batch['batch_number'],
                        'expiry_date' => $batch['expiry_date'],
                        'quantity' => (int) $batch['quantity']
                    ];
                }
            }
        }

        // Limit to 20 products
        $products = array_values($products);
        $products = array_slice($products, 0, 20);

        Response::json($products);
    }

    // -----------------------------------------------------------
    // GET /api/products/:id
    // -----------------------------------------------------------

    public function show(Request $request, array $params): void
    {
        $product = $this->findOrFail((int) $params['id']);

        $units = $this->db->rows(
            'SELECT * FROM product_units WHERE product_id = ? ORDER BY conversion_factor ASC',
            [$product['id']]
        );

        Response::json(array_merge($product, ['units' => $units]));
    }

    // -----------------------------------------------------------
    // POST /api/products
    // -----------------------------------------------------------

    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data = $request->only([
            'name', 'scientific_name', 'barcode', 'sku', 'manufacturer',
            'active_ingredient', 'description', 'category',
            'is_prescription', 'base_unit_name',
        ]);

        $errors = $this->validate($data);
        if ($errors) {
            Response::validationError($errors);
        }

        // Prevent duplicate barcode within the tenant.
        if (!empty($data['barcode'])) {
            $exists = $this->db->value(
                'SELECT id FROM products WHERE pharmacy_id = ? AND barcode = ?',
                [$pharmacyId, $data['barcode']]
            );
            if ($exists) {
                Response::validationError(['barcode' => 'A product with this barcode already exists.']);
            }
        }

        $categoryId = null;
        if (!empty($data['category'])) {
            $catName = trim((string)$data['category']);
            $categoryId = $this->db->value('SELECT id FROM categories WHERE name = ? AND pharmacy_id = ?', [$catName, $pharmacyId]);
            if (!$categoryId) {
                $categoryId = $this->db->insert('INSERT INTO categories (pharmacy_id, name) VALUES (?, ?)', [$pharmacyId, $catName]);
            }
        }

        $this->db->transaction(function () use ($pharmacyId, $data, $request, &$id, &$product, $categoryId) {
            $id = $this->db->insert(
                'INSERT INTO products
                    (pharmacy_id, name, scientific_name, barcode, sku, manufacturer,
                     active_ingredient, description, category_id, is_prescription, base_unit_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $pharmacyId,
                    trim($data['name']),
                    $data['scientific_name'] ?? null,
                    $data['barcode'] ?? null,
                    $data['sku'] ?? null,
                    $data['manufacturer'] ?? null,
                    $data['active_ingredient'] ?? null,
                    $data['description'] ?? null,
                    $categoryId,
                    filter_var($data['is_prescription'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    trim($data['base_unit_name']),
                ]
            );

            // Handle product units
            $units = $request->body['units'] ?? [];
            if (!empty($units) && is_array($units)) {
                foreach ($units as $unit) {
                    if (empty(trim($unit['name']))) continue;
                    $this->db->execute(
                        'INSERT INTO product_units (pharmacy_id, product_id, name, conversion_factor, price) VALUES (?, ?, ?, ?, ?)',
                        [$pharmacyId, $id, trim($unit['name']), (float)($unit['conversion_factor'] ?? 1), (float)($unit['price'] ?? 0)]
                    );
                }
            }

            $this->auditCreate($pharmacyId, $id, $data, $request);
        });

        $product = $this->findOrFail($id);
        Response::json($product, 201);
    }

    // -----------------------------------------------------------
    // PATCH /api/products/:id
    // -----------------------------------------------------------

    public function update(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $product    = $this->findOrFail((int) $params['id']);

        $data = $request->only([
            'name', 'scientific_name', 'barcode', 'sku', 'manufacturer',
            'active_ingredient', 'description', 'category',
            'is_prescription', 'is_active', 'base_unit_name',
        ]);

        if (empty($data)) {
            Response::error('No fields to update.', 422);
        }

        // Barcode uniqueness check (exclude self).
        if (!empty($data['barcode']) && $data['barcode'] !== $product['barcode']) {
            $exists = $this->db->value(
                'SELECT id FROM products WHERE pharmacy_id = ? AND barcode = ? AND id != ?',
                [$pharmacyId, $data['barcode'], $product['id']]
            );
            if ($exists) {
                Response::validationError(['barcode' => 'A product with this barcode already exists.']);
            }
        }

        if (array_key_exists('category', $data)) {
            $catName = trim((string)$data['category']);
            if ($catName === '') {
                $data['category_id'] = null;
            } else {
                $categoryId = $this->db->value('SELECT id FROM categories WHERE name = ? AND pharmacy_id = ?', [$catName, $pharmacyId]);
                if (!$categoryId) {
                    $categoryId = $this->db->insert('INSERT INTO categories (pharmacy_id, name) VALUES (?, ?)', [$pharmacyId, $catName]);
                }
                $data['category_id'] = $categoryId;
            }
            unset($data['category']);
        }

        // Build SET clause dynamically from only the provided fields.
        $setClauses = [];
        $setParams  = [];
        $allowed    = [
            'name', 'scientific_name', 'barcode', 'sku', 'manufacturer',
            'active_ingredient', 'description', 'category_id',
            'is_prescription', 'is_active', 'base_unit_name',
        ];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $setClauses[] = "{$field} = ?";
                $setParams[]  = $data[$field];
            }
        }

        $setParams[] = $product['id'];
        $setParams[] = $pharmacyId;

        $this->db->transaction(function () use ($pharmacyId, $product, $setClauses, $setParams, $data, $request) {
            if (!empty($setClauses)) {
                $this->db->execute(
                    'UPDATE products SET ' . implode(', ', $setClauses) .
                    ' WHERE id = ? AND pharmacy_id = ?',
                    $setParams
                );
            }

            $units = $request->body['units'] ?? null;
            if (is_array($units)) {
                $this->db->execute('DELETE FROM product_units WHERE product_id = ?', [$product['id']]);
                foreach ($units as $unit) {
                    if (empty(trim($unit['name']))) continue;
                    $this->db->execute(
                        'INSERT INTO product_units (pharmacy_id, product_id, name, conversion_factor, price) VALUES (?, ?, ?, ?, ?)',
                        [$pharmacyId, $product['id'], trim($unit['name']), (float)($unit['conversion_factor'] ?? 1), (float)($unit['price'] ?? 0)]
                    );
                }
            }

            $this->auditUpdate($pharmacyId, $product, $data, $request);
        });

        Response::json($this->findOrFail($product['id']));
    }

    // -----------------------------------------------------------
    // DELETE /api/products/:id  (soft delete via is_active)
    // -----------------------------------------------------------

    public function delete(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $product    = $this->findOrFail((int) $params['id']);

        // Prevent deleting if there is active stock.
        $stock = $this->db->value(
            'SELECT COALESCE(SUM(quantity), 0) FROM inventory WHERE product_id = ? AND pharmacy_id = ?',
            [$product['id'], $pharmacyId]
        );

        if ((int) $stock > 0) {
            Response::error('Cannot deactivate a product with existing stock. Adjust inventory first.', 409);
        }

        $this->db->execute(
            'UPDATE products SET is_active = FALSE WHERE id = ? AND pharmacy_id = ?',
            [$product['id'], $pharmacyId]
        );

        $this->auditAction($pharmacyId, 'product.deactivated', $product['id'], $request);

        Response::json(null, 200);
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    /**
     * Find a product that belongs to the current tenant or abort with 404.
     */
    private function findOrFail(int $id): array
    {
        $product = $this->db->row(
            'SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.pharmacy_id = ?',
            [$id, Auth::pharmacyId()]
        );

        if (!$product) {
            Response::notFound('Product not found.');
        }

        $units = $this->db->rows(
            'SELECT id, name, conversion_factor, price, barcode 
             FROM product_units 
             WHERE product_id = ?
             ORDER BY conversion_factor ASC',
            [$product['id']]
        );

        foreach ($units as &$unit) {
            $unit['conversion_factor'] = (float) $unit['conversion_factor'];
            $unit['price'] = (float) $unit['price'];
        }

        $product['units'] = $units;

        return $product;
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Product name is required.';
        }
        if (empty(trim($data['base_unit_name'] ?? ''))) {
            $errors['base_unit_name'] = 'Base unit is required (e.g., Tablet, ml).';
        }
        return $errors;
    }

    private function auditCreate(int $pharmacyId, int $resourceId, array $data, Request $request): void
    {
        return;
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                Auth::user()['id'],
                'product.created',
                'products',
                $resourceId,
                json_encode($data),
                $request->ip,
                $request->userAgent,
            ]
        );
    }

    private function auditUpdate(int $pharmacyId, array $old, array $new, Request $request): void
    {
        return;
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                Auth::user()['id'],
                'product.updated',
                'products',
                $old['id'],
                json_encode($old),
                json_encode($new),
                $request->ip,
                $request->userAgent,
            ]
        );
    }

    private function auditAction(int $pharmacyId, string $action, int $resourceId, Request $request): void
    {
        return;
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                Auth::user()['id'],
                $action,
                'products',
                $resourceId,
                $request->ip,
                $request->userAgent,
            ]
        );
    }
}
