<?php

declare(strict_types=1);

return [

    'app' => [
        'name'     => $_ENV['APP_NAME'] ?? 'Pharma',
        'env'      => $_ENV['APP_ENV'] ?? 'production',
        'debug'    => (bool)($_ENV['APP_DEBUG'] ?? false),
        'url'      => $_ENV['APP_URL'] ?? 'http://localhost',
        'timezone' => 'UTC',
        'key'      => $_ENV['APP_KEY'] ?? '',
    ],

    'db' => [
        'host'     => $_ENV['DB_HOST'] ?? '127.0.0.1',
        'port'     => $_ENV['DB_PORT'] ?? '3306',
        'name'     => $_ENV['DB_NAME'] ?? 'pharmacy_saas',
        'user'     => $_ENV['DB_USER'] ?? '',
        'password' => $_ENV['DB_PASSWORD'] ?? '',
        'options'  => [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ],
    ],

    'redis' => [
        'host'     => $_ENV['REDIS_HOST'] ?? '127.0.0.1',
        'port'     => (int) ($_ENV['REDIS_PORT'] ?? 6379),
        'password' => $_ENV['REDIS_PASSWORD'] ?: null,
        'db'       => (int) ($_ENV['REDIS_DB'] ?? 0),
    ],

    'session' => [
        'lifetime' => (int) ($_ENV['SESSION_LIFETIME'] ?? 480),
        'secure'   => filter_var($_ENV['SESSION_SECURE'] ?? false, FILTER_VALIDATE_BOOLEAN),
    ],

    'queue' => [
        'key'            => $_ENV['QUEUE_KEY'] ?? 'pharmacy_queue',
        'processing_key' => $_ENV['QUEUE_PROCESSING_KEY'] ?? 'pharmacy_queue:processing',
        'failed_key'     => $_ENV['QUEUE_FAILED_KEY'] ?? 'pharmacy_queue:failed',
    ],

    'storage' => [
        'path'         => $_ENV['STORAGE_PATH'] ?? __DIR__ . '/../storage',
        'upload_max'   => (int) ($_ENV['UPLOAD_MAX_SIZE'] ?? 5242880),
        'allowed_mime' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
    ],

    'super_admin' => [
        'path' => $_ENV['SUPER_ADMIN_PATH'] ?? '/super-admin',
    ],

];
