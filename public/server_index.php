<?php

declare(strict_types=1);

/**
 * Entry point.
 *
 * - /api/* and /super-admin/api/* → PHP Router → Modules
 * - Everything else → HTML shell (SPA)
 */

define('ROOT_PATH', __DIR__ . '/../pharma_saas');

require ROOT_PATH . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(ROOT_PATH);
$dotenv->load();

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/public/debug_error.log');

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = strtok($uri, '?') ?: '/';

// API requests go through the full PHP application.
if (str_starts_with($path, '/api') || str_starts_with($path, '/super-admin/api')) {
    $dotenv->required([
        'APP_KEY',
        'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD',
    ])->notEmpty();

    $app = new \App\Core\App();
    $app->run();
    exit;
}

// All other requests serve the HTML shell.
http_response_code(200);
header('Content-Type: text/html; charset=utf-8');
\App\Core\Security::sendHeaders(false);

if (str_starts_with($path, '/super-admin')) {
    require ROOT_PATH . '/resources/views/superadmin.php';
} else {
    require ROOT_PATH . '/resources/views/app.php';
}


