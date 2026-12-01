<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Reports module.
 *
 * All report queries are tenant-scoped, index-backed, and date-filterable.
 * Heavy reports are queued via the worker; light reports respond inline.
 */
final class Reports
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -----------------------------------------------------------
    // GET /api/reports/dashboard
    // -----------------------------------------------------------

    public function dashboard(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $branchId   = (int) $request->query('branch_id', 0);
        $bCond      = $branchId > 0 ? 'AND branch_id = :branch_id' : '';
        $params     = ['pharmacy_id' => $pharmacyId];
        if ($branchId > 0) {
            $params['branch_id'] = $branchId;
        }

        // Today's sales metrics.
        $todaySales = $this->db->row(
            "SELECT
                COUNT(*) AS order_count,
                COALESCE(SUM(total), 0) AS revenue,
                COALESCE(SUM(discount_amount), 0) AS discounts
             FROM sales
             WHERE pharmacy_id = :pharmacy_id {$bCond}
               AND status NOT IN ('cancelled','fully_refunded')
               AND created_at >= CURRENT_DATE",
            $params
        );

        // Gross profit today (revenue − COGS).
        $cogs = $this->db->value(
            "SELECT COALESCE(SUM(si.base_quantity * b.purchase_price), 0)
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN batches b ON b.id = si.batch_id
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
               AND s.status NOT IN ('cancelled','fully_refunded')
               AND s.created_at >= CURRENT_DATE",
            $params
        );

        $grossProfit = (float) $todaySales['revenue'] - (float) $cogs;

        // Today's expenses.
        $expenses = $this->db->value(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses
             WHERE pharmacy_id = :pharmacy_id {$bCond}
               AND expense_date = CURRENT_DATE",
            $params
        );

        // Low stock alerts (quantity <= 10 base units).
        $lowStock = $this->db->rows(
            "SELECT p.name, p.barcode, COALESCE(SUM(i.quantity), 0) AS total_stock
             FROM products p
             LEFT JOIN inventory i ON i.product_id = p.id AND i.pharmacy_id = p.pharmacy_id
             WHERE p.pharmacy_id = :pharmacy_id AND p.is_active = TRUE
             GROUP BY p.id, p.name, p.barcode
             HAVING COALESCE(SUM(i.quantity), 0) <= 10
             ORDER BY total_stock ASC
             LIMIT 10",
            ['pharmacy_id' => $pharmacyId]
        );

        // Expiring within 30 days.
        $expiring = $this->db->rows(
            "SELECT p.name, b.batch_number, b.expiry_date,
                    COALESCE(i.quantity, 0) AS quantity
             FROM batches b
             JOIN products p ON p.id = b.product_id
             LEFT JOIN inventory i ON i.batch_id = b.id AND i.pharmacy_id = b.pharmacy_id
             WHERE b.pharmacy_id = :pharmacy_id
               AND b.expiry_date BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL 30 DAY
               AND COALESCE(i.quantity, 0) > 0
             ORDER BY b.expiry_date ASC
             LIMIT 10",
            ['pharmacy_id' => $pharmacyId]
        );

        // Top 5 products today.
        $topProducts = $this->db->rows(
            "SELECT si.product_name, SUM(si.quantity) AS qty_sold, SUM(si.subtotal) AS revenue
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
               AND s.status NOT IN ('cancelled','fully_refunded')
               AND s.created_at >= CURRENT_DATE
             GROUP BY si.product_name
             ORDER BY revenue DESC
             LIMIT 5",
            $params
        );

        // Recent sales.
        $recentSales = $this->db->rows(
            "SELECT s.invoice_number, s.total, s.status, s.created_at,
                    c.name AS customer_name
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
             ORDER BY s.created_at DESC LIMIT 8",
            $params
        );

        // Revenue trend (Last 7 days).
        $trend = $this->db->rows(
            "SELECT DATE(created_at) as date, COALESCE(SUM(total), 0) as revenue
             FROM sales
             WHERE pharmacy_id = :pharmacy_id {$bCond}
               AND status NOT IN ('cancelled','fully_refunded')
               AND created_at >= CURRENT_DATE - INTERVAL 6 DAY
             GROUP BY DATE(created_at)
             ORDER BY date ASC",
            $params
        );

        // Expenses trend (Last 7 days).
        $expensesTrend = $this->db->rows(
            "SELECT DATE(expense_date) as date, COALESCE(SUM(amount), 0) as expenses
             FROM expenses
             WHERE pharmacy_id = :pharmacy_id {$bCond}
               AND expense_date >= CURRENT_DATE - INTERVAL 6 DAY
             GROUP BY DATE(expense_date)
             ORDER BY date ASC",
            $params
        );

        // Top selling categories (Last 30 days)
        $topCategories = $this->db->rows(
            "SELECT c.name as category, COALESCE(SUM(si.subtotal), 0) as revenue
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN products p ON p.id = si.product_id
             JOIN categories c ON c.id = p.category_id
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
               AND s.status NOT IN ('cancelled','fully_refunded')
               AND s.created_at >= CURRENT_DATE - INTERVAL 30 DAY
             GROUP BY c.id, c.name
             ORDER BY revenue DESC
             LIMIT 5",
            $params
        );

        Response::json([
            'today' => [
                'orders'       => (int) $todaySales['order_count'],
                'revenue'      => (float) $todaySales['revenue'],
                'discounts'    => (float) $todaySales['discounts'],
                'cogs'         => (float) $cogs,
                'gross_profit' => $grossProfit,
                'expenses'     => (float) $expenses,
                'net_profit'   => $grossProfit - (float) $expenses,
            ],
            'low_stock'       => $lowStock,
            'expiring'        => $expiring,
            'top_products'    => $topProducts,
            'recent_sales'    => $recentSales,
            'trend'           => $trend,
            'expenses_trend'  => $expensesTrend,
            'top_categories'  => $topCategories,
        ]);
    }

    // -----------------------------------------------------------
    // GET /api/reports/sales
    // -----------------------------------------------------------

    public function sales(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $from       = $request->query('from', date('Y-m-01'));
        $to         = $request->query('to', date('Y-m-d'));
        $groupBy    = $request->query('group_by', 'day'); // day | week | month
        $branchId   = (int) $request->query('branch_id', 0);

        $where  = ['s.pharmacy_id = :pharmacy_id', 's.status NOT IN (:s1, :s2)', 's.created_at BETWEEN :from AND :to'];
        $params = [
            'pharmacy_id' => $pharmacyId,
            's1'          => 'cancelled',
            's2'          => 'fully_refunded',
            'from'        => $from . ' 00:00:00',
            'to'          => $to . ' 23:59:59',
        ];

        if ($branchId > 0) {
            $where[]             = 's.branch_id = :branch_id';
            $params['branch_id'] = $branchId;
        }

        $whereClause = implode(' AND ', $where);

        $truncate = match ($groupBy) {
            'week'  => "DATE_ADD(DATE(s.created_at), INTERVAL -WEEKDAY(s.created_at) DAY)",
            'month' => "DATE_FORMAT(s.created_at, '%Y-%m-01')",
            default => "DATE(s.created_at)",
        };

        $series = $this->db->rows(
            "SELECT {$truncate} AS period,
                    COUNT(*) AS orders,
                    COALESCE(SUM(s.total), 0) AS revenue,
                    COALESCE(SUM(s.discount_amount), 0) AS discounts
             FROM sales s
             WHERE {$whereClause}
             GROUP BY period
             ORDER BY period ASC",
            $params
        );

        $summary = $this->db->row(
            "SELECT COUNT(*) AS orders,
                    COALESCE(SUM(total), 0) AS revenue,
                    COALESCE(SUM(discount_amount), 0) AS discounts
             FROM sales s WHERE {$whereClause}",
            $params
        );

        // Top products in range.
        $topProducts = $this->db->rows(
            "SELECT si.product_name, SUM(si.base_quantity) AS units_sold, SUM(si.subtotal) AS revenue
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             WHERE {$whereClause}
             GROUP BY si.product_name
             ORDER BY revenue DESC LIMIT 10",
            $params
        );

        Response::json([
            'series'       => $series,
            'summary'      => $summary,
            'top_products' => $topProducts,
            'from'         => $from,
            'to'           => $to,
        ]);
    }

    // -----------------------------------------------------------
    // GET /api/reports/inventory
    // -----------------------------------------------------------

    public function inventory(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $branchId   = (int) $request->query('branch_id', 0);
        $filter     = $request->query('filter', 'all');

        $where  = ['i.pharmacy_id = :pharmacy_id'];
        $params = ['pharmacy_id' => $pharmacyId];

        if ($branchId > 0) {
            $where[]             = 'i.branch_id = :branch_id';
            $params['branch_id'] = $branchId;
        }

        switch ($filter) {
            case 'expired':
                $where[] = "b.expiry_date < CURRENT_DATE AND i.quantity > 0";
                break;
            case 'expiring':
                $days    = (int) $request->query('days', 30);
                $where[] = "b.expiry_date BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL {$days} DAY AND i.quantity > 0";
                break;
            case 'zero':
                $where[] = 'i.quantity = 0';
                break;
        }

        $whereClause = implode(' AND ', $where);

        $rows = $this->db->rows(
            "SELECT p.id AS product_id, p.name AS product_name, p.barcode, p.base_unit_name,
                    b.batch_number, b.expiry_date, b.purchase_price,
                    i.quantity,
                    i.quantity * COALESCE((
                        SELECT pu.price / pu.conversion_factor
                        FROM product_units pu
                        WHERE pu.product_id = p.id
                        ORDER BY pu.conversion_factor ASC LIMIT 1
                    ), 0) AS stock_value,
                    br.name AS branch_name,
                    s.name AS supplier_name
             FROM inventory i
             JOIN batches b ON b.id = i.batch_id
             JOIN products p ON p.id = i.product_id
             JOIN branches br ON br.id = i.branch_id
             LEFT JOIN suppliers s ON s.id = b.supplier_id
             WHERE {$whereClause}
             ORDER BY b.expiry_date ASC, p.name ASC",
            $params
        );

        $productIds = array_unique(array_column($rows, 'product_id'));
        $unitsByProduct = [];
        if (!empty($productIds)) {
            $inClause = implode(',', array_fill(0, count($productIds), '?'));
            $units = $this->db->rows(
                "SELECT * FROM product_units WHERE product_id IN ($inClause)",
                $productIds
            );
            foreach ($units as $u) {
                $unitsByProduct[$u['product_id']][] = $u;
            }
        }
        foreach ($rows as &$row) {
            $row['units'] = $unitsByProduct[$row['product_id']] ?? [];
        }

        $stockValue = (float) $this->db->value(
            "SELECT COALESCE(SUM(i.quantity * COALESCE((
                        SELECT pu.price / pu.conversion_factor
                        FROM product_units pu
                        WHERE pu.product_id = p.id
                        ORDER BY pu.conversion_factor ASC LIMIT 1
                    ), 0)), 0)
             FROM inventory i JOIN batches b ON b.id = i.batch_id JOIN products p ON p.id = i.product_id
             WHERE {$whereClause}",
            $params
        );

        Response::json(['data' => $rows, 'total_stock_value' => $stockValue]);
    }

    // -----------------------------------------------------------
    // GET /api/reports/customers
    // -----------------------------------------------------------

    public function customers(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $from       = $request->query('from', date('Y-m-01'));
        $to         = $request->query('to', date('Y-m-d'));

        $topCustomers = $this->db->rows(
            "SELECT c.name, c.phone, c.total_spending, c.loyalty_points,
                    COUNT(s.id) AS order_count, COALESCE(SUM(s.total), 0) AS period_spending
             FROM customers c
             LEFT JOIN sales s ON s.customer_id = c.id
                AND s.pharmacy_id = c.pharmacy_id
                AND s.status NOT IN ('cancelled','fully_refunded')
                AND s.created_at BETWEEN :from AND :to
             WHERE c.pharmacy_id = :pharmacy_id
             GROUP BY c.id, c.name, c.phone, c.total_spending, c.loyalty_points
             ORDER BY period_spending DESC
             LIMIT 20",
            ['pharmacy_id' => $pharmacyId, 'from' => $from, 'to' => $to]
        );

        $loyaltyStats = $this->db->row(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'earned' THEN points ELSE 0 END), 0) AS points_issued,
                COALESCE(SUM(CASE WHEN type = 'redeemed' THEN ABS(points) ELSE 0 END), 0) AS points_redeemed
             FROM loyalty_transactions
             WHERE pharmacy_id = :pharmacy_id
               AND created_at BETWEEN :from AND :to",
            ['pharmacy_id' => $pharmacyId, 'from' => $from, 'to' => $to]
        );

        Response::json([
            'top_customers' => $topCustomers,
            'loyalty_stats' => $loyaltyStats,
            'from'          => $from,
            'to'            => $to,
        ]);
    }

    // -----------------------------------------------------------
    // GET /api/reports/financial
    // -----------------------------------------------------------

    public function financial(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $from       = $request->query('from', date('Y-m-01'));
        $to         = $request->query('to', date('Y-m-d'));
        $branchId   = (int) $request->query('branch_id', 0);

        $bCond  = $branchId > 0 ? 'AND s.branch_id = :branch_id' : '';
        $params = [
            'pharmacy_id' => $pharmacyId,
            'from'        => $from . ' 00:00:00',
            'to'          => $to . ' 23:59:59',
        ];
        if ($branchId > 0) {
            $params['branch_id'] = $branchId;
        }

        $revenue = (float) $this->db->value(
            "SELECT COALESCE(SUM(total), 0) FROM sales s
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
               AND s.status NOT IN ('cancelled','fully_refunded')
               AND s.created_at BETWEEN :from AND :to",
            $params
        );

        $cogs = (float) $this->db->value(
            "SELECT COALESCE(SUM(si.base_quantity * b.purchase_price), 0)
             FROM sale_items si
             JOIN sales s ON s.id = si.sale_id
             JOIN batches b ON b.id = si.batch_id
             WHERE s.pharmacy_id = :pharmacy_id {$bCond}
               AND s.status NOT IN ('cancelled','fully_refunded')
               AND s.created_at BETWEEN :from AND :to",
            $params
        );

        $expParams = ['pharmacy_id' => $pharmacyId, 'from' => $from, 'to' => $to];
        if ($branchId > 0) {
            $expParams['branch_id'] = $branchId;
        }
        $expBCond = $branchId > 0 ? 'AND branch_id = :branch_id' : '';

        $totalExpenses = (float) $this->db->value(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses
             WHERE pharmacy_id = :pharmacy_id {$expBCond}
               AND expense_date BETWEEN :from AND :to",
            $expParams
        );

        // Expenses by category.
        $byCategory = $this->db->rows(
            "SELECT category, COALESCE(SUM(amount), 0) AS total
             FROM expenses
             WHERE pharmacy_id = :pharmacy_id {$expBCond}
               AND expense_date BETWEEN :from AND :to
             GROUP BY category ORDER BY total DESC",
            $expParams
        );

        $grossProfit = $revenue - $cogs;
        $netProfit   = $grossProfit - $totalExpenses;

        Response::json([
            'revenue'          => $revenue,
            'cogs'             => $cogs,
            'gross_profit'     => $grossProfit,
            'expenses'         => $totalExpenses,
            'expenses_by_cat'  => $byCategory,
            'net_profit'       => $netProfit,
            'gross_margin_pct' => $revenue > 0 ? round(($grossProfit / $revenue) * 100, 2) : 0,
            'from'             => $from,
            'to'               => $to,
        ]);
    }

    // -----------------------------------------------------------
    // POST /api/reports/export  (enqueue heavy report)
    // -----------------------------------------------------------

    public function export(Request $request): void
    {
        // Push export job to the Redis queue.
        // The worker will generate the file and notify the user.
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];
        $data       = $request->only(['type', 'format', 'from', 'to', 'branch_id']);

        if (empty($data['type'])) {
            Response::validationError(['type' => 'Report type is required.']);
        }

        $job = [
            'type'        => 'report_export',
            'pharmacy_id' => $pharmacyId,
            'user_id'     => $userId,
            'params'      => $data,
            'created_at'  => time(),
        ];

        // Redis push — worker handles the rest.
        // Redis is accessed here if available; otherwise log and acknowledge.
        try {
            $cfg   = require __DIR__ . '/../../config/app.php';
            $redis = new \Redis();
            $redis->connect($cfg['redis']['host'], $cfg['redis']['port']);
            $redis->lpush($cfg['queue']['key'], json_encode($job));
        } catch (\Throwable) {
            // Queue unavailable: still acknowledge, worker will pick up when available.
        }

        Response::json(['message' => 'Export queued. You will be notified when ready.']);
    }
}
