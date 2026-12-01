-- ============================================================
-- Migration: 001_initial_schema.sql
-- Description: Complete initial schema for Pharmacy SaaS
-- ============================================================

-- ============================================================
-- 1. SYSTEM
-- ============================================================

CREATE TABLE super_admins (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(255) NOT NULL,
    email         VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE migrations (
    version    VARCHAR(255) PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- 2. SAAS
-- ============================================================

CREATE TABLE subscription_plans (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL UNIQUE,
    price      NUMERIC(15, 4) NOT NULL,
    -- {"max_users":5,"max_branches":1,"api_access":false,"advanced_reports":false}
    features   JSON NOT NULL DEFAULT '{}',
    is_active  BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (price >= 0)
);

CREATE TABLE pharmacies (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(255) NOT NULL,
    -- URL-safe unique identifier e.g. "al-noor-pharmacy"
    slug       VARCHAR(100) NOT NULL UNIQUE,
    status     VARCHAR(50) NOT NULL DEFAULT 'active',
    -- active | suspended | closed
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (status IN ('active', 'suspended', 'closed'))
);

CREATE TABLE subscriptions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    plan_id     INTEGER NOT NULL REFERENCES subscription_plans(id) ON DELETE RESTRICT,
    starts_at   TIMESTAMP NOT NULL,
    ends_at     TIMESTAMP NOT NULL,
    status      VARCHAR(50) NOT NULL DEFAULT 'trialing',
    -- active | trialing | past_due | grace_period | canceled | expired
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (status IN ('active', 'trialing', 'past_due', 'grace_period', 'canceled', 'expired')),
    CHECK (ends_at > starts_at)
);

CREATE TABLE subscription_payments (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id     INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    subscription_id INTEGER NOT NULL REFERENCES subscriptions(id) ON DELETE RESTRICT,
    amount          NUMERIC(15, 4) NOT NULL,
    status          VARCHAR(50) NOT NULL,
    -- success | failed | refunded
    paid_at         TIMESTAMP,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0),
    CHECK (status IN ('success', 'failed', 'refunded'))
);

-- ============================================================
-- 3. ORGANIZATION
-- ============================================================

CREATE TABLE branches (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    name        VARCHAR(255) NOT NULL,
    location    TEXT,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- System-level permission constants seeded at startup. Not per-tenant.
CREATE TABLE permissions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    description TEXT
);

-- Per-tenant roles. Each pharmacy defines its own role set.
CREATE TABLE roles (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE CASCADE,
    name        VARCHAR(100) NOT NULL,
    description TEXT,
    -- System roles (e.g., 'owner') cannot be deleted or have permissions stripped.
    is_system   BOOLEAN NOT NULL DEFAULT FALSE,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, name)
);

CREATE TABLE role_permissions (
    role_id       INTEGER NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    permission_id INTEGER NOT NULL REFERENCES permissions(id) ON DELETE CASCADE,
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id   INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- NULL = user not tied to a specific branch (owner, manager)
    branch_id     INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    role_id       INTEGER NOT NULL REFERENCES roles(id) ON DELETE RESTRICT,
    name          VARCHAR(255) NOT NULL,
    email         VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status        VARCHAR(50) NOT NULL DEFAULT 'active',
    -- active | inactive | suspended
    last_login_at TIMESTAMP,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, email),
    CHECK (status IN ('active', 'inactive', 'suspended'))
);

-- ============================================================
-- 4. CATALOG
-- ============================================================

CREATE TABLE categories (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE CASCADE,
    name        VARCHAR(255) NOT NULL,
    UNIQUE (pharmacy_id, name)
);

CREATE TABLE products (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id     INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    category_id     INTEGER REFERENCES categories(id) ON DELETE SET NULL,
    name            VARCHAR(255) NOT NULL,
    scientific_name VARCHAR(255),
    -- Primary barcode at product level. Per-unit barcodes are in product_units.
    barcode         VARCHAR(255),
    sku             VARCHAR(255),
    manufacturer    VARCHAR(255),
    active_ingredient VARCHAR(255),
    description     TEXT,
    is_prescription BOOLEAN NOT NULL DEFAULT FALSE,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    -- Indivisible base unit. All inventory quantities stored in this unit.
    base_unit_name  VARCHAR(50) NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, barcode),
    UNIQUE (pharmacy_id, sku)
);

