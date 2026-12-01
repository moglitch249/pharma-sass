<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Auth;

class Returns
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $page       = max(1, (int) $request->query('page', 1));
        $perPage    = 50;
        $offset     = ($page - 1) * $perPage;

        $where  = ['r.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($q = trim($request->query('q') ?? '')) {
            $where[]     = '(s.invoice_number LIKE :q OR c.name LIKE :q)';
            $params['q'] = "%{$q}%";
        }

        $whereClause = implode(' AND ', $where);

        $sql = "
            SELECT r.*, 
                   s.invoice_number,
                   c.name AS customer_name,
                   u.name AS returned_by_name
            FROM returns r
            JOIN sales s ON s.id = r.sale_id
            LEFT JOIN customers c ON c.id = s.customer_id
            LEFT JOIN users u ON u.id = r.user_id
            WHERE $whereClause
            ORDER BY r.created_at DESC
            LIMIT $perPage OFFSET $offset
        ";

        $data = $this->db->rows($sql, $params);
        
        // Fetch items for each return
        foreach ($data as &$row) {
            $row['items'] = $this->db->rows(
                "SELECT ri.*, p.name as product_name
                 FROM return_items ri
                 JOIN sale_items si ON si.id = ri.sale_item_id
                 JOIN products p ON p.id = si.product_id
                 WHERE ri.return_id = ?",
                [$row['id']]
            );
        }

        $countSql = "
            SELECT COUNT(*) 
            FROM returns r
            JOIN sales s ON s.id = r.sale_id
            LEFT JOIN customers c ON c.id = s.customer_id
            WHERE $whereClause
        ";
        $total = $this->db->value($countSql, $params);

        Response::json([
            'status' => 'success',
            'data'   => $data,
            'total'  => $total,
            'page'   => $page
        ]);
    }
}
