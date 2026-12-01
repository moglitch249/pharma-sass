<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\InventoryService;

/**
 * Suppliers module.
 *
 * Covers: supplier CRUD, supplier payments, purchase orders, and receiving.
 */
final class Suppliers
{
    private Database $db;
    private InventoryService $inventory;

    public function __construct()
    {
        $this->db        = Database::getInstance();
        $this->inventory = new InventoryService($this->db);
    }

    // -----------------------------------------------------------
    // GET /api/suppliers
    // -----------------------------------------------------------

    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $q          = trim((string) $request->query('q', ''));
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($q !== '') {
            $where[]    = '(name LIKE :q OR phone LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value("SELECT COUNT(*) FROM suppliers WHERE {$whereClause}", $params);

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT * FROM suppliers WHERE {$whereClause} ORDER BY name ASC LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json(['data' => $rows, 'total' => $total, 'page' => $page]);
    }

    // -----------------------------------------------------------
    // POST /api/suppliers
    // -----------------------------------------------------------

    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data = $request->only(['name', 'phone', 'email', 'address']);

        if (empty(trim($data['name'] ?? ''))) {
            Response::validationError(['name' => 'Supplier name is required.']);
        }

        $id = $this->db->insert(
            'INSERT INTO suppliers (pharmacy_id, name, phone, email, address) VALUES (?, ?, ?, ?, ?)',
            [$pharmacyId, trim($data['name']), $data['phone'] ?? null, $data['email'] ?? null, $data['address'] ?? null]
        );