-- Defines sellable units with their conversion to the base unit.
-- Example: if base_unit='Tablet', then Strip has factor=5, Box has factor=20.
CREATE TABLE product_units (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id       INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE CASCADE,
    product_id        INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
    name              VARCHAR(50) NOT NULL,
    -- How many base units are in this unit. NUMERIC to support non-integer factors.
    conversion_factor NUMERIC(10, 4) NOT NULL,
    barcode           VARCHAR(255),
    -- Current selling price. sale_items.unit_price holds the historical snapshot.
    price             NUMERIC(15, 4),
    UNIQUE (product_id, name),
    CHECK (conversion_factor > 0),
    CHECK (price IS NULL OR price >= 0)
);

-- ============================================================
-- 5. PURCHASING
-- ============================================================

CREATE TABLE suppliers (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    name        VARCHAR(255) NOT NULL,
    phone       VARCHAR(50),
    email       VARCHAR(255),
    address     TEXT,
    -- Cached outstanding balance. Source of truth: supplier_payments.
    balance     NUMERIC(15, 4) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE purchase_orders (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id  INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- SET NULL: branch deletion does not erase purchase history.
    branch_id    INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    supplier_id  INTEGER NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT,
    user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    status       VARCHAR(50) NOT NULL DEFAULT 'pending',
    -- pending | received | partially_received | cancelled
    total_amount NUMERIC(15, 4) NOT NULL,
    notes        TEXT,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (total_amount >= 0),
    CHECK (status IN ('pending', 'received', 'partially_received', 'cancelled'))
);

CREATE TABLE purchase_items (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id       INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    purchase_order_id INTEGER NOT NULL REFERENCES purchase_orders(id) ON DELETE RESTRICT,
    product_id        INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    -- NULL = base unit purchased directly.
    unit_id           INTEGER REFERENCES product_units(id) ON DELETE RESTRICT,
    quantity          INTEGER NOT NULL,
    -- Pre-calculated: quantity * conversion_factor. Stored for integrity.
    base_quantity     INTEGER NOT NULL,
    unit_price        NUMERIC(15, 4) NOT NULL,
    subtotal          NUMERIC(15, 4) NOT NULL,
    CHECK (quantity > 0),
    CHECK (base_quantity > 0),
    CHECK (unit_price >= 0)
);

-- Ledger for payments made to suppliers.
CREATE TABLE supplier_payments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    supplier_id INTEGER NOT NULL REFERENCES suppliers(id) ON DELETE RESTRICT,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    amount      NUMERIC(15, 4) NOT NULL,
    method      VARCHAR(50) NOT NULL,
    -- cash | transfer | check
    notes       TEXT,
    paid_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0),
    CHECK (method IN ('cash', 'transfer', 'check'))
);

-- ============================================================
-- 6. INVENTORY
-- ============================================================

CREATE TABLE batches (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id    INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- SET NULL: branch deletion does not erase batch/stock history.
    branch_id      INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    product_id     INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    supplier_id    INTEGER REFERENCES suppliers(id) ON DELETE SET NULL,
    batch_number   VARCHAR(100) NOT NULL,
    -- Price per BASE UNIT at time of purchase.
    purchase_price NUMERIC(15, 4) NOT NULL,
    expiry_date    DATE NOT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, product_id, batch_number),
    CHECK (purchase_price >= 0)
);

-- Current stock per (branch, batch). Fast-read projection.
-- Source of truth for stock levels is inventory_movements.
-- quantity is in BASE UNITS. CHECK >= 0 enforced at application level before commit.
CREATE TABLE inventory (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    branch_id   INTEGER NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
    product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    batch_id    INTEGER NOT NULL REFERENCES batches(id) ON DELETE RESTRICT,
    quantity    INTEGER NOT NULL DEFAULT 0,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (branch_id, batch_id),
    CHECK (quantity >= 0)
);

CREATE TABLE inventory_movements (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id    INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- SET NULL: branch deletion preserves movement ledger.
    branch_id      INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    product_id     INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    batch_id       INTEGER NOT NULL REFERENCES batches(id) ON DELETE RESTRICT,
    type           VARCHAR(50) NOT NULL,
    -- purchase | sale | return | adjustment | damaged | expired | transfer_in | transfer_out
    -- Positive = stock in. Negative = stock out.
    quantity       INTEGER NOT NULL,
    reference_type VARCHAR(50),
    -- sale | purchase_order | return | adjustment
    reference_id   INTEGER,
    user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
    notes          TEXT,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (quantity != 0),
    CHECK (type IN ('purchase','sale','return','adjustment','damaged','expired','transfer_in','transfer_out'))
);

-- ============================================================
-- 7. CUSTOMERS
-- ============================================================

