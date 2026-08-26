<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string,pattern:string,regex:string,params:string[],handler:mixed,middleware:array,name:?string}> */
    private array $routes = [];
    private array $groupStack = [];

    public function get(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function patch(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('PATCH', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, mixed $handler, array $middleware = []): self
    {
        return $this->add('DELETE', $pattern, $handler, $middleware);
    }

    /** Group routes behind shared middleware and/or a URI prefix. */
    public function group(array $options, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix'     => $options['prefix'] ?? '',
            'middleware' => $options['middleware'] ?? [],
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    private function add(string $method, string $pattern, mixed $handler, array $middleware): self
    {
        $prefix     = '';
        $groupMware = [];

        foreach ($this->groupStack as $group) {
            $prefix     .= $group['prefix'];
            $groupMware  = array_merge($groupMware, $group['middleware']);
        }

        $pattern = '/' . trim($prefix . '/' . trim($pattern, '/'), '/');
        $pattern = $pattern === '//' ? '/' : $pattern;

        // $params keeps the declared type alongside the name, so the kernel casts
        // only the parameters a route actually declared as {name:int}. A token
        // that happens to be all digits must stay a string.
        $params = [];
        $regex  = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(:([^}]+))?\}/',
            static function (array $m) use (&$params): string {
                $rule     = $m[3] ?? '[^/]+';
                $params[] = ['name' => $m[1], 'type' => $rule === 'int' ? 'int' : 'string'];

                return '(' . match ($rule) {
                    'int'  => '\d+',
                    'slug' => '[a-z0-9-]+',
                    default => $rule,
                } . ')';
            },
            $pattern
        ) ?? $pattern;

        $this->routes[] = [
            'method'     => $method,
            'pattern'    => $pattern,
            'regex'      => '#^' . $regex . '$#',
            'params'     => $params,
            'handler'    => $handler,
            'middleware' => array_values(array_unique(array_merge($groupMware, $middleware))),
        ];

        return $this;
    }

    /**
     * @return array{handler:mixed,params:array,middleware:array}|null
     * @throws MethodNotAllowedException
     */
    public function match(string $method, string $path): ?array
    {
        $path         = $path === '' ? '/' : rtrim($path, '/');
        $path         = $path === '' ? '/' : $path;
        $pathMatched  = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $pathMatched = true;

            if ($route['method'] !== $method) {
                continue;
            }

            array_shift($matches);
            $params = [];

            foreach ($route['params'] as $index => $parameter) {
                $value = $matches[$index] ?? null;

                $params[$parameter['name']] = $parameter['type'] === 'int' && $value !== null
                    ? (int) $value
                    : $value;
            }

            return [
                'handler'    => $route['handler'],
                'params'     => $params,
                'middleware' => $route['middleware'],
            ];
        }

        if ($pathMatched) {
            throw new MethodNotAllowedException('Method ' . $method . ' is not allowed for ' . $path);
        }

        return null;
    }

    public function routeCount(): int
    {
        return count($this->routes);
    }

    /** Every registered route, for the diagnostics page. */
    public function all(): array
    {
        return array_map(
            static fn (array $r): array => [
                'method'     => $r['method'],
                'pattern'    => $r['pattern'],
                'handler'    => is_array($r['handler']) ? implode('@', $r['handler']) : 'Closure',
                'middleware' => implode(', ', $r['middleware']),
            ],
            $this->routes
        );
    }
}

final class MethodNotAllowedException extends \RuntimeException
{
}
