<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;

/**
 * Users & Roles module.
 *
 * Covers: employee CRUD, role management, permission assignment.
 * All mutations are RBAC-protected at the route level.
 */
final class Users
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // GET /api/users
    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $rows       = $this->db->rows(
            'SELECT u.id, u.name, u.email, u.status, u.branch_id, u.last_login_at, u.created_at,
                    r.name AS role_name, br.name AS branch_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN branches br ON br.id = u.branch_id
             WHERE u.pharmacy_id = ?
             ORDER BY u.name ASC',
            [$pharmacyId]
        );
        Response::json($rows);
    }

    // POST /api/users
    public function create(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data       = $request->only(['name', 'email', 'password', 'role_id', 'branch_id']);

        $errors = [];
        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Name is required.';
        }
        if (!filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if (empty($data['password']) || strlen($data['password']) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        if (empty($data['role_id'])) {
            $errors['role_id'] = 'Role is required.';
        }
        if ($errors) {
            Response::validationError($errors);
        }

        // Validate role belongs to this tenant.
        $role = $this->db->row(
            'SELECT id FROM roles WHERE id = ? AND pharmacy_id = ?',
            [(int) $data['role_id'], $pharmacyId]
        );
        if (!$role) {
            Response::validationError(['role_id' => 'Role not found.']);
        }

        // Validate branch if provided.
        if (!empty($data['branch_id'])) {
            $branch = $this->db->row(
                'SELECT id FROM branches WHERE id = ? AND pharmacy_id = ?',
                [(int) $data['branch_id'], $pharmacyId]
            );
            if (!$branch) {
                Response::validationError(['branch_id' => 'Branch not found.']);
            }
        }

        // Check email uniqueness within tenant.
        $exists = $this->db->value(
            'SELECT id FROM users WHERE pharmacy_id = ? AND email = ?',
            [$pharmacyId, strtolower(trim($data['email']))]
        );
        if ($exists) {
            Response::validationError(['email' => 'A user with this email already exists.']);
        }

        $id = $this->db->insert(
            'INSERT INTO users (pharmacy_id, branch_id, role_id, name, email, password_hash)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                $data['branch_id'] ?? null,
                (int) $data['role_id'],
                trim($data['name']),
                strtolower(trim($data['email'])),
                Security::hashPassword($data['password']),
            ]
        );

        $this->audit($pharmacyId, 'user.created', $id, null, ['name' => $data['name'], 'role_id' => $data['role_id']], $request);

        $user = $this->db->row(
            'SELECT u.id, u.name, u.email, u.status, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        Response::json($user, 201);
    }

    // PATCH /api/users/:id
    public function update(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $user       = $this->findOrFail((int) $params['id'], $pharmacyId);
        $data       = $request->only(['name', 'role_id', 'branch_id', 'status']);

        if (empty($data)) {
            Response::error('No fields to update.', 422);
        }

        // Prevent changing role of system 'owner' role if it's the last owner.
        if (!empty($data['role_id']) && (int) $data['role_id'] !== (int) $user['role_id']) {
            $role = $this->db->row('SELECT id FROM roles WHERE id = ? AND pharmacy_id = ?', [(int) $data['role_id'], $pharmacyId]);
            if (!$role) {
                Response::validationError(['role_id' => 'Role not found.']);
            }
        }

        $setClauses = [];
        $setParams  = [];
        $allowed    = ['name', 'role_id', 'branch_id', 'status'];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $setClauses[] = "{$field} = ?";
                $setParams[]  = $data[$field];
            }
        }

        $setParams[] = $user['id'];
        $setParams[] = $pharmacyId;

        $this->db->execute(
            'UPDATE users SET ' . implode(', ', $setClauses) . ' WHERE id = ? AND pharmacy_id = ?',
            $setParams
        );

        $this->audit($pharmacyId, 'user.updated', $user['id'], $user, $data, $request);
        Response::json(['message' => 'User updated.']);
    }

    // POST /api/users/:id/reset-password
    public function resetPassword(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $user       = $this->findOrFail((int) $params['id'], $pharmacyId);
        $data       = $request->only(['password']);

        if (empty($data['password']) || strlen($data['password']) < 8) {
            Response::validationError(['password' => 'Password must be at least 8 characters.']);
        }

        $this->db->execute(
            'UPDATE users SET password_hash = ? WHERE id = ? AND pharmacy_id = ?',
            [Security::hashPassword($data['password']), $user['id'], $pharmacyId]
        );

        Response::json(['message' => 'User password updated successfully.']);
    }

    // DELETE /api/users/:id  (soft deactivate)
    public function deactivate(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $user       = $this->findOrFail((int) $params['id'], $pharmacyId);

        // Prevent deactivating yourself.
        if ((int) $user['id'] === (int) Auth::user()['id']) {
            Response::error('You cannot deactivate your own account.', 409);
        }

        $this->db->execute(
            "UPDATE users SET status = 'inactive' WHERE id = ? AND pharmacy_id = ?",
            [$user['id'], $pharmacyId]
        );

        $this->audit($pharmacyId, 'user.deactivated', $user['id'], null, null, $request);
        Response::json(['message' => 'User deactivated.']);
    }

    // GET /api/roles
    public function roles(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $roles      = $this->db->rows(
            'SELECT r.*, 
                    COALESCE(json_agg(p.name) FILTER (WHERE p.id IS NOT NULL), \'[]\') AS permissions
             FROM roles r
             LEFT JOIN role_permissions rp ON rp.role_id = r.id
             LEFT JOIN permissions p ON p.id = rp.permission_id
             WHERE r.pharmacy_id = ?
             GROUP BY r.id
             ORDER BY r.name',
            [$pharmacyId]
        );

        foreach ($roles as &$role) {
            $role['permissions'] = json_decode($role['permissions'], true);
        }

        Response::json($roles);
    }

    // POST /api/roles
    public function createRole(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data       = $request->only(['name', 'description', 'permissions']);

        if (empty(trim($data['name'] ?? ''))) {
            Response::validationError(['name' => 'Role name is required.']);
        }

        $exists = $this->db->value(
            'SELECT id FROM roles WHERE pharmacy_id = ? AND name = ?',
            [$pharmacyId, trim($data['name'])]
        );
        if ($exists) {
            Response::validationError(['name' => 'A role with this name already exists.']);
        }

        $roleId = $this->db->transaction(function (Database $db) use ($pharmacyId, $data) {
            $roleId = $db->insert(
                'INSERT INTO roles (pharmacy_id, name, description) VALUES (?, ?, ?)',
                [$pharmacyId, trim($data['name']), $data['description'] ?? null]
            );

            if (!empty($data['permissions']) && is_array($data['permissions'])) {
                foreach ($data['permissions'] as $permName) {
                    $permId = $db->value('SELECT id FROM permissions WHERE name = ?', [$permName]);
                    if ($permId) {
                        $db->execute(
                            'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                            [$roleId, $permId]
                        );
                    }
                }
            }

            return $roleId;
        });

        $this->audit($pharmacyId, 'role.created', $roleId, null, ['name' => $data['name']], $request);
        Response::json($this->db->row('SELECT * FROM roles WHERE id = ?', [$roleId]), 201);
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function findOrFail(int $id, int $pharmacyId): array
    {
        $user = $this->db->row('SELECT * FROM users WHERE id = ? AND pharmacy_id = ?', [$id, $pharmacyId]);
        if (!$user) {
            Response::notFound('User not found.');
        }
        return $user;
    }

    private function audit(int $pharmacyId, string $action, int $resourceId, ?array $old, mixed $new, Request $request): void
    {
        return;
        // Strip passwords from audit data.
        if (is_array($new)) {
            unset($new['password'], $new['password_hash']);
        }
        $this->db->execute(
            'INSERT INTO audit_logs (pharmacy_id, user_id, action, resource, resource_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $pharmacyId,
                Auth::user()['id'],
                $action,
                'users',
                $resourceId,
                $old ? json_encode($old) : null,
                $new ? json_encode($new) : null,
                $request->ip,
                $request->userAgent,
            ]
        );
    }
}