CREATE TABLE customers (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id    INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    name           VARCHAR(255) NOT NULL,
    phone          VARCHAR(50) NOT NULL,
    -- Cached. DO NOT use for discount calculation. Use customer_spending_ledger.
    total_spending NUMERIC(15, 4) NOT NULL DEFAULT 0,
    -- Cached. DO NOT use for redemption. Use loyalty_transactions.
    loyalty_points INTEGER NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, phone),
    CHECK (total_spending >= 0),
    CHECK (loyalty_points >= 0)
);

-- Spending tiers defined per pharmacy. Used by DiscountService at checkout.
CREATE TABLE customer_discount_rules (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id         INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE CASCADE,
    name                VARCHAR(100) NOT NULL,
    min_spending        NUMERIC(15, 4) NOT NULL,
    discount_percentage NUMERIC(5, 2) NOT NULL,
    -- lifetime | monthly | yearly | rolling_days
    period_type         VARCHAR(50) NOT NULL DEFAULT 'lifetime',
    -- Only populated when period_type = 'rolling_days'
    period_days         INTEGER,
    CHECK (discount_percentage > 0 AND discount_percentage <= 100),
    CHECK (min_spending >= 0),
    CHECK (period_type IN ('lifetime', 'monthly', 'yearly', 'rolling_days')),
    CHECK (period_type != 'rolling_days' OR period_days IS NOT NULL)
);

-- Single config row per pharmacy. Controls all loyalty point behavior.
CREATE TABLE loyalty_settings (
    pharmacy_id           INTEGER PRIMARY KEY REFERENCES pharmacies(id) ON DELETE CASCADE,
    is_active             BOOLEAN NOT NULL DEFAULT FALSE,
    -- e.g., 100 = every 100 currency spent earns 1 point
    spending_per_point    NUMERIC(15, 4) NOT NULL,
    -- e.g., 1 = 1 point is worth 1 currency unit
    value_per_point       NUMERIC(15, 4) NOT NULL,
    min_redemption_points INTEGER NOT NULL DEFAULT 0,
    -- Max % of sale total redeemable as points. 0 = no cap.
    max_redemption_pct    NUMERIC(5, 2) NOT NULL DEFAULT 0,
    -- NULL = points never expire
    points_expiry_days    INTEGER,
    -- Whether discounted purchases still earn points
    earn_on_discounted    BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (spending_per_point > 0),
    CHECK (value_per_point > 0),
    CHECK (min_redemption_points >= 0),
    CHECK (max_redemption_pct >= 0 AND max_redemption_pct <= 100)
);

-- ============================================================
-- 8. SALES
-- ============================================================

CREATE TABLE sales (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id         INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- SET NULL: branch deletion does not erase sales history.
    branch_id           INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    -- SET NULL: customer deletion does not erase sales history.
    customer_id         INTEGER REFERENCES customers(id) ON DELETE SET NULL,
    -- SET NULL: user deletion does not erase sales history.
    user_id             INTEGER REFERENCES users(id) ON DELETE SET NULL,
    invoice_number      VARCHAR(100) NOT NULL,
    subtotal            NUMERIC(15, 4) NOT NULL,
    -- Snapshot at time of sale. Never recalculated from live customer data.
    discount_percentage NUMERIC(5, 2) NOT NULL DEFAULT 0,
    discount_amount     NUMERIC(15, 4) NOT NULL DEFAULT 0,
    customer_tier       VARCHAR(100),
    loyalty_redeemed    NUMERIC(15, 4) NOT NULL DEFAULT 0,
    tax_amount          NUMERIC(15, 4) NOT NULL DEFAULT 0,
    total               NUMERIC(15, 4) NOT NULL,
    -- completed | cancelled | partially_refunded | fully_refunded
    status              VARCHAR(50) NOT NULL DEFAULT 'completed',
    -- unpaid | partially_paid | paid | refunded
    payment_status      VARCHAR(50) NOT NULL DEFAULT 'unpaid',
    notes               TEXT,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (pharmacy_id, invoice_number),
    CHECK (subtotal >= 0),
    CHECK (total >= 0),
    CHECK (discount_amount >= 0),
    CHECK (loyalty_redeemed >= 0),
    CHECK (tax_amount >= 0),
    CHECK (status IN ('completed','cancelled','partially_refunded','fully_refunded')),
    CHECK (payment_status IN ('unpaid','partially_paid','paid','refunded'))
);

