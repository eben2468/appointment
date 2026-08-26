<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Runs the .sql files in database/migrations in filename order, once each,
 * recording a checksum so an edited migration is reported rather than silently
 * skipped.
 */
final class Migrator
{
    /** @return array{ran:string[],skipped:string[],changed:string[]} */
    public static function migrate(): array
    {
        $pdo = Database::connection();

        // The migrations bookkeeping table must exist before anything else.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `migrations` (
                `id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `filename` VARCHAR(150) NOT NULL,
                `checksum` CHAR(64) NOT NULL,
                `ran_at`   DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `migrations_filename_unique` (`filename`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $applied = [];
        foreach (Database::all('SELECT filename, checksum FROM migrations') as $row) {
            $applied[$row['filename']] = $row['checksum'];
        }

        $files = glob(Path::database('migrations/*.sql')) ?: [];
        sort($files, SORT_NATURAL);

        $result = ['ran' => [], 'skipped' => [], 'changed' => []];

        foreach ($files as $file) {
            $name     = basename($file);
            $sql      = (string) file_get_contents($file);
            $checksum = hash('sha256', $sql);

            if (isset($applied[$name])) {
                if (!hash_equals($applied[$name], $checksum)) {
                    $result['changed'][] = $name;
                } else {
                    $result['skipped'][] = $name;
                }
                continue;
            }

            self::execute($pdo, $sql, $name);

            Database::insert('migrations', [
                'filename' => $name,
                'checksum' => $checksum,
                'ran_at'   => Dates::utcStamp(),
            ]);

            $result['ran'][] = $name;
        }

        return $result;
    }

    private static function execute(PDO $pdo, string $sql, string $name): void
    {
        foreach (self::splitStatements($sql) as $statement) {
            try {
                $pdo->exec($statement);
            } catch (\PDOException $e) {
                throw new \RuntimeException(
                    sprintf('Migration %s failed: %s', $name, $e->getMessage()),
                    0,
                    $e
                );
            }
        }
    }

    /** Split on semicolons, ignoring those inside strings or comments. */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current    = '';
        $length     = strlen($sql);
        $inSingle   = false;
        $inDouble   = false;
        $inBacktick = false;
        $inComment  = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($inComment) {
                if ($char === "\n") {
                    $inComment = false;
                    $current  .= $char;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick && $char === '-' && $next === '-') {
                $inComment = true;
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick && $char === '#') {
                $inComment = true;
                continue;
            }

            if ($char === "'" && !$inDouble && !$inBacktick && ($sql[$i - 1] ?? '') !== '\\') {
                $inSingle = !$inSingle;
            } elseif ($char === '"' && !$inSingle && !$inBacktick && ($sql[$i - 1] ?? '') !== '\\') {
                $inDouble = !$inDouble;
            } elseif ($char === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            if ($char === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $current = '';
                continue;
            }

            $current .= $char;
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    public static function status(): array
    {
        $files   = glob(Path::database('migrations/*.sql')) ?: [];
        $applied = [];

        if (Database::tableExists('migrations')) {
            foreach (Database::all('SELECT filename, ran_at FROM migrations') as $row) {
                $applied[$row['filename']] = $row['ran_at'];
            }
        }

        $out = [];
        foreach ($files as $file) {
            $name  = basename($file);
            $out[] = ['migration' => $name, 'ran_at' => $applied[$name] ?? null];
        }

        return $out;
    }

    /** Drop every table in the current database (used by `migrate:fresh`). */
    public static function dropAll(): int
    {
        $pdo    = Database::connection();
        $tables = array_column(Database::all('SHOW TABLES'), 0) ?: [];

        if ($tables === []) {
            // SHOW TABLES returns a single dynamic column name; fall back.
            $rows   = Database::all('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()');
            $tables = array_column($rows, 't');
        }

        if ($tables === []) {
            return 0;
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        return count($tables);
    }
}
