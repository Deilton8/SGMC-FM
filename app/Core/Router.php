<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router simples baseado em expressões regulares.
 * Padrões: /clientes/{id} (qualquer segmento) ou /clientes/{id:\d+}.
 * Middleware por alias: 'auth', 'admin', 'guest'.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: array{0: class-string, 1: string}, middleware: list<string>}> */
    private array $routes = [];

    /** @var list<string> */
    private array $groupMiddleware = [];

    private string $groupPrefix = '';

    /** @param list<string> $middleware @param callable(self): void $routes */
    public function group(string $prefix, array $middleware, callable $routes): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;
        $this->groupPrefix .= $prefix;
        $this->groupMiddleware = array_merge($this->groupMiddleware, $middleware);
        $routes($this);
        $this->groupPrefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    /** @param array{0: class-string, 1: string} $handler @param list<string> $middleware */
    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /** @param array{0: class-string, 1: string} $handler @param list<string> $middleware */
    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /** @param array{0: class-string, 1: string} $handler @param list<string> $middleware */
    private function add(string $method, string $path, array $handler, array $middleware): void
    {
        $full = $this->groupPrefix . $path;
        $full = $full === '' ? '/' : $full;

        $regex = preg_replace_callback(
            '/\{(\w+)(?::([^}]+))?\}/',
            static fn (array $m): string => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')',
            $full,
        );

        $this->routes[] = [
            'method'     => $method,
            'regex'      => '#^' . $regex . '$#u',
            'handler'    => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /**
     * Encontra a rota e devolve [handler, params, middleware].
     *
     * @return array{handler: array{0: class-string, 1: string}, params: array<string, string>, middleware: list<string>}
     */
    public function match(string $method, string $path): array
    {
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            return ['handler' => $route['handler'], 'params' => $params, 'middleware' => $route['middleware']];
        }

        throw new HttpException($pathMatched ? 405 : 404);
    }
}
