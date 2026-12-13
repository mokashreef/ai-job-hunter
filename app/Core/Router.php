<?php
declare(strict_types=1);

namespace App\Core;

use App\Http\Controllers\ErrorController;

final class Router
{
    /** @var array<int,array{method:string,path:string,regex:string,params:array,handler:mixed,middleware:array,csrf:bool}> */
    private array $routes = [];
    private string $groupPrefix = '';
    private array $groupMiddleware = [];
    private array $groupAttrs = [];

    public function get(string $path, mixed $handler, array $middleware = []): self
    {
        return $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, mixed $handler, array $middleware = []): self
    {
        return $this->add('POST', $path, $handler, $middleware);
    }

    public function put(string $path, mixed $handler, array $middleware = []): self
    {
        return $this->add('PUT', $path, $handler, $middleware);
    }

    public function delete(string $path, mixed $handler, array $middleware = []): self
    {
        return $this->add('DELETE', $path, $handler, $middleware);
    }

    public function group(array $attributes, callable $callback): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;
        $previousAttrs = $this->groupAttrs;

        $this->groupPrefix .= rtrim((string) ($attributes['prefix'] ?? ''), '/');
        $this->groupMiddleware = array_merge($this->groupMiddleware, (array) ($attributes['middleware'] ?? []));
        $this->groupAttrs = array_merge($this->groupAttrs, $attributes);

        $callback($this);

        $this->groupPrefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
        $this->groupAttrs = $previousAttrs;
    }

    public function add(string $method, string $path, mixed $handler, array $middleware = []): self
    {
        $full = '/' . trim($this->groupPrefix . '/' . trim($path, '/'), '/');
        $full = $full === '/' ? '/' : rtrim($full, '/');
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$params): string {
            $params[] = $m[1];
            return '([^/]+)';
        }, $full);
        $regex = '#^' . $regex . '$#u';

        $this->routes[] = [
            'method'     => $method,
            'path'       => $full,
            'regex'      => $regex,
            'params'     => $params,
            'handler'    => $handler,
            'middleware' => array_values(array_unique(array_merge($this->groupMiddleware, $middleware))),
            'csrf'       => $this->groupAttrs['csrf'] ?? true,
        ];
        return $this;
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        $lookup = $method === 'HEAD' ? 'GET' : $method;

        foreach ($this->routes as $route) {
            if ($route['method'] !== $lookup) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            array_shift($matches);
            $params = [];
            foreach ($route['params'] as $i => $name) {
                $params[$name] = rawurldecode($matches[$i] ?? '');
            }

            $request = new Request($method, $path);
            if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && $route['csrf'] && !Csrf::validateRequest()) {
                if ($request->expectsJson()) {
                    json_response(['ok' => false, 'error' => __('errors.419')], 419);
                }
                Session::flash('error', __('errors.419'));
                redirect($path === '/login' ? '/login' : '/');
            }

            foreach ($route['middleware'] as $middleware) {
                Middleware::handle((string) $middleware, $request);
            }

            $handler = $route['handler'];
            if (is_array($handler) && is_string($handler[0])) {
                $class = $handler[0];
                $controller = new $class();
                $controller->{$handler[1]}($request, ...array_values($params));
                return;
            }
            if (is_callable($handler)) {
                $handler($request, ...array_values($params));
                return;
            }
            abort(500, 'Invalid route handler.');
        }

        abort(404);
    }

    public function has(string $method, string $path): bool
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === strtoupper($method) && preg_match($route['regex'], $path)) {
                return true;
            }
        }
        return false;
    }
}
