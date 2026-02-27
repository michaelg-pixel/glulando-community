<?php
/**
 * glulando.de — Simple Router
 * Maps HTTP methods + paths to controller actions
 */

namespace Glulando\Core;

class Router
{
    private array $routes = [];
    private array $middleware = [];

    public function get(string $path, callable|array $handler, array $middleware = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): self
    {
        return $this->addRoute('POST', $path, $handler, $middleware);
    }

    public function patch(string $path, callable|array $handler, array $middleware = []): self
    {
        return $this->addRoute('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, callable|array $handler, array $middleware = []): self
    {
        return $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    public function group(string $prefix, callable $callback, array $middleware = []): void
    {
        $previousMiddleware = $this->middleware;
        $this->middleware = array_merge($this->middleware, $middleware);

        $groupRouter = new class($this, $prefix) {
            private Router $router;
            private string $prefix;

            public function __construct(Router $router, string $prefix)
            {
                $this->router = $router;
                $this->prefix = $prefix;
            }

            public function get(string $path, callable|array $handler, array $mw = []): self
            {
                $this->router->get($this->prefix . $path, $handler, $mw);
                return $this;
            }

            public function post(string $path, callable|array $handler, array $mw = []): self
            {
                $this->router->post($this->prefix . $path, $handler, $mw);
                return $this;
            }

            public function patch(string $path, callable|array $handler, array $mw = []): self
            {
                $this->router->patch($this->prefix . $path, $handler, $mw);
                return $this;
            }

            public function delete(string $path, callable|array $handler, array $mw = []): self
            {
                $this->router->delete($this->prefix . $path, $handler, $mw);
                return $this;
            }
        };

        $callback($groupRouter);
        $this->middleware = $previousMiddleware;
    }

    public function dispatch(string $method, string $uri): void
    {
        $uri = parse_url($uri, PHP_URL_PATH);
        $uri = rtrim($uri, '/') ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) continue;

            $pattern = $this->buildPattern($route['path']);
            if (preg_match($pattern, $uri, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                // Run middleware
                foreach ($route['middleware'] as $mw) {
                    $middlewareInstance = is_string($mw) ? new $mw() : $mw;
                    $result = $middlewareInstance->handle($params);
                    if ($result === false) return;
                }

                // Run handler
                if (is_array($route['handler'])) {
                    [$class, $method] = $route['handler'];
                    $controller = new $class();
                    $controller->$method($params);
                } else {
                    ($route['handler'])($params);
                }
                return;
            }
        }

        // 404
        Response::json(['error' => 'Route not found'], 404);
    }

    private function addRoute(string $method, string $path, callable|array $handler, array $middleware): self
    {
        $this->routes[] = [
            'method'     => $method,
            'path'       => $path,
            'handler'    => $handler,
            'middleware'  => array_merge($this->middleware, $middleware),
        ];
        return $this;
    }

    private function buildPattern(string $path): string
    {
        $pattern = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $path);
        return '#^' . $pattern . '$#';
    }
}
