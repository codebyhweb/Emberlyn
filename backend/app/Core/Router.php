<?php

declare(strict_types=1);

namespace Emberlyn\Core;

final class Router
{
    /**
     * Registered routes.
     *
     * @var array<int, array{
     *     method: string,
     *     path: string,
     *     handler: callable|array,
     *     middleware: array<int, string|object>
     * }>
     */
    private array $routes = [];

    public function get(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
    }

    public function patch(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            $params = $this->matchRoute($route['path'], $path);
            if ($params === null) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            $request->params = $params;
            $this->runMiddleware($route['middleware'], $request, function () use ($route, $request): void {
                $this->callHandler($route['handler'], $request);
            });
            return;
        }

        if ($pathMatched) {
            Response::error('Method not allowed for this route.', 'METHOD_NOT_ALLOWED', 405);
        }
        Response::error('Route not found.', 'NOT_FOUND', 404);
    }

    private function add(string $method, string $path, callable|array $handler, array $middleware = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * Match a route pattern against a path, supporting {param} placeholders.
     *
     * @return array<string, string>|null
     */
    private function matchRoute(string $pattern, string $path): ?array
    {
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m): string {
            return '(?P<' . $m[1] . '>[^/]+)';
        }, $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }
        return $params;
    }

    /**
     * Execute a middleware chain, then the terminal handler.
     *
     * @param array<int, string|object> $chain
     */
    private function runMiddleware(array $chain, Request $request, callable $next): void
    {
        if ($chain === []) {
            $next();
            return;
        }
        $current = array_shift($chain);
        $instance = is_string($current) ? new $current() : $current;
        $instance->handle($request, function () use ($chain, $request, $next): void {
            $this->runMiddleware($chain, $request, $next);
        });
    }

    private function callHandler(callable|array $handler, Request $request): void
    {
        if (is_array($handler) && isset($handler[0]) && is_string($handler[0])) {
            $class = $handler[0];
            $method = $handler[1];
            $controller = new $class();
            $handler = [$controller, $method];
        }
        $handler($request);
    }
}