CREATE TABLE sale_items (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id     INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    sale_id         INTEGER NOT NULL REFERENCES sales(id) ON DELETE RESTRICT,
    -- SET NULL: catalog cleanup does not corrupt invoice history.
    product_id      INTEGER REFERENCES products(id) ON DELETE SET NULL,
    batch_id        INTEGER REFERENCES batches(id) ON DELETE SET NULL,
    -- NULL = base unit sold directly.
    unit_id         INTEGER REFERENCES product_units(id) ON DELETE SET NULL,
    -- Snapshots at time of sale to preserve invoice integrity forever.
    product_name    VARCHAR(255) NOT NULL,
    unit_name       VARCHAR(50) NOT NULL,
    quantity        INTEGER NOT NULL,
    -- Stored explicitly to avoid recalculation on refund/report.
    base_quantity   INTEGER NOT NULL,
    unit_price      NUMERIC(15, 4) NOT NULL,
    discount_amount NUMERIC(15, 4) NOT NULL DEFAULT 0,
    subtotal        NUMERIC(15, 4) NOT NULL,
    CHECK (quantity > 0),
    CHECK (base_quantity > 0),
    CHECK (unit_price >= 0),
    CHECK (discount_amount >= 0),
    CHECK (subtotal >= 0)
);

CREATE TABLE payments (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    sale_id     INTEGER NOT NULL REFERENCES sales(id) ON DELETE RESTRICT,
    method      VARCHAR(50) NOT NULL,
    -- cash | card | transfer | credit
    amount      NUMERIC(15, 4) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0),
    CHECK (method IN ('cash', 'card', 'transfer', 'credit'))
);

-- ============================================================
-- 9. RETURNS
-- ============================================================

CREATE TABLE returns (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id         INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    branch_id           INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    sale_id             INTEGER NOT NULL REFERENCES sales(id) ON DELETE RESTRICT,
    user_id             INTEGER REFERENCES users(id) ON DELETE SET NULL,
    total_refund_amount NUMERIC(15, 4) NOT NULL,
    reason              TEXT,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (total_refund_amount > 0)
);

CREATE TABLE return_items (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id   INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    return_id     INTEGER NOT NULL REFERENCES returns(id) ON DELETE RESTRICT,
    sale_item_id  INTEGER NOT NULL REFERENCES sale_items(id) ON DELETE RESTRICT,
    quantity      INTEGER NOT NULL,
    base_quantity INTEGER NOT NULL,
    refund_amount NUMERIC(15, 4) NOT NULL,
    CHECK (quantity > 0),
    CHECK (base_quantity > 0),
    CHECK (refund_amount > 0)
);

-- ============================================================
-- 10. CUSTOMER LEDGERS
-- (After sales/returns to satisfy FK dependencies)
-- ============================================================

-- Source of truth for customers.total_spending (which is a cache).
CREATE TABLE customer_spending_ledger (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
    -- Nullable: a manual adjustment may not have a sale reference.
    sale_id     INTEGER REFERENCES sales(id) ON DELETE SET NULL,
    -- Positive = purchase added to spending. Negative = refund deducted.
    amount      NUMERIC(15, 4) NOT NULL,
    type        VARCHAR(50) NOT NULL,
    -- purchase | refund | adjustment
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount != 0),
    CHECK (type IN ('purchase', 'refund', 'adjustment'))
);

-- Source of truth for customers.loyalty_points (which is a cache).
CREATE TABLE loyalty_transactions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id    INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    customer_id    INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
    -- Positive = earned/bonus. Negative = redeemed/expired.
    points         INTEGER NOT NULL,
    type           VARCHAR(50) NOT NULL,
    -- earned | redeemed | expired | bonus | adjustment | reversed
    reference_type VARCHAR(50),
    reference_id   INTEGER,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (points != 0),
    CHECK (type IN ('earned', 'redeemed', 'expired', 'bonus', 'adjustment', 'reversed'))
);

-- ============================================================
-- 11. FINANCE
-- ============================================================

CREATE TABLE expenses (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id  INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE RESTRICT,
    -- NULL = expense at pharmacy level, not branch-specific.
    branch_id    INTEGER REFERENCES branches(id) ON DELETE SET NULL,
    user_id      INTEGER REFERENCES users(id) ON DELETE SET NULL,
    category     VARCHAR(100) NOT NULL,
    -- rent | salary | utilities | internet | maintenance | transportation | other
    amount       NUMERIC(15, 4) NOT NULL,
    description  TEXT,
    expense_date DATE NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0)
);

-- ============================================================
-- 12. SYSTEM OPS
-- ============================================================

