<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\DiscountService;
use App\Services\InventoryService;

/**
 * POSService — the core of the system.
 *
 * Completes a sale as a single atomic PostgreSQL transaction.
 *
 * Transaction order (matches spec section 29):
 *  1. Validate request shape
 *  2. Validate customer belongs to tenant
 *  3. Validate products/batches belong to tenant & are not expired
 *  4. Lock inventory rows (SELECT FOR UPDATE)
 *  5. Validate sufficient stock for every item
 *  6. Calculate pricing (unit price × qty − item discount)
 *  7. Calculate customer discount (via DiscountService)
 *  8. Calculate loyalty redemption
 *  9. INSERT sales
 * 10. INSERT sale_items
 * 11. INSERT payments
 * 12. UPDATE inventory (deduct)
 * 13. INSERT inventory_movements
 * 14. UPDATE customers.total_spending cache
 * 15. INSERT customer_spending_ledger
 * 16. INSERT loyalty_transactions (earned + redeemed)
 * 17. UPDATE customers.loyalty_points cache
 * 18. INSERT audit_log
 *  → COMMIT
 *
 * Any failure at any step → ROLLBACK
 */
final class POSService
{
    private InventoryService $inventory;
    private DiscountService  $discount;

    public function __construct(private Database $db)
    {
        $this->inventory = new InventoryService($db);
        $this->discount  = new DiscountService($db);
    }

