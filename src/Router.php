<?php

declare(strict_types=1);

/**
 * Lightweight zero-dependency HTTP router supporting named path parameters.
 */
final class Router
{
    /** @var list<array{method:string,pattern:string,regex:string,paramNames:list<string>,handler:callable}> */
    private array $routes = [];

    /** @var callable|null */
    private $notFoundHandler = null;

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $normalized = '/' . ltrim($pattern, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        $paramNames = [];
        $regexBody = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$paramNames): string {
            $paramNames[] = $m[1];
            return '([^/]+)';
        }, $normalized);

        $regex = '#^' . $regexBody . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => $regex,
            'paramNames' => $paramNames,
            'handler' => $handler,
        ];
    }

    public function setNotFound(callable $handler): void
    {
        $this->notFoundHandler = $handler;
    }

    public function dispatch(string $method, string $path): void
    {
        $upperMethod = strtoupper($method);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] === $upperMethod || ($upperMethod === 'HEAD' && $route['method'] === 'GET')) {
                array_shift($matches);
                $params = [];
                foreach ($route['paramNames'] as $i => $name) {
                    $params[$name] = urldecode($matches[$i]);
                }
                ($route['handler'])($params);
                return;
            }

            $allowedMethods[] = $route['method'];
        }

        if ($allowedMethods !== []) {
            $unique = array_values(array_unique($allowedMethods));
            header('Allow: ' . implode(', ', $unique));
            if (is_api_request()) {
                json_response(['ok' => false, 'error' => 'Method not allowed.', 'code' => 'method_not_allowed'], 405);
            }
            http_response_code(405);
            echo '405 Method Not Allowed';
            return;
        }

        if ($this->notFoundHandler !== null) {
            ($this->notFoundHandler)();
            return;
        }

        http_response_code(404);
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Endpoint not found.', 'code' => 'not_found'], 404);
        }
        echo '404 Not Found';
    }
}
