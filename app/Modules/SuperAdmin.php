<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;

/**
 * Super Admin module.
 *
 * Completely isolated from tenant modules.
 * Authentication is handled via the superAuth middleware in routes/api.php.
 * All endpoints here operate across ALL pharmacies.
 */
final class SuperAdmin
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // POST /super-admin/api/auth/login
    public function login(Request $request): void
    {
        $email    = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        $admin = $this->db->row(
            'SELECT * FROM super_admins WHERE email = ?',
            [$email]
        );

        if (!$admin || !Security::verifyPassword($password, $admin['password_hash'])) {
            $isNormalUser = $this->db->value('SELECT 1 FROM users WHERE email = ?', [$email]);
            if ($isNormalUser) {
                Response::error('This is the Super Admin portal. Please log in through the main pharmacy portal.', 401);
            }
            Response::error('Invalid credentials.', 401);
        }

        Auth::loginSuperAdmin($admin);
        Response::json(['message' => 'Logged in.']);
    }

    // POST /super-admin/api/auth/logout
    public function logout(Request $request): void
    {
        Auth::logoutSuperAdmin();
        Response::json(null);
    }

    // GET /super-admin/api/dashboard
    public function dashboard(Request $request): void
    {
        $totalPharmacies  = (int) $this->db->value('SELECT COUNT(*) FROM pharmacies');
        $activePharmacies = (int) $this->db->value("SELECT COUNT(*) FROM pharmacies WHERE status = 'active'");
        $newThisMonth     = (int) $this->db->value(
            "SELECT COUNT(*) FROM pharmacies WHERE created_at >= DATE_FORMAT(CURRENT_TIMESTAMP, '%Y-%m-01 00:00:00')"
        );

        $subscriptionStats = $this->db->rows(
            "SELECT status, COUNT(*) AS count FROM subscriptions GROUP BY status"
        );

        $revenue = $this->db->row(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'success' AND paid_at >= DATE_FORMAT(CURRENT_TIMESTAMP, '%Y-%m-01 00:00:00') THEN amount ELSE 0 END), 0) AS this_month,
                COALESCE(SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END), 0) AS all_time
             FROM subscription_payments"
        );

        $recentPharmacies = $this->db->rows(
            "SELECT p.id, p.name, p.slug, p.status, p.created_at, sp.name AS plan_name
             FROM pharmacies p
             LEFT JOIN subscriptions sub ON sub.pharmacy_id = p.id AND sub.status IN ('active','trialing')
             LEFT JOIN subscription_plans sp ON sp.id = sub.plan_id
             ORDER BY p.created_at DESC LIMIT 10"
        );

        $failedPayments = (int) $this->db->value(
            "SELECT COUNT(*) FROM subscription_payments WHERE status = 'failed' AND created_at >= CURRENT_DATE - INTERVAL 7 DAY"
        );

        $mrr = (float) $this->db->value(
            "SELECT COALESCE(SUM(sp.price), 0)
             FROM subscriptions s
             JOIN subscription_plans sp ON sp.id = s.plan_id
             WHERE s.status = 'active'"
        );

        $expiring = $this->db->rows(
            "SELECT p.name AS pharmacy_name, p.slug, sub.ends_at, sp.name AS plan_name
             FROM subscriptions sub
             JOIN pharmacies p ON p.id = sub.pharmacy_id
             JOIN subscription_plans sp ON sp.id = sub.plan_id
             WHERE sub.status IN ('active', 'trialing')
               AND sub.ends_at BETWEEN CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP + INTERVAL 7 DAY
             ORDER BY sub.ends_at ASC"
        );

        // Signups trend (Last 30 days)
        $signupsTrend = $this->db->rows(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM pharmacies
             WHERE created_at >= CURRENT_DATE - INTERVAL 30 DAY
             GROUP BY DATE(created_at)
             ORDER BY date ASC"
        );

        Response::json([
            'user' => self::$superAdmin,
            'stats' => [
                'total_pharmacies'  => $totalPharmacies,
                'active_pharmacies' => $activePharmacies,
                'new_this_month'    => $newThisMonth,
                'subscriptions'     => $subscriptionStats,
                'revenue'           => $revenue,
                'mrr'               => $mrr,
                'failed_payments'   => $failedPayments,
            ],
            'recent_pharmacies' => $recentPharmacies,
            'expiring_subscriptions' => $expiring,
            'signups_trend' => $signupsTrend,
        ]);
    }

    // GET /super-admin/api/pharmacies
    public function pharmacies(Request $request): void
    {
        $q       = trim((string) $request->query('q', ''));
        $status  = $request->query('status', '');
        $page    = max(1, (int) $request->query('page', 1));
        $perPage = 50;
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($q !== '') {
            $where[]    = '(p.name LIKE :q OR p.slug LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }
        if ($status !== '') {
            $where[]          = 'p.status = :status';
            $params['status'] = $status;
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value("SELECT COUNT(*) FROM pharmacies p WHERE {$whereClause}", $params);

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT p.id, p.name, p.slug, p.status, p.created_at,
                    sub.status AS sub_status, sp.name AS plan_name, sub.ends_at
             FROM pharmacies p
             LEFT JOIN subscriptions sub ON sub.pharmacy_id = p.id AND sub.status IN ('active','trialing','past_due','grace_period')
             LEFT JOIN subscription_plans sp ON sp.id = sub.plan_id
             WHERE {$whereClause}
             ORDER BY p.created_at DESC
             LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json(['data' => $rows, 'total' => $total, 'page' => $page]);
    }

    // POST /super-admin/api/pharmacies
    public function createPharmacy(Request $request): void
    {
        $data = $request->only(['name', 'owner_name', 'owner_email', 'owner_password', 'plan_id']);

        if (empty($data['name']) || empty($data['owner_name']) || empty($data['owner_email']) || empty($data['owner_password']) || empty($data['plan_id'])) {
            Response::validationError(['error' => 'All fields are required.']);
        }
        if (strlen($data['owner_password']) < 6) {
            Response::validationError(['owner_password' => 'Password must be at least 6 characters.']);
        }
        if (!filter_var($data['owner_email'], FILTER_VALIDATE_EMAIL)) {
            Response::validationError(['owner_email' => 'Invalid email format.']);
        }

        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($data['name'])));
        $slug = trim($slug, '-');
        if (empty($slug)) $slug = 'pharmacy-' . time();
        
        $count = (int) $this->db->value('SELECT COUNT(*) FROM pharmacies WHERE slug = ?', [$slug]);
        if ($count > 0) {
            $slug .= '-' . time();
        }
        
        $emailExists = (bool) $this->db->value('SELECT 1 FROM users WHERE email = ?', [$data['owner_email']]);
        if ($emailExists) {
            Response::validationError(['owner_email' => 'Email is already in use by another user.']);
        }

        try {
            $this->db->execute('START TRANSACTION');

            $pharmacyId = $this->db->insert(
                'INSERT INTO pharmacies (name, slug, status) VALUES (?, ?, ?)',
                [$data['name'], $slug, 'active']
            );

            $roleId = $this->db->insert(
                'INSERT INTO roles (pharmacy_id, name, description, is_system) VALUES (?, ?, ?, ?)',
                [$pharmacyId, 'owner', 'Full system access', 1]
            );

            $permissions = $this->db->rows('SELECT id FROM permissions');
            foreach ($permissions as $p) {
                $this->db->execute(
                    'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                    [$roleId, $p['id']]
                );
            }

            $this->db->execute(
                'INSERT INTO branches (pharmacy_id, name, is_active) VALUES (?, ?, ?)',
                [$pharmacyId, 'Main Branch', 1]
            );
            
            $passwordHash = password_hash($data['owner_password'], PASSWORD_DEFAULT);
            $this->db->execute(
                'INSERT INTO users (pharmacy_id, role_id, name, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?)',
                [$pharmacyId, $roleId, $data['owner_name'], $data['owner_email'], $passwordHash, 'active']
            );

            // 5. Create Subscription
            $this->db->execute(
                'INSERT INTO subscriptions (pharmacy_id, plan_id, starts_at, ends_at, status) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP + INTERVAL 1 YEAR, ?)',
                [$pharmacyId, (int)$data['plan_id'], 'active']
            );

            $this->db->execute('COMMIT');
            Response::json(['message' => 'Pharmacy created successfully.', 'id' => $pharmacyId], 201);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            throw $e;
        }
    }

    // POST /super-admin/api/pharmacies/:id/reset-owner
    public function resetOwnerPassword(Request $request, array $params): void
    {
        $pharmacyId = (int) $params['id'];
        $data       = $request->only(['password']);

        if (empty($data['password']) || strlen($data['password']) < 6) {
            Response::validationError(['password' => 'Password must be at least 6 characters.']);
        }

        // Find the owner user (user with role 'owner')
        $owner = $this->db->row(
            "SELECT u.id FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.pharmacy_id = ? AND r.name = 'owner'",
            [$pharmacyId]
        );

        if (!$owner) {
            Response::notFound('Owner user not found for this pharmacy.');
        }

        $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);
        $this->db->execute(
            'UPDATE users SET password_hash = ? WHERE id = ?',
            [$passwordHash, $owner['id']]
        );

        Response::json(['message' => 'Owner password reset successfully.']);
    }

    // GET /super-admin/api/pharmacies/:id
    public function pharmacyDetail(Request $request, array $params): void
    {
        $pharmacy = $this->db->row('SELECT * FROM pharmacies WHERE id = ?', [(int) $params['id']]);
        if (!$pharmacy) {
            Response::notFound('Pharmacy not found.');
        }

        // Fetch owner details
        $owner = $this->db->row(
            "SELECT u.name, u.email FROM users u 
             JOIN roles r ON r.id = u.role_id 
             WHERE u.pharmacy_id = ? AND r.name = 'owner'",
            [$pharmacy['id']]
        );
        $pharmacy['owner_name'] = $owner['name'] ?? 'Unknown';
        $pharmacy['owner_email'] = $owner['email'] ?? 'Unknown';

        $pharmacy['subscriptions'] = $this->db->rows(
            'SELECT s.*, sp.name AS plan_name FROM subscriptions s JOIN subscription_plans sp ON sp.id = s.plan_id WHERE s.pharmacy_id = ? ORDER BY s.created_at DESC',
            [$pharmacy['id']]
        );
        $pharmacy['payments'] = $this->db->rows(
            'SELECT * FROM subscription_payments WHERE pharmacy_id = ? ORDER BY created_at DESC LIMIT 10',
            [$pharmacy['id']]
        );
        $pharmacy['users_count']   = (int) $this->db->value('SELECT COUNT(*) FROM users WHERE pharmacy_id = ?', [$pharmacy['id']]);
        $pharmacy['branches_count'] = (int) $this->db->value('SELECT COUNT(*) FROM branches WHERE pharmacy_id = ?', [$pharmacy['id']]);

        Response::json($pharmacy);
    }

    // PATCH /super-admin/api/pharmacies/:id
    public function updatePharmacy(Request $request, array $params): void
    {
        $pharmacyId = (int) $params['id'];
        $data = $request->only(['name', 'status', 'owner_name', 'owner_email']);
        
        $allowedStatus = ['active', 'suspended', 'closed'];

        if (!empty($data['status']) && !in_array($data['status'], $allowedStatus, true)) {
            Response::validationError(['status' => 'Invalid status value.']);
        }

        try {
            $this->db->execute('START TRANSACTION');

            // Update pharmacy status and name if provided
            $pharmacyUpdates = [];
            $pharmacyParams = [];
            if (!empty($data['name'])) {
                $pharmacyUpdates[] = 'name = ?';
                $pharmacyParams[] = $data['name'];
            }
            if (!empty($data['status'])) {
                $pharmacyUpdates[] = 'status = ?';
                $pharmacyParams[] = $data['status'];
            }
            
            if (!empty($pharmacyUpdates)) {
                $pharmacyParams[] = $pharmacyId;
                $this->db->execute(
                    'UPDATE pharmacies SET ' . implode(', ', $pharmacyUpdates) . ' WHERE id = ?',
                    $pharmacyParams
                );
            }

            // Find owner to update
            if (!empty($data['owner_name']) || !empty($data['owner_email'])) {
                $owner = $this->db->row(
                    "SELECT u.id, u.email FROM users u
                     JOIN roles r ON r.id = u.role_id
                     WHERE u.pharmacy_id = ? AND r.name = 'owner'",
                    [$pharmacyId]
                );

                if ($owner) {
                    $userUpdates = [];
                    $userParams = [];

                    if (!empty($data['owner_name'])) {
                        $userUpdates[] = 'name = ?';
                        $userParams[] = $data['owner_name'];
                    }

                    if (!empty($data['owner_email']) && $data['owner_email'] !== $owner['email']) {
                        if (!filter_var($data['owner_email'], FILTER_VALIDATE_EMAIL)) {
                            throw new \Exception('Invalid email format.');
                        }
                        // Check uniqueness
                        $emailExists = (bool) $this->db->value('SELECT 1 FROM users WHERE email = ? AND id != ?', [$data['owner_email'], $owner['id']]);
                        if ($emailExists) {
                            throw new \Exception('Email is already in use.');
                        }
                        $userUpdates[] = 'email = ?';
                        $userParams[] = $data['owner_email'];
                    }

                    if (!empty($userUpdates)) {
                        $userParams[] = $owner['id'];
                        $this->db->execute(
                            'UPDATE users SET ' . implode(', ', $userUpdates) . ' WHERE id = ?',
                            $userParams
                        );
                    }
                }
            }

            $this->db->execute('COMMIT');
            Response::json(['message' => 'Pharmacy updated successfully.']);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            Response::error($e->getMessage(), 400);
        }
    }

    // GET /super-admin/api/subscriptions
    public function subscriptions(Request $request): void
    {
        $status  = $request->query('status', '');
        $page    = max(1, (int) $request->query('page', 1));
        $perPage = 50;
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($status !== '') {
            $where[]          = 's.status = :status';
            $params['status'] = $status;
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value("SELECT COUNT(*) FROM subscriptions s WHERE {$whereClause}", $params);

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT s.*, p.name AS pharmacy_name, sp.name AS plan_name
             FROM subscriptions s
             JOIN pharmacies p ON p.id = s.pharmacy_id
             JOIN subscription_plans sp ON sp.id = s.plan_id
             WHERE {$whereClause}
             ORDER BY s.created_at DESC
             LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json(['data' => $rows, 'total' => $total, 'page' => $page]);
    }

    // GET /super-admin/api/plans
    public function plans(Request $request): void
    {
        $plans = $this->db->rows('SELECT * FROM subscription_plans ORDER BY price ASC');
        $mapped = array_map(function ($plan) {
            $features = json_decode($plan['features'], true) ?: [];
            $plan['price_monthly'] = $plan['price'];
            $plan['price_yearly'] = (float)$plan['price'] * 12;
            $plan['max_branches'] = isset($features['max_branches']) ? 
                ($features['max_branches'] == -1 ? 'Unlimited' : $features['max_branches']) : 'Unlimited';
            return $plan;
        }, $plans);
        
        Response::json($mapped);
    }

    // POST /super-admin/api/plans
    public function createPlan(Request $request): void
    {
        $data = $request->only(['name', 'price_monthly', 'max_branches', 'is_active']);
        if (empty($data['name']) || !isset($data['price_monthly'])) {
            Response::validationError(['name' => 'Name and price are required.']);
        }
        
        $features = ['max_branches' => (int)($data['max_branches'] ?? 1)];
        $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

        $id = $this->db->insert(
            'INSERT INTO subscription_plans (name, price, features, is_active) VALUES (?, ?, ?, ?)',
            [trim($data['name']), (float) $data['price_monthly'], json_encode($features), $isActive]
        );
        
        Response::json(['id' => $id], 201);
    }

    // PATCH /super-admin/api/plans/:id
    public function updatePlan(Request $request, array $params): void
    {
        $data = $request->only(['price_monthly', 'max_branches', 'is_active']);
        $plan = $this->db->row('SELECT id, features FROM subscription_plans WHERE id = ?', [(int) $params['id']]);
        if (!$plan) {
            Response::notFound('Plan not found.');
        }

        $setClauses = [];
        $setParams  = [];
        
        if (isset($data['price_monthly'])) {
            $setClauses[] = 'price = ?';
            $setParams[] = (float) $data['price_monthly'];
        }
        
        if (isset($data['max_branches'])) {
            $features = json_decode($plan['features'], true) ?: [];
            $features['max_branches'] = (int) $data['max_branches'];
            $setClauses[] = 'features = ?';
            $setParams[] = json_encode($features);
        }
        
        if (isset($data['is_active'])) {
            $setClauses[] = 'is_active = ?';
            $setParams[] = (int) $data['is_active'];
        }

        if ($setClauses) {
            $setParams[] = $plan['id'];
            $this->db->execute('UPDATE subscription_plans SET ' . implode(', ', $setClauses) . ' WHERE id = ?', $setParams);
        }

        Response::json(['message' => 'Plan updated.']);
    }

    // GET /super-admin/api/audit
    public function audit(Request $request): void
    {
        $page    = max(1, (int) $request->query('page', 1));
        $perPage = 100;
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($pid = (int) $request->query('pharmacy_id', 0)) {
            $where[]              = 'al.pharmacy_id = :pharmacy_id';
            $params['pharmacy_id'] = $pid;
        }
        if ($action = $request->query('action')) {
            $where[]           = 'al.action LIKE :action';
            $params['action']  = '%' . $action . '%';
        }

        $whereClause = implode(' AND ', $where);
        $total       = (int) $this->db->value("SELECT COUNT(*) FROM audit_logs al WHERE {$whereClause}", $params);

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $rows = $this->db->rows(
            "SELECT al.*, p.name AS pharmacy_name, u.name AS user_name
             FROM audit_logs al
             LEFT JOIN pharmacies p ON p.id = al.pharmacy_id
             LEFT JOIN users u ON u.id = al.user_id
             WHERE {$whereClause}
             ORDER BY al.created_at DESC
             LIMIT :limit OFFSET :offset",
            $params
        );

        Response::json(['data' => $rows, 'total' => $total, 'page' => $page]);
    }
}
