<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\DiscountService;

/**
 * Customers module.
 *
 * Profile management + spending/loyalty read endpoints.
 * Discount calculation delegates to DiscountService.
 */
final class Customers
{
    private Database $db;
    private DiscountService $discount;

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->discount = new DiscountService($this->db);
    }

    // -----------------------------------------------------------
    // GET /api/customers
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
            $where[]    = '(name LIKE :q1 OR phone LIKE :q2)';
            $params['q1'] = '%' . $q . '%';
            $params['q2'] = '%' . $q . '%';
        }

        $whereClause = implode(' AND ', $where);

        $total = (int) $this->db->value(
            "SELECT COUNT(*) FROM customers WHERE {$whereClause}",
            $params
        );

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT id, name, phone, total_spending, loyalty_points, created_at
             FROM customers
             WHERE {$whereClause}
             ORDER BY name ASC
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
    // POST /api/customers
    // -----------------------------------------------------------

    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data       = $request->only(['name', 'phone']);

        $errors = [];
        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Customer name is required.';
        }
        if (empty(trim($data['phone'] ?? ''))) {
            $errors['phone'] = 'Phone number is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        $phone = trim($data['phone']);

        // If phone already exists, return the existing customer (avoid duplicate).
        $existing = $this->db->row(
            'SELECT * FROM customers WHERE pharmacy_id = ? AND phone = ?',
            [$pharmacyId, $phone]
        );
        if ($existing) {
            Response::json($this->withDiscount($existing));
        }

        $id = $this->db->insert(
            'INSERT INTO customers (pharmacy_id, name, phone) VALUES (?, ?, ?)',
            [$pharmacyId, trim($data['name']), $phone]
        );

        $customer = $this->db->row('SELECT * FROM customers WHERE id = ?', [$id]);
        Response::json($this->withDiscount($customer), 201);
    }

    // -----------------------------------------------------------
    // GET /api/customers/:id
    // -----------------------------------------------------------

    public function show(Request $request, array $params): void
    {
        $customer = $this->findOrFail((int) $params['id']);
        $full     = $this->withDiscount($customer);

        // Recent sales.
        $full['recent_sales'] = $this->db->rows(
            'SELECT id, invoice_number, total, status, created_at
             FROM sales
             WHERE customer_id = ? AND pharmacy_id = ?
             ORDER BY created_at DESC LIMIT 10',
            [$customer['id'], Auth::pharmacyId()]
        );

        // Loyalty history.
        $full['loyalty_history'] = $this->db->rows(
            'SELECT points, type, reference_type, created_at
             FROM loyalty_transactions
             WHERE customer_id = ? AND pharmacy_id = ?
             ORDER BY created_at DESC LIMIT 20',
            [$customer['id'], Auth::pharmacyId()]
        );

        Response::json($full);
    }

    // -----------------------------------------------------------
    // PATCH /api/customers/:id
    // -----------------------------------------------------------

    public function update(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $customer   = $this->findOrFail((int) $params['id']);
        $data       = $request->only(['name', 'phone']);

        if (empty($data)) {
            Response::error('No fields to update.', 422);
        }

        // Phone uniqueness (exclude self).
        if (!empty($data['phone']) && $data['phone'] !== $customer['phone']) {
            $exists = $this->db->value(
                'SELECT id FROM customers WHERE pharmacy_id = ? AND phone = ? AND id != ?',
                [$pharmacyId, $data['phone'], $customer['id']]
            );
            if ($exists) {
                Response::validationError(['phone' => 'A customer with this phone number already exists.']);
            }
        }

        $setClauses = [];
        $setParams  = [];
        foreach (['name', 'phone'] as $field) {
            if (array_key_exists($field, $data)) {
                $setClauses[] = "{$field} = ?";
                $setParams[]  = trim((string) $data[$field]);
            }
        }
        $setParams[] = $customer['id'];
        $setParams[] = $pharmacyId;

        $this->db->execute(
            'UPDATE customers SET ' . implode(', ', $setClauses) . ' WHERE id = ? AND pharmacy_id = ?',
            $setParams
        );

        Response::json($this->withDiscount($this->findOrFail($customer['id'])));
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function findOrFail(int $id): array
    {
        $customer = $this->db->row(
            'SELECT * FROM customers WHERE id = ? AND pharmacy_id = ?',
            [$id, Auth::pharmacyId()]
        );
        if (!$customer) {
            Response::notFound('Customer not found.');
        }
        return $customer;
    }

    /**
     * Augment a customer record with their current discount tier info.
     */
    private function withDiscount(array $customer): array
    {
        $info = $this->discount->calculate(
            Auth::pharmacyId(),
            (int) $customer['id']
        );
        $customer['current_discount_pct'] = $info['percentage'];
        $customer['current_tier']         = $info['tier_name'];
        return $customer;
    }
}
