<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Request abstraction.
 *
 * Provides typed access to superglobals.
 * Input is read-only; callers must sanitize/validate what they use.
 */
final class Request
{
    public readonly string $method;
    public readonly string $uri;
    public readonly string $path;
    public readonly array  $query;
    public readonly array  $body;
    public readonly array  $files;
    public readonly array  $headers;
    public readonly string $ip;
    public readonly string $userAgent;

    public function __construct()
    {
        $this->method    = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $this->uri       = $_SERVER['REQUEST_URI'] ?? '/';
        $this->path      = strtok($this->uri, '?') ?: '/';
        $this->query     = $_GET;
        $this->files     = $_FILES;
        $this->headers   = $this->parseHeaders();
        $this->ip        = $this->resolveIp();
        $this->userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        $this->body = $this->parseBody();
    }

    // -----------------------------------------------------------
    // Typed input getters
    // -----------------------------------------------------------

    /**
     * Get a value from the request body (POST/JSON).
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    /**
     * Get a query-string parameter.
     */
    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * Return only the specified keys from the request body.
     * This is the only correct way to extract data — prevents mass assignment.
     */
    public function only(array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->body)) {
                $result[$key] = $this->body[$key];
            }
        }
        return $result;
    }

    public function isJson(): bool
    {
        $ct = $this->headers['Content-Type'] ?? '';
        return str_contains($ct, 'application/json');
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function bearerToken(): ?string
    {
        $auth = $this->headers['Authorization'] ?? '';
        if (str_starts_with($auth, 'Bearer ')) {
            return substr($auth, 7);
        }
        return null;
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function parseBody(): array
    {
        if ($this->isJson()) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw ?: '', true);
            return is_array($decoded) ? $decoded : [];
        }
        return $_POST;
    }

    private function parseHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', ucwords(strtolower(substr($key, 5)), '_'));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace('_', '-', ucwords(strtolower($key), '_'));
                $headers[$name] = $value;
            }
        }
        return $headers;
    }

    private function resolveIp(): string
    {
        // Trust Cloudflare's header when it is present.
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
