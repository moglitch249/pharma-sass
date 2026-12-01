<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Authentication & Tenant Context.
 *
 * Responsibilities:
 *   - Start and configure the PHP session.
 *   - Expose the currently authenticated user (tenant-scoped).
 *   - Provide the tenant context (pharmacy_id) derived from the user record.
 *   - Manage login / logout lifecycle.
 *
 * Design rules:
 *   - pharmacy_id is ALWAYS taken from the authenticated user record,
 *     never from frontend input.
 *   - Super admin context is entirely separate — use Auth::superAdmin().
 */
final class Auth
{
    private static bool $started = false;

    /** Full user row from the DB, loaded once per request. */
    private static ?array $user = null;

    /** Full super_admin row, loaded once per request. */
    private static ?array $superAdmin = null;

    // -----------------------------------------------------------
    // Session bootstrap (call once at application start)
    // -----------------------------------------------------------

    public static function start(array $sessionConfig): void
    {
        if (self::$started) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime', (string) ($sessionConfig['lifetime'] * 60));

        if ($sessionConfig['secure']) {
            ini_set('session.cookie_secure', '1');
        }

        session_name('pharmacy_session');
        session_start();

        self::$started = true;
    }

    // -----------------------------------------------------------
    // Tenant user auth
    // -----------------------------------------------------------

    /**
     * Returns the current authenticated user or null.
     * Caller must provide a DB lookup callback to avoid circular dependency.
     */
    public static function user(callable $loader = null): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        $userId = $_SESSION['user_id'] ?? null;
        if ($userId === null || $loader === null) {
            return null;
        }

        $user = $loader((int) $userId);

        // Validate the session is still coherent.
        if (!$user || $user['status'] !== 'active') {
            self::logout();
            return null;
        }

        self::$user = $user;
        return self::$user;
    }

    /**
     * The current pharmacy_id, always derived from the authenticated user.
     * Never use a client-supplied pharmacy_id.
     */
    public static function pharmacyId(): ?int
    {
        return isset(self::$user['pharmacy_id'])
            ? (int) self::$user['pharmacy_id']
            : null;
    }

    /**
     * The current branch_id from the authenticated user (may be null).
     */
    public static function branchId(): ?int
    {
        $bid = self::$user['branch_id'] ?? null;
        return $bid !== null ? (int) $bid : null;
    }

    /**
     * Log in a tenant user. Regenerates session ID to prevent fixation.
     */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id']     = $user['id'];
        $_SESSION['pharmacy_id'] = $user['pharmacy_id']; // Redundant mirror, kept for quick checks only.
        $_SESSION['logged_in_at'] = time();
        self::$user = $user;
    }

    /**
     * Destroy the tenant session.
     */
    public static function logout(): void
    {
        self::$user = null;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    public static function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    // -----------------------------------------------------------
    // Super Admin auth (completely separate context)
    // -----------------------------------------------------------

    public static function superAdmin(callable $loader = null): ?array
    {
        if (self::$superAdmin !== null) {
            return self::$superAdmin;
        }

        $adminId = $_SESSION['super_admin_id'] ?? null;
        if ($adminId === null || $loader === null) {
            return null;
        }

        self::$superAdmin = $loader((int) $adminId);
        return self::$superAdmin;
    }

    public static function loginSuperAdmin(array $admin): void
    {
        session_regenerate_id(true);
        $_SESSION['super_admin_id'] = $admin['id'];
        self::$superAdmin = $admin;
    }

    public static function logoutSuperAdmin(): void
    {
        self::$superAdmin = null;
        unset($_SESSION['super_admin_id']);
    }

    public static function isSuperAdmin(): bool
    {
        return isset($_SESSION['super_admin_id']);
    }

    // -----------------------------------------------------------
    // Permission check (delegates to user's role_permissions)
    // -----------------------------------------------------------

    /**
     * Check if the current user has a given permission.
     * The permissions array must be pre-loaded by the application.
     */
    public static function can(string $permission): bool
    {
        $perms = $_SESSION['permissions'] ?? [];
        return in_array($permission, $perms, true);
    }

    public static function setPermissions(array $permissions): void
    {
        $_SESSION['permissions'] = $permissions;
    }
}
