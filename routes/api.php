<?php

declare(strict_types=1);

/**
 * API Routes.
 *
 * Variables available in this file (injected by App::run()):
 *   $router — Router instance
 *   $db     — Database instance
 *   $app    — App instance
 *
 * Middleware identifiers:
 *   $auth      — Requires authenticated tenant user
 *   $superAuth — Requires authenticated super admin
 *
 * Authorization middleware is built inline as closures for now.
 * If the middleware list grows, extract to app/Core/Middleware.php.
 */

use App\Core\Auth;
use App\Core\Response;
use App\Core\Security;
use App\Modules;

// -----------------------------------------------------------
// Middleware factories
// -----------------------------------------------------------

$auth = function ($request, $params) use ($db): void {
    if (!Auth::check()) {
        Response::unauthorized();
    }

    $user = Auth::user(fn(int $id) => $db->row(
        'SELECT u.*, r.name as role_name
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? AND u.status = ?',
        [$id, 'active']
    ));

    if (!$user) {
        Response::unauthorized();
    }

    $permissions = $db->rows(
        'SELECT p.name FROM permissions p
         JOIN role_permissions rp ON rp.permission_id = p.id
         WHERE rp.role_id = ?',
        [$user['role_id']]
    );
    Auth::setPermissions(array_column($permissions, 'name'));
};

$can = fn(string $permission) => function ($request, $params) use ($permission): void {
    if (!Auth::can($permission)) {
        Response::forbidden("Permission required: {$permission}");
    }
};

$superAuth = function ($request, $params) use ($db): void {
    if (!Auth::isSuperAdmin()) {
        Response::forbidden('Super admin access required.');
    }
    Auth::superAdmin(fn(int $id) => $db->row(
        'SELECT * FROM super_admins WHERE id = ?',
        [$id]
    ));
};

// -----------------------------------------------------------
// Public routes (no auth)
// -----------------------------------------------------------

$router->post('/api/auth/login',         [Modules\Auth::class, 'login']);
$router->post('/api/auth/logout',        [Modules\Auth::class, 'logout']);
$router->post('/api/auth/password-reset',[Modules\Auth::class, 'requestPasswordReset']);

// -----------------------------------------------------------
// Authenticated tenant routes
// -----------------------------------------------------------

