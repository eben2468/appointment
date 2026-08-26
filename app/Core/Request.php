<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private array $query;
    private array $body;
    private array $files;
    private string $method;
    private string $path;

    public function __construct()
    {
        $this->query  = $_GET;
        $this->files  = $_FILES;
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $raw          = file_get_contents('php://input') ?: '';
            $decoded      = json_decode($raw, true);
            $this->body   = is_array($decoded) ? $decoded : [];
        } else {
            $this->body = $_POST;
        }

        // Support method spoofing for HTML forms (_method=PUT/PATCH/DELETE).
        $spoofed = strtoupper((string) ($this->body['_method'] ?? ''));
        if ($this->method === 'POST' && in_array($spoofed, ['PUT', 'PATCH', 'DELETE'], true)) {
            $this->method = $spoofed;
        }

        $uri        = strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/';
        $base       = Url::basePath();
        $path       = $base !== '' && str_starts_with($uri, $base) ? substr($uri, strlen($base)) : $uri;
        $this->path = '/' . trim(rawurldecode($path), '/');

        // The front controller may appear in the URL itself: someone types
        // /index.php, or the server has no rewriting and addresses arrive as
        // /index.php/login. It names the script, never the route, so it is
        // dropped before matching.
        if ($this->path === '/index.php') {
            $this->path = '/';
        } elseif (str_starts_with($this->path, '/index.php/')) {
            $this->path = substr($this->path, strlen('/index.php'));
        }
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isAjax(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $value = $this->body[$key] ?? $this->query[$key] ?? $default;

        return is_string($value) ? trim($value) : $value;
    }

    /** Raw value without trimming (for textareas where whitespace matters less). */
    public function raw(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $value = $this->query[$key] ?? $default;

        return is_string($value) ? trim($value) : $value;
    }

    public function integer(string $key, int $default = 0): int
    {
        $value = $this->input($key, null);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function boolean(string $key): bool
    {
        $value = $this->input($key, false);

        return in_array(is_string($value) ? strtolower($value) : $value, ['1', 'true', 'on', 'yes', true, 1], true);
    }

    public function array(string $key): array
    {
        $value = $this->body[$key] ?? $this->query[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function only(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->input($key);
        }

        return $out;
    }

    public function has(string $key): bool
    {
        return isset($this->body[$key]) || isset($this->query[$key]);
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return $value !== null && $value !== '' && $value !== [];
    }

    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 500);
    }

    public function referer(): ?string
    {
        return $_SERVER['HTTP_REFERER'] ?? null;
    }

    /** Current page number for paginated listings. */
    public function page(): int
    {
        return max(1, $this->integer('page', 1));
    }
}