        Response::json($this->db->row('SELECT * FROM suppliers WHERE id = ?', [$id]), 201);
    }

    // -----------------------------------------------------------
    // GET /api/suppliers/:id
    // -----------------------------------------------------------

    public function show(Request $request, array $params): void
    {
        $supplier = $this->findOrFail((int) $params['id']);

        $supplier['recent_orders'] = $this->db->rows(
            'SELECT id, status, total_amount, created_at FROM purchase_orders
             WHERE supplier_id = ? AND pharmacy_id = ?
             ORDER BY created_at DESC LIMIT 10',
            [$supplier['id'], Auth::pharmacyId()]
        );

        $supplier['recent_payments'] = $this->db->rows(
            'SELECT amount, method, paid_at FROM supplier_payments
             WHERE supplier_id = ? AND pharmacy_id = ?
             ORDER BY paid_at DESC LIMIT 10',
            [$supplier['id'], Auth::pharmacyId()]
        );

        Response::json($supplier);
    }

    // -----------------------------------------------------------
    // POST /api/suppliers/:id/pay
    // -----------------------------------------------------------

    public function payment(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $supplier   = $this->findOrFail((int) $params['id']);
        $userId     = Auth::user()['id'];
        $data       = $request->only(['amount', 'method', 'notes']);

        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            Response::validationError(['amount' => 'Payment amount must be greater than zero.']);
        }

        $this->db->transaction(function (Database $db) use ($pharmacyId, $supplier, $userId, $data, $amount) {
            $db->execute(
                'INSERT INTO supplier_payments (pharmacy_id, supplier_id, user_id, amount, method, notes)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$pharmacyId, $supplier['id'], $userId, $amount, $data['method'] ?? 'cash', $data['notes'] ?? null]
            );

            $db->execute(
                'UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?',
                [$amount, $supplier['id']]
            );
        });

        Response::json(['message' => 'Payment recorded.']);
    }

    // -----------------------------------------------------------
    // GET /api/purchase-orders
    // -----------------------------------------------------------

    public function orders(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['po.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($sid = (int) $request->query('supplier_id', 0)) {
            $where[]              = 'po.supplier_id = :supplier_id';
            $params['supplier_id'] = $sid;
        }
        if ($status = $request->query('status')) {
            $where[]          = 'po.status = :status';
            $params['status'] = $status;
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value(
            "SELECT COUNT(*) FROM purchase_orders po WHERE {$whereClause}", $params
        );

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT po.*, s.name AS supplier_name, br.name AS branch_name
             FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             LEFT JOIN branches br ON br.id = po.branch_id
             WHERE {$whereClause}
             ORDER BY po.created_at DESC
             LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json(['data' => $rows, 'total' => $total, 'page' => $page]);
    }

    // -----------------------------------------------------------
    // POST /api/purchase-orders
    // -----------------------------------------------------------

    public function createOrder(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];
        $data       = $request->only(['branch_id', 'supplier_id', 'items', 'notes']);

        $errors = [];
        if (empty($data['branch_id'])) {
            $errors['branch_id'] = 'Branch is required.';
        }
        if (empty($data['supplier_id'])) {
            $errors['supplier_id'] = 'Supplier is required.';
        }
        if (empty($data['items']) || !is_array($data['items'])) {
            $errors['items'] = 'At least one item is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // Validate branch & supplier belong to this tenant.
        $this->assertBranch((int) $data['branch_id'], $pharmacyId);
        $this->findOrFail((int) $data['supplier_id']);

        $orderId = $this->db->transaction(function (Database $db) use (
            $pharmacyId, $userId, $data
        ) {
            $totalAmount = 0.0;
            $resolvedItems = [];

            foreach ($data['items'] as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $unitId    = isset($item['unit_id']) ? (int) $item['unit_id'] : null;
                $qty       = (int) ($item['quantity'] ?? 0);
                $unitPrice = (float) ($item['unit_price'] ?? 0);

                if ($qty <= 0 || $unitPrice < 0) {
                    throw new \InvalidArgumentException('Invalid item quantity or price.');
                }

                // Validate product belongs to tenant.
                $product = $db->row(
                    'SELECT id FROM products WHERE id = ? AND pharmacy_id = ?',
                    [$productId, $pharmacyId]
                );
                if (!$product) {
                    throw new \InvalidArgumentException("Product #{$productId} not found.");
                }

                $conversionFactor = 1;
                if ($unitId !== null) {
                    $unit = $db->row(
                        'SELECT conversion_factor FROM product_units WHERE id = ? AND product_id = ?',
                        [$unitId, $productId]
                    );
                    if (!$unit) {
                        throw new \InvalidArgumentException("Unit #{$unitId} not found for product #{$productId}.");
                    }
                    $conversionFactor = (int) $unit['conversion_factor'];
                }

                $baseQty      = $qty * $conversionFactor;
                $subtotal     = round($unitPrice * $qty, 4);
                $totalAmount += $subtotal;

                $resolvedItems[] = [
                    'product_id'   => $productId,
                    'unit_id'      => $unitId,
                    'quantity'     => $qty,
                    'base_quantity' => $baseQty,
                    'unit_price'   => $unitPrice,
                    'subtotal'     => $subtotal,
                    // batch data for receiving
                    'batch_number' => $item['batch_number'] ?? null,
                    'expiry_date'  => $item['expiry_date'] ?? null,
                ];
            }

            $orderId = $db->insert(
                'INSERT INTO purchase_orders (pharmacy_id, branch_id, supplier_id, user_id, status, total_amount, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $pharmacyId, $data['branch_id'], $data['supplier_id'],
                    $userId, 'pending', $totalAmount, $data['notes'] ?? null,
                ]
            );

            foreach ($resolvedItems as $ri) {
                $db->execute(
                    'INSERT INTO purchase_items (pharmacy_id, purchase_order_id, product_id, unit_id, quantity, base_quantity, unit_price, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $pharmacyId, $orderId, $ri['product_id'], $ri['unit_id'],
                        $ri['quantity'], $ri['base_quantity'], $ri['unit_price'], $ri['subtotal'],
                    ]
                );
            }

            // Increase supplier balance.
            $db->execute(
                'UPDATE suppliers SET balance = balance + ? WHERE id = ?',
                [$totalAmount, $data['supplier_id']]
            );

            return $orderId;
        });

        Response::json($this->db->row('SELECT * FROM purchase_orders WHERE id = ?', [$orderId]), 201);
    }

    // -----------------------------------------------------------
    // PATCH /api/purchase-orders/:id  (receive)
    // -----------------------------------------------------------

    public function receiveOrder(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $order = $this->db->row(
            'SELECT * FROM purchase_orders WHERE id = ? AND pharmacy_id = ?',
            [(int) $params['id'], $pharmacyId]
        );
        if (!$order) {
            Response::notFound('Purchase order not found.');
        }
        if ($order['status'] === 'received') {
            Response::error('Order is already received.', 409);
        }
        if ($order['status'] === 'cancelled') {
            Response::error('Cannot receive a cancelled order.', 409);
        }

        $data  = $request->only(['items']); // items with batch_number + expiry_date
        $items = $this->db->rows(
            'SELECT pi.*, p.id AS prod_id FROM purchase_items pi
             JOIN products p ON p.id = pi.product_id
             WHERE pi.purchase_order_id = ? AND pi.pharmacy_id = ?',
            [$order['id'], $pharmacyId]
        );

        // Map incoming batch data by product_id.
        $batchData = [];
        foreach ($data['items'] ?? [] as $b) {
            $batchData[(int) $b['product_id']] = $b;
        }

        $this->db->transaction(function (Database $db) use (
            $order, $pharmacyId, $userId, $items, $batchData
        ) {
            foreach ($items as $item) {
                $bd = $batchData[$item['product_id']] ?? null;
                $batchNumber = $bd['batch_number'] ?? ('PO-' . $order['id']);
                $expiryDate  = $bd['expiry_date'] ?? date('Y-m-d', strtotime('+2 years'));

                // Create or find the batch.
                $batchId = $db->value(
                    'SELECT id FROM batches WHERE pharmacy_id = ? AND product_id = ? AND batch_number = ?',
                    [$pharmacyId, $item['product_id'], $batchNumber]
                );

                if (!$batchId) {
                    $batchId = $db->insert(
                        'INSERT INTO batches (pharmacy_id, branch_id, product_id, supplier_id, batch_number, purchase_price, expiry_date)
                         VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [
                            $pharmacyId, $order['branch_id'], $item['product_id'],
                            $order['supplier_id'], $batchNumber,
                            $item['unit_price'], $expiryDate,
                        ]
                    );
                }

                $this->inventory->add(
                    pharmacyId:      $pharmacyId,
                    branchId:        (int) $order['branch_id'],
                    productId:       (int) $item['product_id'],
                    batchId:         (int) $batchId,
                    baseQty:         (int) $item['base_quantity'],
                    purchaseOrderId: (int) $order['id'],
                    userId:          $userId,
                );
            }

            $db->execute(
                "UPDATE purchase_orders SET status = 'received' WHERE id = ?",
                [$order['id']]
            );
        });

        Response::json(['message' => 'Purchase order received and inventory updated.']);
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function findOrFail(int $id): array
    {
        $s = $this->db->row(
            'SELECT * FROM suppliers WHERE id = ? AND pharmacy_id = ?',
            [$id, Auth::pharmacyId()]
        );
        if (!$s) {
            Response::notFound('Supplier not found.');
        }
        return $s;
    }

    private function assertBranch(int $branchId, int $pharmacyId): void
    {
        $b = $this->db->row(
            'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
            [$branchId, $pharmacyId]
        );
        if (!$b) {
            Response::notFound('Branch not found.');
        }
    }
}
