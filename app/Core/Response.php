<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Response helper.
 *
 * All API responses use a consistent JSON envelope.
 * HTML responses render PHP view files.
 */
final class Response
{
    // -----------------------------------------------------------
    // JSON responses
    // -----------------------------------------------------------

    public static function json(mixed $data, int $status = 200): never
    {
        self::setJsonHeaders($status);
        echo json_encode([
            'success' => true,
            'data'    => $data,
            'message' => null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        self::setJsonHeaders($status);
        $payload = [
            'success' => false,
            'message' => $message,
        ];
        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function notFound(string $message = 'Not found.'): never
    {
        self::error($message, 404);
    }

    public static function forbidden(string $message = 'Forbidden.'): never
    {
        self::error($message, 403);
    }

    public static function unauthorized(string $message = 'Unauthenticated.'): never
    {
        self::error($message, 401);
    }

    public static function validationError(array $errors): never
    {
        self::error('Validation failed.', 422, $errors);
    }

    public static function serverError(): never
    {
        self::error('An internal error occurred. Please try again.', 500);
    }

    // -----------------------------------------------------------
    // HTML / View responses
    // -----------------------------------------------------------

    /**
     * Render a PHP view file with the given data.
     * Views live in resources/views/.
     */
    public static function view(string $view, array $data = [], int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        extract($data, EXTR_SKIP);
        $viewPath = __DIR__ . '/../../resources/views/' . $view . '.php';
        if (!file_exists($viewPath)) {
            self::serverError();
        }
        require $viewPath;
        exit;
    }

    // -----------------------------------------------------------
    // Redirect
    // -----------------------------------------------------------

    public static function redirect(string $url, int $status = 302): never
    {
        header('Location: ' . $url, true, $status);
        exit;
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private static function setJsonHeaders(int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}