-- Append-only audit trail. Rows must never be updated or deleted.
-- ON DELETE SET NULL preserves the log even if pharmacy/user is removed.
CREATE TABLE audit_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER REFERENCES pharmacies(id) ON DELETE SET NULL,
    user_id     INTEGER REFERENCES users(id) ON DELETE SET NULL,
    action      VARCHAR(100) NOT NULL,
    resource    VARCHAR(100) NOT NULL,
    resource_id INTEGER,
    -- Must be scrubbed of passwords, tokens, secrets before insert.
    old_values  JSON,
    new_values  JSON,
    ip_address  VARCHAR(45),
    user_agent  TEXT,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE notifications (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pharmacy_id INTEGER NOT NULL REFERENCES pharmacies(id) ON DELETE CASCADE,
    branch_id   INTEGER REFERENCES branches(id) ON DELETE CASCADE,
    -- NULL = broadcast to all pharmacy users.
    user_id     INTEGER REFERENCES users(id) ON DELETE SET NULL,
    type        VARCHAR(100) NOT NULL,
    -- low_stock | expiry_warning | subscription_warning | system
    message     TEXT NOT NULL,
    is_read     BOOLEAN NOT NULL DEFAULT FALSE,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- 13. INDEXES
-- ============================================================

-- Subscriptions
CREATE INDEX idx_subscriptions_pharmacy    ON subscriptions(pharmacy_id);
CREATE INDEX idx_subscriptions_status      ON subscriptions(pharmacy_id, status);

-- Branches
CREATE INDEX idx_branches_pharmacy         ON branches(pharmacy_id);

-- Roles & Users
CREATE INDEX idx_roles_pharmacy            ON roles(pharmacy_id);
CREATE INDEX idx_users_pharmacy            ON users(pharmacy_id);
CREATE INDEX idx_users_branch              ON users(branch_id);
CREATE INDEX idx_users_pharmacy_email      ON users(pharmacy_id, email);

-- Products
CREATE INDEX idx_products_pharmacy         ON products(pharmacy_id);
CREATE INDEX idx_products_pharmacy_barcode ON products(pharmacy_id, barcode);
CREATE INDEX idx_products_pharmacy_sku     ON products(pharmacy_id, sku);
CREATE INDEX idx_product_units_product     ON product_units(product_id);

-- Batches & Inventory
CREATE INDEX idx_batches_pharmacy_product  ON batches(pharmacy_id, product_id);
CREATE INDEX idx_batches_expiry            ON batches(pharmacy_id, expiry_date);
CREATE INDEX idx_inventory_pharmacy_branch ON inventory(pharmacy_id, branch_id);
CREATE INDEX idx_inventory_product         ON inventory(pharmacy_id, product_id);
CREATE INDEX idx_inv_movements_pharmacy_ts ON inventory_movements(pharmacy_id, created_at);
CREATE INDEX idx_inv_movements_batch       ON inventory_movements(batch_id);
CREATE INDEX idx_inv_movements_ref         ON inventory_movements(reference_type, reference_id);

-- Suppliers & Purchases
CREATE INDEX idx_purchase_orders_pharmacy  ON purchase_orders(pharmacy_id);
CREATE INDEX idx_supplier_payments_supplier ON supplier_payments(supplier_id);

-- Customers
CREATE INDEX idx_customers_pharmacy        ON customers(pharmacy_id);
CREATE INDEX idx_customers_phone           ON customers(pharmacy_id, phone);

-- Sales
CREATE INDEX idx_sales_pharmacy_ts         ON sales(pharmacy_id, created_at);
CREATE INDEX idx_sales_pharmacy_customer   ON sales(pharmacy_id, customer_id);
CREATE INDEX idx_sales_pharmacy_branch     ON sales(pharmacy_id, branch_id);
CREATE INDEX idx_sales_pharmacy_status     ON sales(pharmacy_id, status);
CREATE INDEX idx_sale_items_sale           ON sale_items(sale_id);
CREATE INDEX idx_sale_items_pharmacy_prod  ON sale_items(pharmacy_id, product_id);

-- Customer Ledgers
CREATE INDEX idx_spending_ledger_customer  ON customer_spending_ledger(customer_id);
CREATE INDEX idx_spending_ledger_sale      ON customer_spending_ledger(sale_id);
CREATE INDEX idx_loyalty_tx_customer       ON loyalty_transactions(customer_id);
CREATE INDEX idx_loyalty_tx_pharmacy_ts    ON loyalty_transactions(pharmacy_id, created_at);

-- Audit
CREATE INDEX idx_audit_pharmacy_ts         ON audit_logs(pharmacy_id, created_at);
CREATE INDEX idx_audit_user                ON audit_logs(user_id);
CREATE INDEX idx_audit_resource            ON audit_logs(resource, resource_id);

-- Notifications
CREATE INDEX idx_notifications_user        ON notifications(user_id, is_read);
CREATE INDEX idx_notifications_pharmacy    ON notifications(pharmacy_id, created_at);
