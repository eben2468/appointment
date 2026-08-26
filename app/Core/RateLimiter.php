<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sliding-window rate limiter backed by the database, so limits hold across
 * PHP processes on shared hosting (where APCu is often unavailable).
 */
final class RateLimiter
{
    /** @return array{allowed:bool,remaining:int,retry_after:int} */
    public static function hit(string $key, int $maxAttempts, int $windowSeconds): array
    {
        $bucket = hash('sha256', $key);
        $now    = time();

        try {
            $row = Database::first('SELECT * FROM rate_limits WHERE bucket_key = ?', [$bucket]);

            if ($row === null) {
                Database::insert('rate_limits', [
                    'bucket_key'   => $bucket,
                    'hits'         => 1,
                    'window_start' => $now,
                    'created_at'   => Dates::utcStamp(),
                ]);

                return ['allowed' => true, 'remaining' => $maxAttempts - 1, 'retry_after' => 0];
            }

            $windowStart = (int) $row['window_start'];
            $hits        = (int) $row['hits'];

            if (($now - $windowStart) > $windowSeconds) {
                Database::update('rate_limits', ['hits' => 1, 'window_start' => $now], 'id = :id', ['id' => (int) $row['id']]);

                return ['allowed' => true, 'remaining' => $maxAttempts - 1, 'retry_after' => 0];
            }

            if ($hits >= $maxAttempts) {
                return [
                    'allowed'     => false,
                    'remaining'   => 0,
                    'retry_after' => max(1, $windowSeconds - ($now - $windowStart)),
                ];
            }

            Database::update('rate_limits', ['hits' => $hits + 1], 'id = :id', ['id' => (int) $row['id']]);

            return ['allowed' => true, 'remaining' => $maxAttempts - $hits - 1, 'retry_after' => 0];
        } catch (\Throwable) {
            // Never let the limiter itself take the site down.
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }
    }

    public static function clear(string $key): void
    {
        try {
            Database::delete('rate_limits', 'bucket_key = :k', ['k' => hash('sha256', $key)]);
        } catch (\Throwable) {
            // ignore
        }
    }

    public static function prune(): int
    {
        try {
            return Database::run(
                'DELETE FROM rate_limits WHERE window_start < ?',
                [time() - 86400]
            )->rowCount();
        } catch (\Throwable) {
            return 0;
        }
    }
}
