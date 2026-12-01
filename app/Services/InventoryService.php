<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * InventoryService.
 *
 * Handles all stock mutations with concurrency safety.
 *
 * Key rules:
 *  - All deductions use SELECT ... FOR UPDATE to prevent race conditions.
 *  - Inventory quantity in all tables is ALWAYS in base units.
 *  - This service is called inside an existing transaction started by the caller.
 *  - FEFO (First Expired, First Out) batch selection is built in.
 */
final class InventoryService
{
    public function __construct(private Database $db) {}

    // -----------------------------------------------------------
    // Stock deduction (for sales)
    // -----------------------------------------------------------

    /**
     * Deduct stock for a single sale item.
     *
     * Caller must be inside a transaction and must pass the exact batch_id
     * (resolved by FEFO before the transaction). This method does the
     * locked deduction and records the movement.
     *
     * @throws \RuntimeException if stock is insufficient.
     */
    public function deduct(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $batchId,
        int $baseQty,
        int $saleId,
        int $userId,
    ): void {
        // Lock the inventory row for this transaction.
        $inv = $this->db->row(
            'SELECT id, quantity FROM inventory
             WHERE pharmacy_id = ? AND branch_id = ? AND batch_id = ?
             FOR UPDATE',
            [$pharmacyId, $branchId, $batchId]
        );

        if (!$inv || (int) $inv['quantity'] < $baseQty) {
            throw new \RuntimeException(
                "Insufficient stock for batch #{$batchId}. " .
                "Available: " . ($inv['quantity'] ?? 0) . ", required: {$baseQty}."
            );
        }

        $this->db->execute(
            'UPDATE inventory SET quantity = quantity - ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?',
            [$baseQty, $inv['id']]
        );

        $this->recordMovement(
            $pharmacyId, $branchId, $productId, $batchId,
            'sale', -$baseQty, 'sale', $saleId, $userId
        );
    }

    // -----------------------------------------------------------
    // Stock restoration (for returns)
    // -----------------------------------------------------------

    public function restore(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $batchId,
        int $baseQty,
        int $returnId,
        int $userId,
    ): void {
        // Upsert: the batch may have been fully depleted.
        $this->db->execute(
            'INSERT INTO inventory (pharmacy_id, branch_id, product_id, batch_id, quantity, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE 
                quantity = inventory.quantity + VALUES(quantity),
                updated_at = CURRENT_TIMESTAMP',
            [$pharmacyId, $branchId, $productId, $batchId, $baseQty]
        );

        $this->recordMovement(
            $pharmacyId, $branchId, $productId, $batchId,
            'return', $baseQty, 'return', $returnId, $userId
        );
    }

    // -----------------------------------------------------------
    // Stock addition (for purchases)
    // -----------------------------------------------------------

    public function add(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $batchId,
        int $baseQty,
        int $purchaseOrderId,
        int $userId,
    ): void {
        $this->db->execute(
            'INSERT INTO inventory (pharmacy_id, branch_id, product_id, batch_id, quantity, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE 
                quantity = inventory.quantity + VALUES(quantity),
                updated_at = CURRENT_TIMESTAMP',
            [$pharmacyId, $branchId, $productId, $batchId, $baseQty]
        );

        $this->recordMovement(
            $pharmacyId, $branchId, $productId, $batchId,
            'purchase', $baseQty, 'purchase_order', $purchaseOrderId, $userId
        );
    }

    // -----------------------------------------------------------
    // Manual adjustment
    // -----------------------------------------------------------

