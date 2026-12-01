<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application bootstrap.
 *
 * Wires together config, database, session, and routing.
 * This is not a framework — it is the minimum glue the application needs.
 */
final class App
{
    private array $config;
    private Database $db;
    private Router $router;
    private ?\Redis $redis = null;

    public function __construct()
    {
        $this->config = require __DIR__ . '/../../config/app.php';
        $this->db     = Database::getInstance($this->config['db']);
        $this->router = new Router();

        Auth::start($this->config['session']);
        Security::sendHeaders();
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function config(string $key): mixed
    {
        // Supports dot-notation: config('db.host')
        $parts = explode('.', $key);
        $value = $this->config;
        foreach ($parts as $part) {
            if (!isset($value[$part])) {
                return null;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public function redis(): \Redis
    {
        if ($this->redis !== null) {
            return $this->redis;
        }

        $cfg = $this->config['redis'];
        $redis = new \Redis();
        $redis->connect($cfg['host'], $cfg['port']);
        if ($cfg['password']) {
            $redis->auth($cfg['password']);
        }
        $redis->select($cfg['db']);
        $this->redis = $redis;
        return $this->redis;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function run(): void
    {
        try {
            $request = new Request();

            // Load API routes.
            $router = $this->router;
            $db     = $this->db;
            $app    = $this;
            require __DIR__ . '/../../routes/api.php';

            $this->router->dispatch($request);
        } catch (\Throwable $e) {
            $this->handleException($e);
        }
    }

    // -----------------------------------------------------------
    // Exception handling
    // -----------------------------------------------------------

    private function handleException(\Throwable $e): never
    {
        $isDebug = $this->config['app']['debug'] ?? false;

        // Log internally regardless of mode.
        error_log(sprintf(
            "[%s] %s in %s:%d\nTrace: %s",
            date('Y-m-d H:i:s'),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));

        if ($isDebug) {
            Response::error($e->getMessage(), 500, [
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString()),
            ]);
        }

        // Production: safe generic error. No internal details exposed.
        Response::serverError();
    }
}
