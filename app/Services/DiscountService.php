<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * DiscountService.
 *
 * Computes the applicable customer discount percentage based on
 * their spending history and the pharmacy's configured tiers.
 *
 * Called by POSService before sale creation.
 */
final class DiscountService
{
    public function __construct(private Database $db) {}

    /**
     * Calculate the applicable discount percentage for a customer.
     *
     * Returns an array with:
     *   - percentage: float
     *   - tier_name:  string|null
     *   - spending:   float (the spending figure used for evaluation)
     *
     * Returns zero percentage if no tier matches.
     */
    public function calculate(int $pharmacyId, int $customerId): array
    {
        // Load active discount rules for this pharmacy, highest tier first.
        $rules = $this->db->rows(
            'SELECT id, name, min_spending, discount_percentage, period_type, period_days
             FROM customer_discount_rules
             WHERE pharmacy_id = ?
             ORDER BY min_spending DESC',
            [$pharmacyId]
        );

        if (empty($rules)) {
            return ['percentage' => 0.0, 'tier_name' => null, 'spending' => 0.0];
        }

        // Group rules by period type to minimize DB queries.
        $periodQueries = $this->buildSpendingQueries($customerId, $pharmacyId, $rules);

        foreach ($rules as $rule) {
            $spending = $periodQueries[$rule['period_type'] . ':' . ($rule['period_days'] ?? 'null')] ?? 0.0;

            if ((float) $spending >= (float) $rule['min_spending']) {
                return [
                    'percentage' => (float) $rule['discount_percentage'],
                    'tier_name'  => $rule['name'],
                    'spending'   => (float) $spending,
                ];
            }
        }

        return ['percentage' => 0.0, 'tier_name' => null, 'spending' => 0.0];
    }

    /**
     * Build spending totals per unique period type (avoid redundant queries).
     */
    private function buildSpendingQueries(int $customerId, int $pharmacyId, array $rules): array
    {
        $periods = [];

        foreach ($rules as $rule) {
            $key = $rule['period_type'] . ':' . ($rule['period_days'] ?? 'null');
            if (isset($periods[$key])) {
                continue;
            }

            $periods[$key] = $this->querySpending(
                $customerId,
                $pharmacyId,
                $rule['period_type'],
                $rule['period_days'] ?? null
            );
        }

        return $periods;
    }

    private function querySpending(
        int $customerId,
        int $pharmacyId,
        string $periodType,
        ?int $periodDays
    ): float {
        $sql    = 'SELECT COALESCE(SUM(amount), 0) FROM customer_spending_ledger WHERE customer_id = ? AND pharmacy_id = ? AND type = ?';
        $params = [$customerId, $pharmacyId, 'purchase'];

        switch ($periodType) {
            case 'monthly':
                $sql .= " AND created_at >= date_trunc('month', CURRENT_TIMESTAMP)";
                break;
            case 'yearly':
                $sql .= " AND created_at >= date_trunc('year', CURRENT_TIMESTAMP)";
                break;
            case 'rolling_days':
                $sql .= " AND created_at >= CURRENT_TIMESTAMP - INTERVAL '{$periodDays} days'";
                break;
            // 'lifetime': no date filter
        }

        return (float) $this->db->value($sql, $params);
    }
}
