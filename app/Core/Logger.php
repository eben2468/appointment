<?php
declare(strict_types=1);

namespace App\Core;

/** File logger. Never echoes anything to the browser. */
final class Logger
{
    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function exception(\Throwable $e): string
    {
        $reference = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        self::write('error', sprintf(
            '[%s] %s: %s in %s:%d',
            $reference,
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ), ['trace' => $e->getTraceAsString()]);

        return $reference;
    }

    private static function write(string $level, string $message, array $context): void
    {
        try {
            $dir  = Path::ensure(Path::storage('logs'));
            $file = $dir . '/app-' . date('Y-m-d') . '.log';

            $line = sprintf(
                "[%s] %s: %s%s%s",
                gmdate('Y-m-d H:i:s') . ' UTC',
                strtoupper($level),
                $message,
                $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_SLASHES),
                PHP_EOL
            );

            file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Logging must never break a request.
        }
    }

    public static function recentLines(int $lines = 200): array
    {
        $file = Path::storage('logs/app-' . date('Y-m-d') . '.log');

        if (!is_file($file)) {
            return [];
        }

        $all = file($file, FILE_IGNORE_NEW_LINES) ?: [];

        return array_slice(array_reverse($all), 0, $lines);
    }
}
