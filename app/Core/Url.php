<?php
declare(strict_types=1);

namespace App\Core;

/**
 * URL helper. The application discovers its own base path so it works whether
 * it is installed at the document root or in a subdirectory such as
 * /appointment (the XAMPP default for this project).
 */
final class Url
{
    private static ?string $basePath = null;

    public static function basePath(): string
    {
        if (self::$basePath !== null) {
            return self::$basePath;
        }

        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $base   = rtrim(str_replace('/index.php', '', $script), '/');

        return self::$basePath = $base;
    }

    public static function to(string $path = '', array $query = []): string
    {
        $path = '/' . ltrim($path, '/');
        $url  = self::basePath() . ($path === '/' ? '/' : rtrim($path, '/'));

        if ($url === '') {
            $url = '/';
        }

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    public static function asset(string $path): string
    {
        $file    = Path::assets(ltrim(str_replace('assets/', '', $path), '/'));
        $version = is_file($file) ? (string) filemtime($file) : (string) time();

        return self::basePath() . '/assets/' . ltrim(str_replace('assets/', '', $path), '/') . '?v=' . $version;
    }

    /** Absolute URL, used in emails and QR payloads. */
    public static function absolute(string $path = '', array $query = []): string
    {
        $configured = rtrim((string) Env::get('APP_URL', ''), '/');

        if ($configured !== '') {
            $suffix = self::to($path, $query);
            $suffix = substr($suffix, strlen(self::basePath()));

            return $configured . $suffix;
        }

        $scheme = self::isHttps() ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $scheme . '://' . $host . self::to($path, $query);
    }

    /** Is this request served over HTTPS (directly or behind a TLS proxy)? */
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /** Cookies carry the Secure flag when configured, or whenever HTTPS is in use. */
    public static function secureCookies(): bool
    {
        return Env::bool('SESSION_SECURE', false) || self::isHttps();
    }

    /**
     * The address of the current request, with the front controller removed.
     *
     * A request may name index.php itself — typed by hand, or because the
     * server has no rewriting and addresses arrive as /index.php/login. The
     * script is not part of the address as far as the application is concerned,
     * so navigation highlighting and pagination links stay clean either way.
     */
    public static function current(): string
    {
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        $base = self::basePath();

        $uri = (string) preg_replace(
            '~^' . preg_quote($base, '~') . '/index\.php(?=/|\?|$)~',
            $base,
            $uri,
            1
        );

        if ($uri === '' || str_starts_with($uri, '?')) {
            $uri = $base . '/' . $uri;
        }

        return $uri;
    }

    /** True when the current request path starts with the given app path. */
    public static function isActive(string $path): bool
    {
        $current = strtok((string) self::current(), '?') ?: '';
        $target  = self::to($path);

        return $current === $target || str_starts_with($current, rtrim($target, '/') . '/');
    }
}