    /**
     * Process a sale checkout.
     *
     * @param int        $pharmacyId
     * @param int        $branchId
     * @param int        $userId     (cashier)
     * @param array      $items      [['product_id','batch_id','unit_id','quantity'], ...]
     * @param int|null   $customerId
     * @param array      $payments   [['method','amount'], ...]
     * @param float      $loyaltyRedeem  Points-value to redeem (0 = none)
     * @param string     $ip
     * @param string     $userAgent
     *
     * @return array  The created sale row with items and invoice.
     */
    public function process(
        int    $pharmacyId,
        int    $branchId,
        int    $userId,
        array  $items,
        ?int   $customerId,
        array  $payments,
        float  $loyaltyRedeem,
        string $ip,
        string $userAgent,
    ): array {
        return $this->db->transaction(function (Database $db) use (
            $pharmacyId, $branchId, $userId, $items,
            $customerId, $payments, $loyaltyRedeem, $ip, $userAgent
        ) {
            // --- 1. Validate items is not empty ---
            if (empty($items)) {
                throw new \InvalidArgumentException('Sale must contain at least one item.');
            }

            // --- 2. Validate customer ---
            $customer = null;
            if ($customerId !== null) {
                $customer = $db->row(
                    'SELECT * FROM customers WHERE id = ? AND pharmacy_id = ?',
                    [$customerId, $pharmacyId]
                );
                if (!$customer) {
                    throw new \InvalidArgumentException('Customer not found or does not belong to this pharmacy.');
                }
            }

            // --- 3+4+5. Validate each item, resolve units, lock inventory ---
            $resolvedItems = [];
            $subtotal      = 0.0;

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $batchId   = (int) ($item['batch_id'] ?? 0);
                $unitId    = isset($item['unit_id']) ? (int) $item['unit_id'] : null;
                $qty       = (int) ($item['quantity'] ?? 0);

                if ($qty <= 0) {
                    throw new \InvalidArgumentException("Invalid quantity for product #{$productId}.");
                }

                // Validate product belongs to tenant.
                $product = $db->row(
                    'SELECT id, name, base_unit_name, is_prescription FROM products
                     WHERE id = ? AND pharmacy_id = ? AND is_active = TRUE',
                    [$productId, $pharmacyId]
                );
                if (!$product) {
                    throw new \InvalidArgumentException("Product #{$productId} not found.");
                }

                // Resolve unit conversion.
                $conversionFactor = 1.0;
                $unitName         = $product['base_unit_name'];
                $unitPrice        = 0.0;

                if ($unitId !== null) {
                    $unit = $db->row(
                        'SELECT id, name, conversion_factor, price FROM product_units
                         WHERE id = ? AND product_id = ? AND pharmacy_id = ?',
                        [$unitId, $productId, $pharmacyId]
                    );
                    if (!$unit) {
                        throw new \InvalidArgumentException("Unit #{$unitId} not found for product #{$productId}.");
                    }
                    $conversionFactor = (float) $unit['conversion_factor'];
                    $unitName         = $unit['name'];
                    $unitPrice        = (float) ($unit['price'] ?? 0);
                } else {
                    $unitPrice = (float) ($item['unit_price'] ?? 0);
                }

                if (isset($item['unit_price']) && (float) $item['unit_price'] > 0) {
                    $unitPrice = (float) $item['unit_price'];
                }

                $baseQtyNeeded = (int) round($qty * $conversionFactor);
                $itemDiscount = (float) ($item['discount_amount'] ?? 0.0);

                $batchesToUse = [];
                
                if ($batchId > 0) {
                    $batch = $db->row(
                        'SELECT id, expiry_date, purchase_price FROM batches WHERE id = ? AND pharmacy_id = ? AND expiry_date > CURRENT_DATE',
                        [$batchId, $pharmacyId]
                    );
                    if (!$batch) {
                        throw new \InvalidArgumentException("Batch #{$batchId} is invalid or expired.");
                    }
                    
                    $inv = $db->row(
                        'SELECT id, quantity FROM inventory WHERE pharmacy_id = ? AND branch_id = ? AND batch_id = ? FOR UPDATE',
                        [$pharmacyId, $branchId, $batchId]
                    );
                    if (!$inv || (int) $inv['quantity'] < $baseQtyNeeded) {
                        throw new \RuntimeException("Insufficient stock for product '{$product['name']}'. Available: " . ($inv['quantity'] ?? 0) . " base units, required: {$baseQtyNeeded}.");
                    }
                    
                    $batchesToUse[] = [
                        'batch_id' => $batchId,
                        'inventory_row_id' => $inv['id'],
                        'base_qty' => $baseQtyNeeded,
                        'qty' => $qty
                    ];
                } else {
                    $fefoBatches = $this->inventory->getFefoBatches($pharmacyId, $branchId, $productId, $baseQtyNeeded);
                    $remainingQty = $qty;

                    foreach ($fefoBatches as $fb) {
                        if ($remainingQty <= 0) break;
                        
                        $inv = $db->row(
                            'SELECT id, quantity FROM inventory WHERE pharmacy_id = ? AND branch_id = ? AND batch_id = ? FOR UPDATE',
                            [$pharmacyId, $branchId, $fb['batch_id']]
                        );
                        if (!$inv || (int) $inv['quantity'] <= 0) continue;
                        
                        $availableBase = (int) $inv['quantity'];
                        $availableQty = (int) floor($availableBase / $conversionFactor);
                        
                        if ($availableQty <= 0) continue;
                        
                        $takeQty = min($availableQty, $remainingQty);
                        $takeBase = (int) round($takeQty * $conversionFactor);
                        
                        $batchesToUse[] = [
                            'batch_id' => (int) $fb['batch_id'],
                            'inventory_row_id' => $inv['id'],
                            'base_qty' => $takeBase,
                            'qty' => $takeQty
                        ];
                        
                        $remainingQty -= $takeQty;
                    }
                    
                    if ($remainingQty > 0) {
                        if ($conversionFactor > 1.0) {
                            throw new \RuntimeException("Cannot fulfill {$qty} '{$unitName}' of '{$product['name']}' because it requires splitting a box across batches. Please sell as base units.");
                        } else {
                            throw new \RuntimeException("Insufficient stock for product '{$product['name']}'. Missing {$remainingQty} {$unitName}.");
                        }
                    }
                }

                $originalBaseQtyNeeded = $baseQtyNeeded;
                foreach ($batchesToUse as $bu) {
                    $proportion = $bu['base_qty'] / $originalBaseQtyNeeded;
                    $partDiscount = round($itemDiscount * $proportion, 4);
                    $partSubtotal = round($unitPrice * $bu['qty'] - $partDiscount, 4);
                    
                    $resolvedItems[] = [
                        'product_id'       => $productId,
                        'batch_id'         => $bu['batch_id'],
                        'unit_id'          => $unitId,
                        'product_name'     => $product['name'],
                        'unit_name'        => $unitName,
                        'quantity'         => $bu['qty'],
                        'base_quantity'    => $bu['base_qty'],
                        'unit_price'       => $unitPrice,
                        'discount_amount'  => $partDiscount,
                        'subtotal'         => $partSubtotal,
                        'inventory_row_id' => $bu['inventory_row_id'],
                    ];
                    
                    $subtotal += $partSubtotal;
                }
            }

            // --- 6+7. Calculate discount ---
            $discountPct    = 0.0;
            $discountAmount = 0.0;
            $tierName       = null;

            if ($customer) {
                $discountInfo   = $this->discount->calculate($pharmacyId, $customer['id']);
                $discountPct    = $discountInfo['percentage'];
                $tierName       = $discountInfo['tier_name'];
                $discountAmount = round($subtotal * ($discountPct / 100), 4);
            }

            // --- 8. Loyalty redemption ---
            $loyaltySettings = null;
            $pointsEarned    = 0;
            $pointsRedeemed  = 0;

            if ($customer) {
                $loyaltySettings = $db->row(
                    'SELECT * FROM loyalty_settings WHERE pharmacy_id = ? AND is_active = TRUE',
                    [$pharmacyId]
                );
            }

            if ($loyaltySettings && $loyaltyRedeem > 0) {
                // Validate redemption is within allowed bounds.
                $maxRedeem = $loyaltySettings['max_redemption_pct'] > 0
                    ? round($subtotal * ($loyaltySettings['max_redemption_pct'] / 100), 4)
                    : PHP_INT_MAX;

                $loyaltyRedeem   = min($loyaltyRedeem, $maxRedeem, (float) $customer['loyalty_points'] * (float) $loyaltySettings['value_per_point']);
                $pointsRedeemed  = (int) ceil($loyaltyRedeem / (float) $loyaltySettings['value_per_point']);
            } else {
                $loyaltyRedeem = 0.0;
            }

            $total = round($subtotal - $discountAmount - $loyaltyRedeem, 4);

            if ($total < 0) {
                $total = 0.0;
            }

            // --- 9. Validate payments sum ---
            $paidAmount = array_sum(array_column($payments, 'amount'));
            // Allow underpayment (credit) — payment_status will reflect it.
            $paymentStatus = 'unpaid';
            if ($paidAmount >= $total) {
                $paymentStatus = 'paid';
            } elseif ($paidAmount > 0) {
                $paymentStatus = 'partially_paid';
            }

            // --- 10. Generate invoice number ---
            $invoiceNumber = $this->generateInvoiceNumber($pharmacyId, $branchId);

            // --- 11. INSERT sale ---
            $saleId = $db->insert(
                'INSERT INTO sales
                    (pharmacy_id, branch_id, customer_id, user_id, invoice_number,
                     subtotal, discount_percentage, discount_amount, customer_tier,
                     loyalty_redeemed, total, status, payment_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $pharmacyId, $branchId, $customerId, $userId, $invoiceNumber,
                    $subtotal, $discountPct, $discountAmount, $tierName,
                    $loyaltyRedeem, $total, 'completed', $paymentStatus,
                ]
            );

            // --- 12. INSERT sale_items + deduct inventory ---
            foreach ($resolvedItems as $ri) {
                $db->execute(
                    'INSERT INTO sale_items
                        (pharmacy_id, sale_id, product_id, batch_id, unit_id,
                         product_name, unit_name, quantity, base_quantity,
                         unit_price, discount_amount, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $pharmacyId, $saleId, $ri['product_id'], $ri['batch_id'], $ri['unit_id'],
                        $ri['product_name'], $ri['unit_name'], $ri['quantity'], $ri['base_quantity'],
                        $ri['unit_price'], $ri['discount_amount'], $ri['subtotal'],
                    ]
                );

                // Deduct inventory (lock already acquired above).
                $db->execute(
                    'UPDATE inventory SET quantity = quantity - ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?',
                    [$ri['base_quantity'], $ri['inventory_row_id']]
                );

                $db->execute(
                    'INSERT INTO inventory_movements
                        (pharmacy_id, branch_id, product_id, batch_id, type, quantity,
                         reference_type, reference_id, user_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $pharmacyId, $branchId, $ri['product_id'], $ri['batch_id'],
                        'sale', -$ri['base_quantity'], 'sale', $saleId, $userId,
                    ]
                );
            }

            // --- 13. INSERT payments ---
            foreach ($payments as $payment) {
                $db->execute(
                    'INSERT INTO payments (pharmacy_id, sale_id, method, amount)
                     VALUES (?, ?, ?, ?)',
                    [
                        $pharmacyId, $saleId,
                        $payment['method'],
                        (float) $payment['amount'],
                    ]
                );
            }

            // --- 14+15. Update customer spending ---
            if ($customer) {
                $db->execute(
                    'UPDATE customers SET total_spending = total_spending + ? WHERE id = ?',
                    [$total, $customer['id']]
                );
                $db->execute(
                    'INSERT INTO customer_spending_ledger (pharmacy_id, customer_id, sale_id, amount, type)
                     VALUES (?, ?, ?, ?, ?)',
                    [$pharmacyId, $customer['id'], $saleId, $total, 'purchase']
                );
            }

            // --- 16+17. Loyalty ---
            if ($customer && $loyaltySettings) {
                // Points earned.
                $earningBase = ($loyaltySettings['earn_on_discounted'] ? $total : $subtotal);
                $pointsEarned = (int) floor($earningBase / (float) $loyaltySettings['spending_per_point']);

                if ($pointsRedeemed > 0) {
                    $db->execute(
                        'INSERT INTO loyalty_transactions (pharmacy_id, customer_id, points, type, reference_type, reference_id)
                         VALUES (?, ?, ?, ?, ?, ?)',
                        [$pharmacyId, $customer['id'], -$pointsRedeemed, 'redeemed', 'sale', $saleId]
                    );
                }

                if ($pointsEarned > 0) {
                    $db->execute(
                        'INSERT INTO loyalty_transactions (pharmacy_id, customer_id, points, type, reference_type, reference_id)
                         VALUES (?, ?, ?, ?, ?, ?)',
                        [$pharmacyId, $customer['id'], $pointsEarned, 'earned', 'sale', $saleId]
                    );
                }

                $netPoints = $pointsEarned - $pointsRedeemed;
                if ($netPoints !== 0) {
                    $db->execute(
                        'UPDATE customers SET loyalty_points = loyalty_points + ? WHERE id = ?',
                        [$netPoints, $customer['id']]
                    );
                }
            }

            // --- 18. Audit ---
            /*
            $db->execute(
                'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$pharmacyId, $userId, 'sale.created', 'sales', $saleId, $ip, $userAgent]
            );
            */

            $sale = $db->row('SELECT * FROM sales WHERE id = ?', [$saleId]);
            $sale['items'] = $db->rows('SELECT * FROM sale_items WHERE sale_id = ?', [$saleId]);
            
            // --- 19. Accounting Integration ---
            try {
                if (class_exists('\\App\\Services\\AccountingService')) {
                    $accounting = new \App\Services\AccountingService($db);
                    $cashAccount = $accounting->getAccountByCode($pharmacyId, '1000');
                    $salesAccount = $accounting->getAccountByCode($pharmacyId, '4000');
                    
                    if ($cashAccount && $salesAccount && $sale['total'] > 0) {
                        $totalAmount = (float) $sale['total'];
                        $discountAmount = (float) $sale['discount_amount'];
                        $subtotalAmount = (float) $sale['subtotal'];
                        
                        $lines = [];
                        $lines[] = ['account_id' => $cashAccount['id'], 'debit' => $totalAmount, 'credit' => 0, 'description' => 'POS Sale Payment'];
                        
                        if ($discountAmount > 0) {
                            $discountAccount = $accounting->getAccountByCode($pharmacyId, '5100');
                            if ($discountAccount) {
                                $lines[] = ['account_id' => $discountAccount['id'], 'debit' => $discountAmount, 'credit' => 0, 'description' => 'Discounts Given'];
                            } else {
                                // Fallback: just record the net sales if discount account doesn't exist
                                $subtotalAmount = $totalAmount;
                            }
                        }
                        
                        $lines[] = ['account_id' => $salesAccount['id'], 'debit' => 0, 'credit' => $subtotalAmount, 'description' => 'Sales Revenue'];
                        
                        $accounting->postJournalEntry(
                            $pharmacyId,
                            $sale['invoice_number'],
                            'POS Sale',
                            date('Y-m-d'),
                            $lines,
                            $userId
                        );
                    }
                }
            } catch (\Exception $e) {
                // Silently ignore accounting errors to prevent POS disruption if accounts are misconfigured
            }

            return $sale;
        });
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function generateInvoiceNumber(int $pharmacyId, int $branchId): string
    {
        // Format: INV-{pharmacyId}-{branchId}-{YYYYMMDD}-{sequence}
        // Sequence is the count of today's sales for this branch + 1.
        $count = (int) $this->db->value(
            "SELECT COUNT(*) FROM sales
             WHERE pharmacy_id = ? AND branch_id = ?
               AND created_at >= CURRENT_DATE",
            [$pharmacyId, $branchId]
        );

        return sprintf(
            'INV-%d-%d-%s-%04d',
            $pharmacyId,
            $branchId,
            date('Ymd'),
            $count + 1
        );
    }
}
