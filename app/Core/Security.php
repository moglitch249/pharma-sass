<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Security utilities.
 *
 * - CSRF token generation and validation.
 * - Secure HTTP response headers.
 * - Input sanitization helpers (not a replacement for validation).
 * - Rate limiting via Redis.
 */
final class Security
{
    // -----------------------------------------------------------
    // CSRF
    // -----------------------------------------------------------

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Validate the CSRF token from request headers or body.
     * State-mutating API requests (POST, PATCH, PUT, DELETE) must call this.
     */
    public static function validateCsrf(Request $request): void
    {
        $token = $request->input('_token')
            ?? $request->headers['X-Csrf-Token']
            ?? null;

        if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            Response::error('CSRF token mismatch.', 419);
        }
    }

    // -----------------------------------------------------------
    // Secure headers
    // -----------------------------------------------------------

    /**
     * Send security headers. Call before any output.
     * CSP is intentionally loose here; tighten per-environment.
     */
    public static function sendHeaders(bool $isApi = false): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

        if (!$isApi) {
            header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self';");
        }

        // HSTS: enforce HTTPS for 1 year. Only send on HTTPS.
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    // -----------------------------------------------------------
    // Rate limiting (Redis-backed)
    // -----------------------------------------------------------

    /**
     * Check and increment a rate-limit counter in Redis.
     * Aborts with 429 if the limit is exceeded.
     *
     * @param \Redis $redis
     * @param string $key    e.g. 'rate:login:127.0.0.1'
     * @param int    $max    Maximum allowed hits in the window.
     * @param int    $window Window in seconds.
     */
    public static function rateLimit(\Redis $redis, string $key, int $max, int $window): void
    {
        $count = (int) $redis->get($key);

        if ($count >= $max) {
            Response::error('Too many requests. Please try again later.', 429);
        }

        if ($count === 0) {
            $redis->setex($key, $window, 1);
        } else {
            $redis->incr($key);
        }
    }

    // -----------------------------------------------------------
    // Input helpers
    // -----------------------------------------------------------

    /**
     * Strip HTML and trim whitespace.
     * Use for display-only strings, not for security boundary enforcement.
     */
    public static function sanitizeString(mixed $value): string
    {
        return trim(strip_tags((string) ($value ?? '')));
    }

    /**
     * Validate that a value is a non-empty string within length bounds.
     */
    public static function validateRequired(mixed $value, int $max = 255): bool
    {
        $val = trim((string) ($value ?? ''));
        return $val !== '' && mb_strlen($val) <= $max;
    }

    /**
     * Hash a password using the strongest available algorithm.
     */
    public static function hashPassword(string $plaintext): string
    {
        return password_hash($plaintext, PASSWORD_DEFAULT);
    }

    /**
     * Verify a plaintext password against a stored hash.
     */
    public static function verifyPassword(string $plaintext, string $hash): bool
    {
        return password_verify($plaintext, $hash);
    }

    /**
     * Generate a cryptographically secure random token.
     */
    public static function generateToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
