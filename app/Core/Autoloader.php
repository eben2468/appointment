<?php
declare(strict_types=1);

namespace App\Core;

/**
 * PSR-4 style autoloader. No Composer required.
 *
 * Two namespaces are mapped:
 *   App\      → app/          (framework, services, controllers, support)
 *   Database\ → database/     (seeders and the template library)
 */
final class Autoloader
{
    /** namespace prefix => absolute base directory */
    private static array $map = [];

    public static function register(string $appDir, ?string $databaseDir = null): void
    {
        $appDir = rtrim(str_replace('\\', '/', $appDir), '/');

        self::$map['App\\'] = $appDir;

        // database/ sits beside app/ unless told otherwise.
        self::$map['Database\\'] = $databaseDir !== null
            ? rtrim(str_replace('\\', '/', $databaseDir), '/')
            : dirname($appDir) . '/database';

        spl_autoload_register(static function (string $class): void {
            foreach (self::$map as $prefix => $baseDir) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
                $file     = $baseDir . '/' . $relative . '.php';

                if (is_file($file)) {
                    require_once $file;

                    return;
                }
            }
        });
    }
}
