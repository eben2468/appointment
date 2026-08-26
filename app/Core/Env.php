<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Minimal .env reader. Values are cached in memory; nothing is written to
 * $_ENV/getenv() so credentials cannot leak through phpinfo() or var_dump($_ENV).
 */
final class Env
{
    private static array $values = [];
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        self::$loaded = true;

        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value);

            // Strip inline comments that are not inside quotes.
            if ($value !== '' && $value[0] !== '"' && $value[0] !== "'") {
                $hash = strpos($value, ' #');
                if ($hash !== false) {
                    $value = rtrim(substr($value, 0, $hash));
                }
            }

            // Strip surrounding quotes.
            $len = strlen($value);
            if ($len >= 2
                && (($value[0] === '"' && $value[$len - 1] === '"')
                    || ($value[0] === "'" && $value[$len - 1] === "'"))) {
                $value = substr($value, 1, -1);
            }

            self::$values[$key] = $value;
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, self::$values)) {
            return $default;
        }

        $value = self::$values[$key];

        return match (strtolower((string) $value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            ''                 => $default === null ? '' : $default,
            default            => $value,
        };
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, null);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, null);

        if (is_bool($value)) {
            return $value;
        }

        if ($value === null || $value === '') {
            return $default;
        }

        return in_array(strtolower((string) $value), ['1', 'yes', 'on', 'true'], true);
    }

    public static function isConfigured(): bool
    {
        return self::$loaded && self::$values !== [];
    }

    /** Persist a key back to the .env file (used by the installer only). */
    public static function persist(string $path, array $pairs): void
    {
        $contents = is_file($path) ? file_get_contents($path) : '';

        foreach ($pairs as $key => $value) {
            $quoted  = preg_match('/\s|#/', (string) $value) ? '"' . $value . '"' : (string) $value;
            $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

            if (preg_match($pattern, $contents)) {
                $contents = preg_replace($pattern, $key . '=' . $quoted, $contents, 1);
            } else {
                $contents = rtrim($contents) . PHP_EOL . $key . '=' . $quoted . PHP_EOL;
            }

            self::$values[$key] = $value;
        }

        file_put_contents($path, $contents, LOCK_EX);
    }
}
