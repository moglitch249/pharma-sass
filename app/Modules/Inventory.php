<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\InventoryService;

/**
 * Inventory module.
 *
 * Exposes inventory state, batch management, adjustments, and transfers.
 * The heavy concurrency-safe mutations live in InventoryService.
 */
final class Inventory
{
    private Database $db;
    private InventoryService $inventoryService;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->inventoryService = new InventoryService($this->db);
    }

    // -----------------------------------------------------------
    // GET /api/inventory
    // -----------------------------------------------------------

    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $branchId   = (int) $request->query('branch_id', 0);
        $filter     = $request->query('filter', 'all'); // all | low | expired | expiring
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['i.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($branchId > 0) {
            $where[]            = 'i.branch_id = :branch_id';
            $params['branch_id'] = $branchId;
        }

        switch ($filter) {
            case 'expired':
                $where[] = 'b.expiry_date < CURRENT_DATE';
                break;
            case 'expiring':
                $days = (int) $request->query('days', 30);
                $where[] = "b.expiry_date BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL {$days} DAY";
                break;
            case 'low':
                $where[] = 'i.quantity > 0 AND i.quantity <= 10'; // configurable later
                break;
        }

        $whereClause = implode(' AND ', $where);

        $total = (int) $this->db->value(
            "SELECT COUNT(*) FROM inventory i JOIN batches b ON b.id = i.batch_id WHERE {$whereClause}",
            $params
        );

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT
                i.id,
                i.quantity,
                i.updated_at,
                b.id AS batch_id,
                b.batch_number,
                b.expiry_date,
                b.purchase_price,
                p.id AS product_id,
                p.name AS product_name,
                p.barcode,
                p.base_unit_name,
                br.name AS branch_name,
                s.name AS supplier_name
             FROM inventory i
             JOIN batches b ON b.id = i.batch_id
             JOIN products p ON p.id = i.product_id
             JOIN branches br ON br.id = i.branch_id
             LEFT JOIN suppliers s ON s.id = b.supplier_id
             WHERE {$whereClause}
             ORDER BY b.expiry_date ASC, p.name ASC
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
    // POST /api/inventory/adjust
    // -----------------------------------------------------------

    public function adjust(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $data = $request->body;

        $errors = [];
        if (empty($data['branch_id'])) {
            $errors['branch_id'] = 'Branch is required.';
        }
        if (empty($data['batch_number'])) {
            $errors['batch_number'] = 'Batch number is required.';
        }
        if (empty($data['quantity'])) {
            $errors['quantity'] = 'Quantity is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        $delta = (int) $data['quantity'];
        if (isset($data['type']) && $data['type'] === 'deduction') {
            $delta = -$delta;
        }

        if ($delta === 0) {
            Response::error('Delta cannot be zero.', 422);
        }

        // Validate branch belongs to this tenant.
        $branch = $this->db->row(
            'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
            [(int) $data['branch_id'], $pharmacyId]
        );
        if (!$branch) {
            Response::notFound('Branch not found.');
        }

        // Validate or create batch by batch_number and product_id
        $productId = (int) $data['product_id'];
        $batchNumber = trim((string) $data['batch_number']);
        
        $batch = $this->db->row(
            'SELECT id, product_id FROM batches WHERE product_id = ? AND batch_number = ? AND pharmacy_id = ?',
            [$productId, $batchNumber, $pharmacyId]
        );

        if (!$batch) {
            // Create a default batch if it doesn't exist
            $this->db->execute(
                'INSERT INTO batches (pharmacy_id, branch_id, product_id, batch_number, purchase_price, expiry_date) VALUES (?, ?, ?, ?, 0, DATE_ADD(CURRENT_DATE, INTERVAL 1 YEAR))',
                [$pharmacyId, (int) $data['branch_id'], $productId, $batchNumber]
            );
            $batch = $this->db->row(
                'SELECT id, product_id FROM batches WHERE product_id = ? AND batch_number = ? AND pharmacy_id = ?',
                [$productId, $batchNumber, $pharmacyId]
            );
        }



        try {
            $this->db->transaction(function () use (
                $pharmacyId, $data, $batch, $delta, $userId
            ) {
                $this->inventoryService->adjust(
                    pharmacyId: $pharmacyId,
                    branchId:   (int) $data['branch_id'],
                    productId:  (int) $batch['product_id'],
                    batchId:    (int) $batch['id'],
                    delta:      $delta,
                    reason:     $data['reason'] ?? null,
                    userId:     $userId,
                );
            });
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 409);
        }

        Response::json(['message' => 'Inventory adjusted successfully.']);
    }

    // -----------------------------------------------------------
    // POST /api/inventory/transfer
    // -----------------------------------------------------------

    public function transfer(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $data = $request->body;

        $errors = [];
        if (empty($data['from_branch_id'])) {
            $errors['from_branch_id'] = 'Source branch is required.';
        }
        if (empty($data['to_branch_id'])) {
            $errors['to_branch_id'] = 'Destination branch is required.';
        }
        if ((int) ($data['from_branch_id'] ?? 0) === (int) ($data['to_branch_id'] ?? 0)) {
            $errors['to_branch_id'] = 'Source and destination branches must differ.';
        }
        if (empty($data['batch_number'])) {
            $errors['batch_number'] = 'Batch number is required.';
        }
        if (empty($data['quantity']) || (int) $data['quantity'] <= 0) {
            $errors['quantity'] = 'Quantity must be greater than zero.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // Validate both branches belong to this tenant.
        foreach ([(int) $data['from_branch_id'], (int) $data['to_branch_id']] as $bid) {
            $b = $this->db->row(
                'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
                [$bid, $pharmacyId]
            );
            if (!$b) {
                Response::notFound("Branch #{$bid} not found.");
            }
        }

        $productId = (int) $data['product_id'];
        $batchNumber = trim((string) $data['batch_number']);
        
        $batch = $this->db->row(
            'SELECT id, product_id FROM batches WHERE product_id = ? AND batch_number = ? AND pharmacy_id = ?',
            [$productId, $batchNumber, $pharmacyId]
        );
        if (!$batch) {
            Response::notFound("Batch '{$batchNumber}' not found for this product.");
        }

        try {
            $this->db->transaction(function () use ($pharmacyId, $data, $batch, $userId) {
                $this->inventoryService->transfer(
                    pharmacyId:   $pharmacyId,
                    fromBranchId: (int) $data['from_branch_id'],
                    toBranchId:   (int) $data['to_branch_id'],
                    productId:    (int) $batch['product_id'],
                    batchId:      (int) $batch['id'],
                    baseQty:      (int) $data['quantity'],
                    userId:       $userId,
                );
            });
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 409);
        }

        Response::json(['message' => 'Transfer completed successfully.']);
    }
}
