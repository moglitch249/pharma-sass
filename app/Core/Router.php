<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router.
 *
 * Lightweight route registration and dispatch.
 *
 * - Routes are plain PHP closures or [Class, method] pairs.
 * - Named route parameters use the :param convention.
 * - Route groups support a middleware stack.
 * - No magic; no reflection; no framework.
 */
final class Router
{
    private array $routes = [];
    private array $groupMiddleware = [];
    private ?string $groupPrefix = null;

    // -----------------------------------------------------------
    // Registration
    // -----------------------------------------------------------

    public function get(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function patch(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $path, $handler, $middleware);
    }

    public function put(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function delete(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    /**
     * Register a group of routes that share a prefix and middleware.
     */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $previousPrefix     = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;

        $this->groupPrefix     = ($previousPrefix ?? '') . $prefix;
        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);

        $callback($this);

        $this->groupPrefix     = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    // -----------------------------------------------------------
    // Dispatch
    // -----------------------------------------------------------

    public function dispatch(Request $request): void
    {
        $method = $request->method;
        $path   = rtrim($request->path, '/') ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $params = $this->matchRoute($route['pattern'], $path);
            if ($params === null) {
                continue;
            }

            // Run middleware chain.
            foreach ($route['middleware'] as $mw) {
                $mw($request, $params);
            }

            // Invoke handler.
            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                (new $class())->$method($request, $params);
            } else {
                $handler($request, $params);
            }
            return;
        }

        Response::notFound('Route not found.');
    }

    // -----------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------

    private function add(string $method, string $path, callable|array $handler, array $middleware): void
    {
        $fullPath   = ($this->groupPrefix ?? '') . $path;
        $pattern    = $this->buildPattern($fullPath);
        $allMiddleware = array_merge($this->groupMiddleware, $middleware);

        $this->routes[] = [
            'method'     => $method,
            'pattern'    => $pattern,
            'handler'    => $handler,
            'middleware' => $allMiddleware,
        ];
    }

    /**
     * Convert a route path like /api/products/:id into a regex pattern.
     */
    private function buildPattern(string $path): string
    {
        $pattern = preg_replace('/\/:([a-zA-Z_]+)/', '/(?P<$1>[^/]+)', $path);
        return '#^' . rtrim($pattern, '/') . '/?$#';
    }

    /**
     * Match a URL path against a route pattern.
     * Returns an array of named captures or null on no match.
     */
    private function matchRoute(string $pattern, string $path): ?array
    {
        if (!preg_match($pattern, $path, $matches)) {
            return null;
        }
        // Return only named captures (strip integer keys).
        return array_filter($matches, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
    }
}