$router->group('/api', [$auth], function ($router) use ($can) {

    // Auth
    $router->get('/auth/me',    [Modules\Auth::class, 'me']);

    // Products
    $router->get   ('/products/search',[Modules\Products::class, 'search'], [$can('products.view')]);
    $router->get   ('/products',       [Modules\Products::class, 'index'],  [$can('products.view')]);
    $router->post  ('/products',       [Modules\Products::class, 'create'], [$can('products.create')]);
    $router->get   ('/products/:id',   [Modules\Products::class, 'show'],   [$can('products.view')]);
    $router->patch ('/products/:id',   [Modules\Products::class, 'update'], [$can('products.update')]);
    $router->delete('/products/:id',   [Modules\Products::class, 'delete'], [$can('products.delete')]);

    // Inventory
    $router->get ('/inventory',            [Modules\Inventory::class, 'index'],    [$can('inventory.view')]);
    $router->post('/inventory/adjust',     [Modules\Inventory::class, 'adjust'],   [$can('inventory.adjust')]);
    $router->post('/inventory/transfer',   [Modules\Inventory::class, 'transfer'], [$can('inventory.transfer')]);

    // Sales
    $router->post('/sales',          [Modules\Sales::class, 'create'],       [$can('sales.create')]);
    $router->get ('/sales',          [Modules\Sales::class, 'index'],        [$can('sales.view')]);
    $router->get ('/sales/:id',      [Modules\Sales::class, 'show'],         [$can('sales.view')]);
    $router->post('/sales/:id/refund',[Modules\Sales::class, 'refund'],      [$can('sales.refund')]);
    $router->post('/sales/:id/cancel',[Modules\Sales::class, 'cancel'],      [$can('sales.cancel')]);

    // Returns
    $router->get('/returns', [Modules\Returns::class, 'index'], [$can('sales.view')]);

    // Accounting
    $router->get ('/accounting/accounts', [Modules\Accounting::class, 'getAccounts'], [$can('reports.view')]);
    $router->post('/accounting/accounts', [Modules\Accounting::class, 'createAccount'], [$can('reports.view')]);
    $router->get ('/accounting/journals', [Modules\Accounting::class, 'getJournals'], [$can('reports.view')]);
    $router->post('/accounting/journals', [Modules\Accounting::class, 'createJournal'], [$can('reports.view')]);

    // Customers
    $router->get  ('/customers',      [Modules\Customers::class, 'index'],   [$can('customers.view')]);
    $router->post ('/customers',      [Modules\Customers::class, 'create'],  [$can('customers.create')]);
    $router->get  ('/customers/:id',  [Modules\Customers::class, 'show'],    [$can('customers.view')]);
    $router->patch('/customers/:id',  [Modules\Customers::class, 'update'],  [$can('customers.update')]);

    // Suppliers & Purchases
    $router->get  ('/suppliers',           [Modules\Suppliers::class, 'index']);
    $router->post ('/suppliers',           [Modules\Suppliers::class, 'create']);
    $router->get  ('/suppliers/:id',       [Modules\Suppliers::class, 'show']);
    $router->post ('/suppliers/:id/pay',   [Modules\Suppliers::class, 'payment']);
    $router->get  ('/purchase-orders',     [Modules\Suppliers::class, 'orders']);
    $router->post ('/purchase-orders',     [Modules\Suppliers::class, 'createOrder']);
    $router->patch('/purchase-orders/:id', [Modules\Suppliers::class, 'receiveOrder']);

    // Users & Roles
    $router->get  ('/users',         [Modules\Users::class, 'index'],        [$can('employees.view')]);
    $router->post ('/users',         [Modules\Users::class, 'create'],       [$can('employees.manage')]);
    $router->patch('/users/:id',     [Modules\Users::class, 'update'],       [$can('employees.manage')]);
    $router->post ('/users/:id/reset-password', [Modules\Users::class, 'resetPassword'], [$can('employees.manage')]);
    $router->delete('/users/:id',    [Modules\Users::class, 'deactivate'],   [$can('employees.manage')]);
    $router->get  ('/roles',         [Modules\Users::class, 'roles'],        [$can('employees.manage')]);
    $router->post ('/roles',         [Modules\Users::class, 'createRole'],   [$can('employees.manage')]);

    // Reports
    $router->get('/reports/dashboard',  [Modules\Reports::class, 'dashboard'],      [$can('reports.view')]);
    $router->get('/reports/sales',      [Modules\Reports::class, 'sales'],          [$can('reports.view')]);
    $router->get('/reports/inventory',  [Modules\Reports::class, 'inventory'],      [$can('reports.view')]);
    $router->get('/reports/customers',  [Modules\Reports::class, 'customers'],      [$can('reports.view')]);
    $router->get('/reports/financial',  [Modules\Reports::class, 'financial'],      [$can('reports.view_profit')]);
    $router->post('/reports/export',    [Modules\Reports::class, 'export'],         [$can('reports.view')]);

    // Settings (Pharmacy-level)
    $router->get ('/settings',          [Modules\Pharmacy::class, 'settings'],      [$can('settings.manage')]);
    $router->patch('/settings',         [Modules\Pharmacy::class, 'updateSettings'],[$can('settings.manage')]);
    $router->get ('/settings/loyalty',  [Modules\Pharmacy::class, 'loyaltySettings'],[$can('settings.manage')]);
    $router->patch('/settings/loyalty', [Modules\Pharmacy::class, 'updateLoyalty'], [$can('settings.manage')]);
    $router->get ('/settings/discounts',[Modules\Pharmacy::class, 'discountRules'], [$can('settings.manage')]);
    $router->post('/settings/discounts',[Modules\Pharmacy::class, 'createDiscountRule'],[$can('settings.manage')]);
    $router->delete('/settings/discounts/:id',[Modules\Pharmacy::class, 'deleteDiscountRule'],[$can('settings.manage')]);

    // Expenses
    $router->get ('/expenses',          [Modules\Expenses::class, 'index']);
    $router->post('/expenses',          [Modules\Expenses::class, 'create']);

    // Notifications
    $router->get ('/notifications',     [Modules\Notifications::class, 'index']);
    $router->patch('/notifications/:id',[Modules\Notifications::class, 'markRead']);
});

// -----------------------------------------------------------
// Super Admin routes
// -----------------------------------------------------------

// Public Super Admin routes
$router->post('/super-admin/api/auth/login', [Modules\SuperAdmin::class, 'login']);

$router->group('/super-admin/api', [$superAuth], function ($router) {
    $router->get ('/dashboard',      [Modules\SuperAdmin::class, 'dashboard']);
    $router->get ('/pharmacies',     [Modules\SuperAdmin::class, 'pharmacies']);
    $router->post('/pharmacies',     [Modules\SuperAdmin::class, 'createPharmacy']);
    $router->get ('/pharmacies/:id', [Modules\SuperAdmin::class, 'pharmacyDetail']);
    $router->patch('/pharmacies/:id',[Modules\SuperAdmin::class, 'updatePharmacy']);
    $router->post('/pharmacies/:id/reset-owner', [Modules\SuperAdmin::class, 'resetOwnerPassword']);
    $router->get ('/subscriptions',  [Modules\SuperAdmin::class, 'subscriptions']);
    $router->get ('/plans',          [Modules\SuperAdmin::class, 'plans']);
    $router->post('/plans',          [Modules\SuperAdmin::class, 'createPlan']);
    $router->patch('/plans/:id',     [Modules\SuperAdmin::class, 'updatePlan']);
    $router->get ('/audit',          [Modules\SuperAdmin::class, 'audit']);
    $router->post('/auth/logout',    [Modules\SuperAdmin::class, 'logout']);
});





