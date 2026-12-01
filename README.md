# Pharmacy Management SaaS

Multi-tenant pharmacy management system built with pure PHP 8.3+ and PostgreSQL.

## Stack

- **Backend**: Pure PHP 8.3+, OOP, PDO, no frameworks
- **Database**: PostgreSQL
- **Cache/Queue**: Redis
- **Web server**: Nginx + PHP-FPM

## Requirements

- PHP 8.3+
- PostgreSQL 15+
- Redis 7+
- Composer

## Setup

```bash
# 1. Install dependencies
composer install

# 2. Create environment file
cp .env.example .env
# Edit .env with your credentials

# 3. Create database
createdb pharmacy_saas

# 4. Run migrations
php database/migrate.php

# 5. Seed permissions and plans
php database/seed.php
```

## Running

```bash
# Development (with built-in PHP server — not for production)
php -S localhost:8000 -t public

# Production: use Nginx + PHP-FPM (see nginx.conf)
```

## Background Worker

```bash
php workers/queue.php
```

In production, run via systemd or supervisord for automatic restarts.

## Project Structure

```
app/Core/        — Router, Database, Auth, Request, Response, Security
app/Modules/     — Auth, Products, Inventory, Sales, Customers, Suppliers, Reports, etc.
app/Services/    — POSService, InventoryService, DiscountService
routes/          — API route definitions
database/        — Migrations and seed scripts
workers/         — Background queue worker
config/          — App configuration
public/          — Web root (index.php + assets)
```

## API

All endpoints return:

```json
{ "success": true, "data": {}, "message": null }
{ "success": false, "message": "Error", "errors": {} }
```

See `routes/api.php` for the complete endpoint list.
