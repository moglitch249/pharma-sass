<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;

/**
 * Pharmacy settings module.
 *
 * Covers: general settings, discount tier configuration, loyalty settings.
 */
final class Pharmacy
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // GET /api/settings
    public function settings(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $pharmacy   = $this->db->row('SELECT id, name, slug, status FROM pharmacies WHERE id = ?', [$pharmacyId]);
        $branches   = $this->db->rows('SELECT id, name, location, is_active FROM branches WHERE pharmacy_id = ? ORDER BY name', [$pharmacyId]);
        Response::json(['pharmacy' => $pharmacy, 'branches' => $branches]);
    }

    // PATCH /api/settings
    public function updateSettings(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data       = $request->only(['name']);

        if (empty(trim($data['name'] ?? ''))) {
            Response::validationError(['name' => 'Pharmacy name is required.']);
        }

        $this->db->execute(
            'UPDATE pharmacies SET name = ? WHERE id = ?',
            [trim($data['name']), $pharmacyId]
        );

        $this->auditAction($pharmacyId, 'settings.updated', $pharmacyId, $request);
        Response::json(['message' => 'Settings updated.']);
    }

    // GET /api/settings/loyalty
    public function loyaltySettings(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $settings   = $this->db->row('SELECT * FROM loyalty_settings WHERE pharmacy_id = ?', [$pharmacyId]);
        Response::json($settings ?? (object) []);
    }

    // PATCH /api/settings/loyalty
    public function updateLoyalty(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data = $request->only([
            'is_active', 'spending_per_point', 'value_per_point',
            'min_redemption_points', 'max_redemption_pct',
            'points_expiry_days', 'earn_on_discounted',
        ]);

        $errors = [];
        if (isset($data['spending_per_point']) && (float) $data['spending_per_point'] <= 0) {
            $errors['spending_per_point'] = 'Must be greater than zero.';
        }
        if (isset($data['value_per_point']) && (float) $data['value_per_point'] <= 0) {
            $errors['value_per_point'] = 'Must be greater than zero.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        $existing = $this->db->row('SELECT pharmacy_id FROM loyalty_settings WHERE pharmacy_id = ?', [$pharmacyId]);

        if ($existing) {
            // Build update dynamically from provided fields.
            $allowed = ['is_active', 'spending_per_point', 'value_per_point', 'min_redemption_points', 'max_redemption_pct', 'points_expiry_days', 'earn_on_discounted'];
            $setClauses = [];
            $setParams  = [];
            foreach ($allowed as $field) {
                if (array_key_exists($field, $data)) {
                    $setClauses[] = "{$field} = ?";
                    $setParams[]  = $data[$field];
                }
            }
            if ($setClauses) {
                $setParams[] = $pharmacyId;
                $this->db->execute(
                    'UPDATE loyalty_settings SET ' . implode(', ', $setClauses) . ', updated_at = CURRENT_TIMESTAMP WHERE pharmacy_id = ?',
                    $setParams
                );
            }
        } else {
            $this->db->execute(
                'INSERT INTO loyalty_settings
                    (pharmacy_id, is_active, spending_per_point, value_per_point,
                     min_redemption_points, max_redemption_pct, points_expiry_days, earn_on_discounted)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $pharmacyId,
                    filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    (float) ($data['spending_per_point'] ?? 100),
                    (float) ($data['value_per_point'] ?? 1),
                    (int) ($data['min_redemption_points'] ?? 0),
                    (float) ($data['max_redemption_pct'] ?? 0),
                    $data['points_expiry_days'] ?? null,
                    filter_var($data['earn_on_discounted'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ]
            );
        }

        $this->auditAction($pharmacyId, 'loyalty.updated', $pharmacyId, $request);
        Response::json(['message' => 'Loyalty settings updated.']);
    }

    // GET /api/settings/discounts
    public function discountRules(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $rules      = $this->db->rows(
            'SELECT * FROM customer_discount_rules WHERE pharmacy_id = ? ORDER BY min_spending ASC',
            [$pharmacyId]
        );
        Response::json($rules);
    }

    // POST /api/settings/discounts
    public function createDiscountRule(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data       = $request->only(['name', 'min_spending', 'discount_percentage', 'period_type', 'period_days']);

        $errors = [];
        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Tier name is required.';
        }
        if (!isset($data['min_spending']) || (float) $data['min_spending'] < 0) {
            $errors['min_spending'] = 'Minimum spending must be zero or greater.';
        }
        if (empty($data['discount_percentage']) || (float) $data['discount_percentage'] <= 0 || (float) $data['discount_percentage'] > 100) {
            $errors['discount_percentage'] = 'Discount percentage must be between 0 and 100.';
        }
        $validPeriods = ['lifetime', 'monthly', 'yearly', 'rolling_days'];
        if (!in_array($data['period_type'] ?? 'lifetime', $validPeriods, true)) {
            $errors['period_type'] = 'Invalid period type.';
        }
        if (($data['period_type'] ?? '') === 'rolling_days' && empty($data['period_days'])) {
            $errors['period_days'] = 'Period days required when period type is rolling_days.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        $id = $this->db->insert(
            'INSERT INTO customer_discount_rules (pharmacy_id, name, min_spending, discount_percentage, period_type, period_days)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                trim($data['name']),
                (float) $data['min_spending'],
                (float) $data['discount_percentage'],
                $data['period_type'] ?? 'lifetime',
                $data['period_days'] ?? null,
            ]
        );

        $this->auditAction($pharmacyId, 'discount_rule.created', $id, $request);
        Response::json($this->db->row('SELECT * FROM customer_discount_rules WHERE id = ?', [$id]), 201);
    }

    // DELETE /api/settings/discounts/:id
    public function deleteDiscountRule(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $rule = $this->db->row(
            'SELECT id FROM customer_discount_rules WHERE id = ? AND pharmacy_id = ?',
            [(int) $params['id'], $pharmacyId]
        );
        if (!$rule) {
            Response::notFound('Discount rule not found.');
        }

        $this->db->execute('DELETE FROM customer_discount_rules WHERE id = ?', [$rule['id']]);
        $this->auditAction($pharmacyId, 'discount_rule.deleted', $rule['id'], $request);
        Response::json(null);
    }

    private function auditAction(int $pharmacyId, string $action, int $resourceId, Request $request): void
    {
        return;
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$pharmacyId, Auth::user()['id'], $action, 'settings', $resourceId, $request->ip, $request->userAgent]
        );
    }
}
