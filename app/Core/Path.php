<?php
declare(strict_types=1);

namespace App\Core;

/** Filesystem path helper — every path in the app is resolved from here. */
final class Path
{
    private static string $root = '';

    public static function setRoot(string $root): void
    {
        self::$root = rtrim(str_replace('\\', '/', $root), '/');
    }

    public static function root(string $append = ''): string
    {
        return self::$root . ($append !== '' ? '/' . ltrim($append, '/') : '');
    }

    public static function app(string $append = ''): string
    {
        return self::root('app' . ($append !== '' ? '/' . ltrim($append, '/') : ''));
    }

    public static function views(string $append = ''): string
    {
        return self::app('Views' . ($append !== '' ? '/' . ltrim($append, '/') : ''));
    }

    public static function database(string $append = ''): string
    {
        return self::root('database' . ($append !== '' ? '/' . ltrim($append, '/') : ''));
    }

    public static function storage(string $append = ''): string
    {
        return self::root('storage' . ($append !== '' ? '/' . ltrim($append, '/') : ''));
    }

    public static function assets(string $append = ''): string
    {
        return self::root('assets' . ($append !== '' ? '/' . ltrim($append, '/') : ''));
    }

    /** Create a directory (recursively) if it is missing. */
    public static function ensure(string $dir): string
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }
}