    /**
     * Adjust stock by a delta (positive or negative).
     * The caller is responsible for providing a valid, signed delta.
     */
    public function adjust(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $batchId,
        int $delta,
        string $reason,
        int $userId,
    ): void {
        $inv = $this->db->row(
            'SELECT id, quantity FROM inventory
             WHERE pharmacy_id = ? AND branch_id = ? AND batch_id = ?
             FOR UPDATE',
            [$pharmacyId, $branchId, $batchId]
        );

        $current = $inv ? (int) $inv['quantity'] : 0;

        if ($current + $delta < 0) {
            throw new \RuntimeException(
                "Adjustment would result in negative stock. Current: {$current}, delta: {$delta}."
            );
        }

        if ($inv) {
            $this->db->execute(
                'UPDATE inventory SET quantity = quantity + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$delta, $inv['id']]
            );
        } else {
            $this->db->execute(
                'INSERT INTO inventory (pharmacy_id, branch_id, product_id, batch_id, quantity, updated_at)
                 VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
                [$pharmacyId, $branchId, $productId, $batchId, $delta]
            );
        }

        $this->recordMovement(
            $pharmacyId, $branchId, $productId, $batchId,
            'adjustment', $delta, 'adjustment', null, $userId, $reason
        );
    }

    // -----------------------------------------------------------
    // Branch transfer
    // -----------------------------------------------------------

    public function transfer(
        int $pharmacyId,
        int $fromBranchId,
        int $toBranchId,
        int $productId,
        int $batchId,
        int $baseQty,
        int $userId,
    ): void {
        // Lock source inventory first.
        $source = $this->db->row(
            'SELECT id, quantity FROM inventory
             WHERE pharmacy_id = ? AND branch_id = ? AND batch_id = ?
             FOR UPDATE',
            [$pharmacyId, $fromBranchId, $batchId]
        );

        if (!$source || (int) $source['quantity'] < $baseQty) {
            throw new \RuntimeException(
                "Insufficient stock in source branch for transfer. " .
                "Available: " . ($source['quantity'] ?? 0) . ", requested: {$baseQty}."
            );
        }

        // Deduct from source.
        $this->db->execute(
            'UPDATE inventory SET quantity = quantity - ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$baseQty, $source['id']]
        );
        $this->recordMovement(
            $pharmacyId, $fromBranchId, $productId, $batchId,
            'transfer_out', -$baseQty, 'adjustment', null, $userId
        );

        // Add to destination (upsert).
        $this->db->execute(
            'INSERT INTO inventory (pharmacy_id, branch_id, product_id, batch_id, quantity, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE 
                quantity = inventory.quantity + VALUES(quantity),
                updated_at = CURRENT_TIMESTAMP',
            [$pharmacyId, $toBranchId, $productId, $batchId, $baseQty]
        );
        $this->recordMovement(
            $pharmacyId, $toBranchId, $productId, $batchId,
            'transfer_in', $baseQty, 'adjustment', null, $userId
        );
    }

    // -----------------------------------------------------------
    // FEFO batch selection
    // -----------------------------------------------------------

    /**
     * Select the best batch to sell from using FEFO.
     * Returns available batches ordered by expiry ASC.
     * Filters out expired and zero-stock batches.
     */
    public function getFefoBatches(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $neededBaseQty,
    ): array {
        return $this->db->rows(
            'SELECT b.id AS batch_id, b.batch_number, b.expiry_date,
                    b.purchase_price, i.quantity AS available_qty
             FROM inventory i
             JOIN batches b ON b.id = i.batch_id
             WHERE i.pharmacy_id = ?
               AND i.branch_id = ?
               AND i.product_id = ?
               AND i.quantity > 0
               AND b.expiry_date > CURRENT_DATE
             ORDER BY b.expiry_date ASC',
            [$pharmacyId, $branchId, $productId]
        );
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function recordMovement(
        int $pharmacyId,
        int $branchId,
        int $productId,
        int $batchId,
        string $type,
        int $quantity,
        ?string $refType,
        ?int $refId,
        int $userId,
        ?string $notes = null,
    ): void {
        $this->db->execute(
            'INSERT INTO inventory_movements
                (pharmacy_id, branch_id, product_id, batch_id, type, quantity,
                 reference_type, reference_id, user_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId, $branchId, $productId, $batchId,
                $type, $quantity, $refType, $refId, $userId, $notes,
            ]
        );
    }
}
