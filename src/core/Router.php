<?php
/**
 * glulando.de — Simple Router v2.2
 * Maps HTTP methods + paths to controller actions
 * FIX v2.2: Parameterlose Routen erhalten $params Array (statt leere Spread)
 * FIX v2.1: Route-Parameter werden einzeln übergeben statt als Array,
 *           damit Controller-Methoden mit (int $id) korrekt funktionieren.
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
                // Alle benannten Matches (Route-Parameter)
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                // Route-Parameter separat merken (vor Middleware-Injection)
                $routeParams = $params;

                // Inject user context globals from auth payload
                if (isset($GLOBALS['auth_user'])) {
                    $GLOBALS['user_id'] = $GLOBALS['auth_user']->sub ?? null;
                }

                // Run middleware
                foreach ($route['middleware'] as $mw) {
                    $middlewareInstance = is_string($mw) ? new $mw() : $mw;
                    $result = $middlewareInstance->handle($params);
                    if ($result === false) return;

                    // Nach AuthMiddleware: user_id aus JWT-Payload setzen
                    if (isset($GLOBALS['auth_user']) && !isset($GLOBALS['user_id'])) {
                        $GLOBALS['user_id'] = $GLOBALS['auth_user']->sub ?? null;
                    }
                }

                // user_id global setzen (falls noch nicht gesetzt)
                if (isset($GLOBALS['auth_user']) && $GLOBALS['auth_user']->sub) {
                    $GLOBALS['user_id'] = (int) $GLOBALS['auth_user']->sub;
                }

                // Route-Parameter als individuelle Argumente extrahieren
                // Nur die benannten Regex-Gruppen, keine Middleware-Keys (die mit _ beginnen)
                $args = [];
                foreach ($routeParams as $key => $value) {
                    if (!str_starts_with($key, '_')) {
                        $args[] = $value;
                    }
                }

                // Run handler
                if (is_array($route['handler'])) {
                    [$class, $handlerMethod] = $route['handler'];
                    $controller = new $class();

                    // FIX v2.2: Wenn keine Route-Parameter vorhanden,
                    // übergebe $params-Array als Fallback (für parameterlose Controller-Methoden)
                    if (empty($args)) {
                        $controller->$handlerMethod($params);
                    } else {
                        $controller->$handlerMethod(...$args);
                    }
                } else {
                    if (empty($args)) {
                        ($route['handler'])($params);
                    } else {
                        ($route['handler'])(...$args);
                    }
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
