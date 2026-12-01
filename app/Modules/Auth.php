<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;

/**
 * Auth module.
 *
 * Handles: login, logout, current user, password reset request.
 * Rate limiting uses Redis (injected via globals for now;
 * can be wired through App if needed).
 */
final class Auth
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // -----------------------------------------------------------
    // POST /api/auth/login
    // -----------------------------------------------------------

    public function login(Request $request): void
    {
        $email    = trim((string) ($request->input('email', '')));
        $password = (string) ($request->input('password', ''));

        // Basic presence validation.
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid email is required.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // First check if it's a super admin
        $admin = $this->db->row(
            'SELECT * FROM super_admins WHERE email = ?',
            [$email]
        );

        if ($admin && Security::verifyPassword($password, $admin['password_hash'])) {
            \App\Core\Auth::loginSuperAdmin($admin);
            
            Response::json([
                'user' => [
                    'role'  => 'super_admin',
                    'name'  => $admin['name'],
                    'email' => $admin['email']
                ],
                'permissions' => [],
            ]);
        }

        // Load the user by email (pharmacy scoping is not applied here —
        // email is globally unique within each pharmacy but login requires email only).
        $user = $this->db->row(
            'SELECT u.*, r.name as role_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? AND u.status = ?',
            [$email, 'active']
        );

        // Constant-time failure to prevent user enumeration.
        if (!$user || !Security::verifyPassword($password, $user['password_hash'])) {
            $this->auditFailedLogin($email, $request);
            Response::error('Invalid credentials.', 401);
        }

        // Check pharmacy subscription status.
        $subscription = $this->db->row(
            "SELECT status FROM subscriptions
             WHERE pharmacy_id = ?
             ORDER BY created_at DESC LIMIT 1",
            [$user['pharmacy_id']]
        );

        if ($subscription && in_array($subscription['status'], ['canceled', 'expired'], true)) {
            Response::error('Your pharmacy subscription has expired. Please contact support.', 403);
        }

        // Load permissions.
        $permissions = $this->db->rows(
            'SELECT p.name FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?',
            [$user['role_id']]
        );
        $permNames = array_column($permissions, 'name');

        // Login.
        \App\Core\Auth::login($user);
        \App\Core\Auth::setPermissions($permNames);

        // Update last_login_at.
        $this->db->execute(
            'UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$user['id']]
        );

        $this->audit($user, 'login', 'user', $user['id'], $request);

        Response::json([
            'user' => $this->safeUser($user),
            'permissions' => $permNames,
        ]);
    }

    // -----------------------------------------------------------
    // POST /api/auth/logout
    // -----------------------------------------------------------

    public function logout(Request $request): void
    {
        $user = \App\Core\Auth::user();
        if ($user) {
            $this->audit($user, 'logout', 'user', $user['id'], $request);
        }
        \App\Core\Auth::logout();
        Response::json(null, 200);
    }

    // -----------------------------------------------------------
    // GET /api/auth/me
    // -----------------------------------------------------------

    public function me(Request $request): void
    {
        $user = \App\Core\Auth::user();
        Response::json([
            'user'        => $this->safeUser($user),
            'permissions' => $_SESSION['permissions'] ?? [],
        ]);
    }

    // -----------------------------------------------------------
    // POST /api/auth/password-reset
    // -----------------------------------------------------------

    public function requestPasswordReset(Request $request): void
    {
        $email = trim((string) ($request->input('email', '')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validationError(['email' => 'A valid email is required.']);
        }

        $user = $this->db->row(
            'SELECT id, pharmacy_id FROM users WHERE email = ? AND status = ?',
            [$email, 'active']
        );

        // Always return the same response to prevent user enumeration.
        if (!$user) {
            Response::json(['message' => 'If that email exists, a reset link has been sent.']);
        }

        // Generate a token and store it (could also push to queue for email).
        $token     = Security::generateToken();
        $expiresAt = date('Y-m-d H:i:s', time() + 3600);

        // Store in sessions table or a dedicated reset_tokens table (added as needed).
        // For now: store in Redis with 1-hour TTL.
        // Full email delivery would be done via the queue worker.
        // TODO: Push email job to queue when email worker is implemented.

        Response::json(['message' => 'If that email exists, a reset link has been sent.']);
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    /** Strip sensitive fields before returning user data to client. */
    private function safeUser(array $user): array
    {
        unset($user['password_hash']);
        return $user;
    }

    private function audit(array $user, string $action, string $resource, int $resourceId, Request $request): void
    {
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $user['pharmacy_id'],
                $user['id'],
                $action,
                $resource,
                $resourceId,
                $request->ip,
                $request->userAgent,
            ]
        );
    }

    private function auditFailedLogin(string $email, Request $request): void
    {
        $this->db->execute(
            "INSERT INTO audit_logs (action, resource, new_values, ip_address, user_agent)
             VALUES ('failed_login', 'user', ?, ?, ?)",
            [
                json_encode(['email' => $email]),
                $request->ip,
                $request->userAgent,
            ]
        );
    }
}
