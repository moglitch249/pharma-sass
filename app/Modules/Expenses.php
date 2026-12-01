<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class Expenses
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // GET /api/expenses
    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['e.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($from = $request->query('from')) {
            $where[]        = 'e.expense_date >= :from';
            $params['from'] = $from;
        }
        if ($to = $request->query('to')) {
            $where[]      = 'e.expense_date <= :to';
            $params['to'] = $to;
        }
        if ($category = $request->query('category')) {
            $where[]             = 'e.category = :category';
            $params['category']  = $category;
        }
        if ($branchId = (int) $request->query('branch_id', 0)) {
            $where[]             = 'e.branch_id = :branch_id';
            $params['branch_id'] = $branchId;
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value("SELECT COUNT(*) FROM expenses e WHERE {$whereClause}", $params);

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT e.*, br.name AS branch_name, u.name AS user_name
             FROM expenses e
             LEFT JOIN branches br ON br.id = e.branch_id
             LEFT JOIN users u ON u.id = e.user_id
             WHERE {$whereClause}
             ORDER BY e.expense_date DESC
             LIMIT {$perPage} OFFSET {$offset}",
            array_diff_key($params, ['limit' => 0, 'offset' => 0])
        );

        $summary = $this->db->row(
            "SELECT COALESCE(SUM(e.amount), 0) AS total_amount FROM expenses e WHERE {$whereClause}",
            array_diff_key($params, ['limit' => 0, 'offset' => 0])
        );

        Response::json([
            'data'         => $rows,
            'total'        => $total,
            'total_amount' => $summary['total_amount'],
            'page'         => $page,
        ]);
    }

    // POST /api/expenses
    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];
        $data       = $request->only(['branch_id', 'category', 'amount', 'description', 'expense_date']);

        $errors = [];
        if (empty($data['category'])) {
            $errors['category'] = 'Category is required.';
        }
        if (empty($data['amount']) || (float) $data['amount'] <= 0) {
            $errors['amount'] = 'Amount must be greater than zero.';
        }
        if (empty($data['expense_date'])) {
            $errors['expense_date'] = 'Expense date is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // Validate branch if provided.
        if (!empty($data['branch_id'])) {
            $b = $this->db->row(
                'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
                [(int) $data['branch_id'], $pharmacyId]
            );
            if (!$b) {
                Response::notFound('Branch not found.');
            }
        }

        $id = $this->db->insert(
            'INSERT INTO expenses (pharmacy_id, branch_id, user_id, category, amount, description, expense_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                $data['branch_id'] ?? null,
                $userId,
                $data['category'],
                (float) $data['amount'],
                $data['description'] ?? null,
                $data['expense_date'],
            ]
        );

        Response::json($this->db->row('SELECT * FROM expenses WHERE id = ?', [$id]), 201);
    }
}
