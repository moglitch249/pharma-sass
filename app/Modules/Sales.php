<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\InventoryService;
use App\Services\POSService;

/**
 * Sales module.
 *
 * Delegates the create (checkout) logic entirely to POSService.
 * List, show, cancel, and refund live here since they are simpler.
 */
final class Sales
{
    private Database $db;
    private POSService $pos;
    private InventoryService $inventory;

    public function __construct()
    {
        $this->db        = Database::getInstance();
        $this->pos       = new POSService($this->db);
        $this->inventory = new InventoryService($this->db);
    }

    // -----------------------------------------------------------
    // POST /api/sales
    // -----------------------------------------------------------

    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $user       = Auth::user();

        $data = $request->only([
            'branch_id', 'customer_id', 'items', 'payments', 'loyalty_redeem', 'notes',
        ]);

        $errors = [];
        if (empty($data['branch_id'])) {
            $errors['branch_id'] = 'Branch is required.';
        }
        if (empty($data['items']) || !is_array($data['items'])) {
            $errors['items'] = 'At least one item is required.';
        }
        if (empty($data['payments']) || !is_array($data['payments'])) {
            $errors['payments'] = 'At least one payment entry is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // Validate branch belongs to this tenant.
        $branch = $this->db->row(
            'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
            [(int) $data['branch_id'], $pharmacyId]
        );
        if (!$branch) {
            Response::notFound('Branch not found.');
        }

        try {
            $sale = $this->pos->process(
                pharmacyId:    $pharmacyId,
                branchId:      (int) $data['branch_id'],
                userId:        (int) $user['id'],
                items:         $data['items'],
                customerId:    isset($data['customer_id']) ? (int) $data['customer_id'] : null,
                payments:      $data['payments'],
                loyaltyRedeem: (float) ($data['loyalty_redeem'] ?? 0),
                ip:            $request->ip,
                userAgent:     $request->userAgent,
            );
        } catch (\InvalidArgumentException $e) {
            Response::validationError(['items' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 409);
        }

        $full = $this->loadFullSale($sale['id'], $pharmacyId);
        Response::json($full, 201);
    }

    // -----------------------------------------------------------
    // GET /api/sales
    // -----------------------------------------------------------

    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['s.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($bid = (int) $request->query('branch_id', 0)) {
            $where[]             = 's.branch_id = :branch_id';
            $params['branch_id'] = $bid;
        }
        if ($cid = (int) $request->query('customer_id', 0)) {
            $where[]              = 's.customer_id = :customer_id';
            $params['customer_id'] = $cid;
        }
        if ($status = $request->query('status')) {
            $where[]           = 's.status = :status';
            $params['status']  = $status;
        }
        if ($q = trim($request->query('q') ?? '')) {
            $where[]     = '(s.invoice_number LIKE :q OR c.name LIKE :q)';
            $params['q'] = "%{$q}%";
        }
        if ($from = $request->query('from')) {
            $where[]        = 's.created_at >= :from';
            $params['from'] = $from;
        }
        if ($to = $request->query('to')) {
            $where[]      = 's.created_at <= :to';
            $params['to'] = $to;
        }

        $whereClause = implode(' AND ', $where);

        $total = (int) $this->db->value(
            "SELECT COUNT(*) FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE {$whereClause}",
            $params
        );

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT s.id, s.invoice_number, s.subtotal, s.discount_amount,
                    s.total, s.status, s.payment_status, s.created_at,
                    c.name AS customer_name, u.name AS cashier_name, br.name AS branch_name
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.user_id
             LEFT JOIN branches br ON br.id = s.branch_id
             WHERE {$whereClause}
             ORDER BY s.created_at DESC
             LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json([
            'data'  => $rows,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $perPage),
        ]);
    }

    // -----------------------------------------------------------
    // GET /api/sales/:id
    // -----------------------------------------------------------

    public function show(Request $request, array $params): void
    {
        $sale = $this->loadFullSale((int) $params['id'], Auth::pharmacyId());
        Response::json($sale);
    }

    // -----------------------------------------------------------
    // POST /api/sales/:id/cancel
    // -----------------------------------------------------------

    public function cancel(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $sale = $this->db->row(
            'SELECT * FROM sales WHERE id = ? AND pharmacy_id = ?',
            [(int) $params['id'], $pharmacyId]
        );

        if (!$sale) {
            Response::notFound('Sale not found.');
        }
        if ($sale['status'] !== 'completed') {
            Response::error('Only completed sales can be cancelled.', 409);
        }

        $this->db->transaction(function (Database $db) use ($sale, $pharmacyId, $userId, $request) {
            $db->execute(
                "UPDATE sales SET status = 'cancelled', payment_status = 'refunded' WHERE id = ?",
                [$sale['id']]
            );

            // Restore inventory for each item.
            $items = $db->rows(
                'SELECT * FROM sale_items WHERE sale_id = ? AND pharmacy_id = ?',
                [$sale['id'], $pharmacyId]
            );
            foreach ($items as $item) {
                $this->inventory->restore(
                    pharmacyId: $pharmacyId,
                    branchId:   (int) $sale['branch_id'],
                    productId:  (int) $item['product_id'],
                    batchId:    (int) $item['batch_id'],
                    baseQty:    (int) $item['base_quantity'],
                    returnId:   $sale['id'],
                    userId:     $userId,
                );
            }

            // Reverse customer spending if applicable.
            if ($sale['customer_id']) {
                $db->execute(
                    'UPDATE customers SET total_spending = GREATEST(0, total_spending - ?) WHERE id = ?',
                    [$sale['total'], $sale['customer_id']]
                );
                $db->execute(
                    'INSERT INTO customer_spending_ledger (pharmacy_id, customer_id, sale_id, amount, type)
                     VALUES (?, ?, ?, ?, ?)',
                    [$pharmacyId, $sale['customer_id'], $sale['id'], -$sale['total'], 'refund']
                );
            }

            /*
            $db->execute(
                'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$pharmacyId, $userId, 'sale.cancelled', 'sales', $sale['id'], $request->ip, $request->userAgent]
            );
            */
        });

        Response::json(['message' => 'Sale cancelled successfully.']);
    }

    // -----------------------------------------------------------
    // POST /api/sales/:id/refund
    // -----------------------------------------------------------

    public function refund(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $sale = $this->db->row(
            'SELECT * FROM sales WHERE id = ? AND pharmacy_id = ?',
            [(int) $params['id'], $pharmacyId]
        );

        if (!$sale) {
            Response::notFound('Sale not found.');
        }
        if (in_array($sale['status'], ['cancelled', 'fully_refunded'], true)) {
            Response::error('This sale has already been cancelled or fully refunded.', 409);
        }

        $data = $request->only(['items', 'reason']);

        if (empty($data['items']) || !is_array($data['items'])) {
            Response::validationError(['items' => 'Specify at least one item to refund.']);
        }

        $this->db->transaction(function (Database $db) use (
            $sale, $pharmacyId, $userId, $data, $request
        ) {
            $totalRefund = 0.0;
            $returnItems = [];

            foreach ($data['items'] as $ri) {
                $saleItemId = (int) ($ri['sale_item_id'] ?? 0);
                $qtyReturn  = (int) ($ri['quantity'] ?? 0);

                if ($qtyReturn <= 0) {
                    continue;
                }

                $saleItem = $db->row(
                    'SELECT * FROM sale_items WHERE id = ? AND sale_id = ? AND pharmacy_id = ?',
                    [$saleItemId, $sale['id'], $pharmacyId]
                );
                if (!$saleItem) {
                    throw new \InvalidArgumentException("Sale item #{$saleItemId} not found.");
                }

                // Check already-returned quantity.
                $alreadyReturned = (int) $db->value(
                    'SELECT COALESCE(SUM(ri.quantity), 0)
                     FROM return_items ri
                     JOIN returns r ON r.id = ri.return_id
                     WHERE ri.sale_item_id = ? AND r.pharmacy_id = ?',
                    [$saleItemId, $pharmacyId]
                );

                $maxReturnable = (int) $saleItem['quantity'] - $alreadyReturned;
                if ($qtyReturn > $maxReturnable) {
                    throw new \InvalidArgumentException(
                        "Cannot return {$qtyReturn} units. Max returnable: {$maxReturnable}."
                    );
                }

                $baseReturn  = (int) round($qtyReturn * ($saleItem['base_quantity'] / $saleItem['quantity']));
                $refundAmt   = round(($saleItem['subtotal'] / $saleItem['quantity']) * $qtyReturn, 4);
                $totalRefund += $refundAmt;

                $returnItems[] = [
                    'sale_item_id'  => $saleItemId,
                    'product_id'    => $saleItem['product_id'],
                    'batch_id'      => $saleItem['batch_id'],
                    'quantity'      => $qtyReturn,
                    'base_quantity' => $baseReturn,
                    'refund_amount' => $refundAmt,
                ];
            }

            if (empty($returnItems) || $totalRefund <= 0) {
                throw new \InvalidArgumentException('No valid items to refund.');
            }

            // Create return header.
            $returnId = $db->insert(
                'INSERT INTO returns (pharmacy_id, branch_id, sale_id, user_id, total_refund_amount, reason)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $pharmacyId, $sale['branch_id'], $sale['id'],
                    $userId, $totalRefund, $data['reason'] ?? null,
                ]
            );

            // Insert return items and restore inventory.
            foreach ($returnItems as $ri) {
                $db->execute(
                    'INSERT INTO return_items (pharmacy_id, return_id, sale_item_id, quantity, base_quantity, refund_amount)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $pharmacyId, $returnId,
                        $ri['sale_item_id'], $ri['quantity'],
                        $ri['base_quantity'], $ri['refund_amount'],
                    ]
                );

                $this->inventory->restore(
                    pharmacyId: $pharmacyId,
                    branchId:   (int) $sale['branch_id'],
                    productId:  (int) $ri['product_id'],
                    batchId:    (int) $ri['batch_id'],
                    baseQty:    $ri['base_quantity'],
                    returnId:   $returnId,
                    userId:     $userId,
                );
            }

            // Update sale status.
            $allItemsReturned = $this->checkFullyRefunded($db, $sale['id'], $pharmacyId);
            $newStatus = $allItemsReturned ? 'fully_refunded' : 'partially_refunded';

            $db->execute(
                'UPDATE sales SET status = ?, payment_status = ? WHERE id = ?',
                [$newStatus, $allItemsReturned ? 'refunded' : $sale['payment_status'], $sale['id']]
            );

            // Reverse customer spending.
            if ($sale['customer_id']) {
                $db->execute(
                    'UPDATE customers SET total_spending = GREATEST(0, total_spending - ?) WHERE id = ?',
                    [$totalRefund, $sale['customer_id']]
                );
                $db->execute(
                    'INSERT INTO customer_spending_ledger (pharmacy_id, customer_id, sale_id, amount, type)
                     VALUES (?, ?, ?, ?, ?)',
                    [$pharmacyId, $sale['customer_id'], $sale['id'], -$totalRefund, 'refund']
                );
            }

            // --- 19. Accounting Integration (Refund) ---
            try {
                if (class_exists('\\App\\Services\\AccountingService')) {
                    $accounting = new \App\Services\AccountingService($db);
                    $cashAccount = $accounting->getAccountByCode($pharmacyId, '1000');
                    $salesAccount = $accounting->getAccountByCode($pharmacyId, '4000');
                    
                    if ($cashAccount && $salesAccount && $totalRefund > 0) {
                        $accounting->postJournalEntry(
                            $pharmacyId,
                            $sale['invoice_number'] . '-REF',
                            'POS Refund',
                            date('Y-m-d'),
                            [
                                ['account_id' => $salesAccount['id'], 'debit' => $totalRefund, 'credit' => 0, 'description' => 'Sales Revenue Reversal'],
                                ['account_id' => $cashAccount['id'], 'debit' => 0, 'credit' => $totalRefund, 'description' => 'Cash Refund']
                            ],
                            $userId
                        );
                    }
                }
            } catch (\Exception $e) {
                // Silently ignore accounting errors to prevent refund disruption
            }

            /*
            $db->execute(
                'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$pharmacyId, $userId, 'sale.refunded', 'sales', $sale['id'], $request->ip, $request->userAgent]
            );
            */
        });

        Response::json(['message' => 'Refund processed successfully.']);
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function loadFullSale(int $id, int $pharmacyId): array
    {
        $sale = $this->db->row(
            'SELECT s.*, c.name AS customer_name, c.phone AS customer_phone,
                    u.name AS cashier_name, br.name AS branch_name
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.user_id
             LEFT JOIN branches br ON br.id = s.branch_id
             WHERE s.id = ? AND s.pharmacy_id = ?',
            [$id, $pharmacyId]
        );

        if (!$sale) {
            Response::notFound('Sale not found.');
        }

        $sale['items'] = $this->db->rows(
            'SELECT * FROM sale_items WHERE sale_id = ? AND pharmacy_id = ? ORDER BY id',
            [$id, $pharmacyId]
        );
        $sale['payments'] = $this->db->rows(
            'SELECT * FROM payments WHERE sale_id = ? AND pharmacy_id = ? ORDER BY id',
            [$id, $pharmacyId]
        );

        return $sale;
    }

    private function checkFullyRefunded(Database $db, int $saleId, int $pharmacyId): bool
    {
        // A sale is fully refunded when every item's original qty is fully returned.
        $result = $db->value(
            'SELECT COUNT(*) FROM sale_items si
             WHERE si.sale_id = ? AND si.pharmacy_id = ?
             AND si.quantity > COALESCE((
                 SELECT SUM(ri.quantity)
                 FROM return_items ri
                 JOIN returns r ON r.id = ri.return_id
                 WHERE ri.sale_item_id = si.id AND r.pharmacy_id = ?
             ), 0)',
            [$saleId, $pharmacyId, $pharmacyId]
        );
        return (int) $result === 0;
    }
}
