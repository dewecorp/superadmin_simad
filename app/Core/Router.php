<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int,array{method:string,path:string,handler:array,middleware:array}> */
    private array $routes = [];

    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function add(string $method, string $path, array $handler, array $middleware = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => '/' . trim($path, '/'),
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            $params = $this->match($route['path'], $path);
            if ($params === null) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            $this->runMiddleware($route['middleware']);
            [$class, $action] = $route['handler'];
            if (!class_exists($class)) {
                throw new HttpException(500, 'Controller tidak ditemukan: ' . $class);
            }
            $controller = new $class();
            if (!method_exists($controller, $action)) {
                throw new HttpException(500, 'Action tidak ditemukan: ' . $action);
            }
            call_user_func_array([$controller, $action], array_values($params));
            return;
        }

        throw new HttpException($pathMatched ? 405 : 404, $pathMatched ? 'Metode tidak diizinkan.' : 'Halaman tidak ditemukan.');
    }

    private function match(string $routePath, string $path): ?array
    {
        $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $routePath);
        $pattern = '#^' . $pattern . '$#';
        if (!preg_match($pattern, $path, $matches)) {
            return null;
        }
        $params = [];
        foreach ($matches as $key => $value) {
            if (!is_int($key)) {
                $params[$key] = urldecode($value);
            }
        }
        return $params;
    }

    private function runMiddleware(array $middleware): void
    {
        foreach ($middleware as $item) {
            if ($item === 'auth') {
                if (!Auth::check()) {
                    $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '/';
                    flash('warning', 'Sesi Diperlukan', 'Silakan masuk untuk melanjutkan.');
                    redirect('/login');
                }
            } elseif ($item === 'guest') {
                if (Auth::check()) {
                    redirect('/dashboard');
                }
            } elseif (str_starts_with($item, 'permission:')) {
                $permission = substr($item, strlen('permission:'));
                if (!Auth::check()) {
                    redirect('/login');
                }
                if (!Auth::can($permission)) {
                    throw new HttpException(403, 'Anda tidak memiliki izin untuk mengakses fitur ini.');
                }
            }
        }
    }
}
