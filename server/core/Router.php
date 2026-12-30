<?php
declare(strict_types=1);

final class Router
{
    /** @var array<int, array{method:string, pattern:string, handler:callable, middleware:array<int,callable>}> */
    private array $routes = [];

    public function add(string $method, string $path, callable $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $path) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $req): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $req->method) {
                continue;
            }
            if (preg_match($route['pattern'], $req->path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                foreach ($route['middleware'] as $mw) {
                    $mw($req);
                }
                ($route['handler'])($req, $params);
                return;
            }
        }

        Response::error('Route not found.', 404, 'NOT_FOUND');
    }
}
