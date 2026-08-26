<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Path;
use App\Core\Str;

/**
 * Database backups.
 *
 * The dump is produced in pure PHP rather than by shelling out to mysqldump,
 * because shared hosting rarely permits exec(). The output is a plain .sql file
 * that can be restored with `mysql < file.sql` or through phpMyAdmin.
 *
 * Uploaded documents are not copied here — they live in storage/uploads and
 * should be included in the host's file-level backup. See docs/DEPLOYMENT.md.
 */
final class BackupService
{
    /** @return array{ok:bool,message:string,file?:string,size?:int} */
    public static function create(?string $label = null): array
    {
        try {
            $directory = Path::ensure(Path::storage('backups'));
            $name      = 'vvu-eams-' . gmdate('Ymd-His')
                . ($label !== null && $label !== '' ? '-' . Str::slug($label) : '') . '.sql';
            $path      = $directory . '/' . $name;

            $handle = fopen($path, 'w');
            if ($handle === false) {
                return ['ok' => false, 'message' => 'Could not open the backup file for writing.'];
            }

            $database = (string) Env::get('DB_DATABASE', '');

            fwrite($handle, self::header($database));

            $tables = self::tables();

            // Structure first, so foreign keys resolve on restore.
            foreach ($tables as $table) {
                fwrite($handle, self::structure($table));
            }

            foreach ($tables as $table) {
                self::writeRows($handle, $table);
            }

            fwrite($handle, "\nSET FOREIGN_KEY_CHECKS = 1;\nCOMMIT;\n");
            fclose($handle);

            $size = (int) filesize($path);

            AuditService::log(
                'backup',
                'Administration',
                sprintf('Created a database backup (%s, %s).', $name, Str::bytes($size)),
                'backup',
                null
            );

            self::prune();

            return [
                'ok'      => true,
                'message' => 'Backup created: ' . $name . ' (' . Str::bytes($size) . ').',
                'file'    => $name,
                'size'    => $size,
            ];
        } catch (\Throwable $e) {
            Logger::error('Backup failed: ' . $e->getMessage());

            return ['ok' => false, 'message' => 'The backup could not be completed: ' . $e->getMessage()];
        }
    }

    private static function header(string $database): string
    {
        return "-- ---------------------------------------------------------------------\n"
            . "-- VVU Executive Appointment Management System — database backup\n"
            . "-- Database : " . $database . "\n"
            . "-- Created  : " . gmdate('Y-m-d H:i:s') . " UTC\n"
            . "-- Server   : MySQL/MariaDB " . Database::value('SELECT VERSION()') . "\n"
            . "--\n"
            . "-- Restore with:  mysql -u USER -p " . $database . " < this-file.sql\n"
            . "-- ---------------------------------------------------------------------\n\n"
            . "SET NAMES utf8mb4;\n"
            . "SET FOREIGN_KEY_CHECKS = 0;\n"
            . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
            . "SET time_zone = '+00:00';\n"
            . "START TRANSACTION;\n\n";
    }

    /** @return string[] */
    public static function tables(): array
    {
        $rows = Database::all(
            'SELECT table_name AS name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = "BASE TABLE"
             ORDER BY table_name'
        );

        return array_column($rows, 'name');
    }

    private static function structure(string $table): string
    {
        $row = Database::first('SHOW CREATE TABLE `' . self::safeTable($table) . '`');

        $create = $row['Create Table'] ?? ($row['Create View'] ?? null);

        if ($create === null) {
            return '';
        }

        return "-- ---------- Structure: $table ----------\n"
            . "DROP TABLE IF EXISTS `$table`;\n"
            . $create . ";\n\n";
    }

    /** @param resource $handle */
    private static function writeRows($handle, string $table): void
    {
        $safe  = self::safeTable($table);
        $count = (int) Database::value('SELECT COUNT(*) FROM `' . $safe . '`');

        if ($count === 0) {
            return;
        }

        fwrite($handle, "-- ---------- Data: $table ($count row" . ($count === 1 ? '' : 's') . ") ----------\n");

        $pdo       = Database::connection();
        $statement = $pdo->query('SELECT * FROM `' . $safe . '`');

        if ($statement === false) {
            return;
        }

        $batch     = [];
        $columns   = null;
        $batchSize = 200;

        while (($row = $statement->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $columns ??= array_keys($row);

            $values = array_map(
                static fn (mixed $value): string => $value === null ? 'NULL' : $pdo->quote((string) $value),
                array_values($row)
            );

            $batch[] = '(' . implode(',', $values) . ')';

            if (count($batch) >= $batchSize) {
                fwrite($handle, self::insertStatement($table, $columns, $batch));
                $batch = [];
            }
        }

        if ($batch !== [] && $columns !== null) {
            fwrite($handle, self::insertStatement($table, $columns, $batch));
        }

        fwrite($handle, "\n");
    }

    private static function insertStatement(string $table, array $columns, array $rows): string
    {
        return 'INSERT INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES' . "\n"
            . implode(",\n", $rows) . ";\n";
    }

    /** @return array<int, array{name:string,size:int,created:int}> */
    public static function listBackups(): array
    {
        $files  = glob(Path::storage('backups/*.sql')) ?: [];
        $result = [];

        foreach ($files as $file) {
            $result[] = [
                'name'    => basename($file),
                'size'    => (int) filesize($file),
                'created' => (int) filemtime($file),
            ];
        }

        usort($result, static fn (array $a, array $b): int => $b['created'] <=> $a['created']);

        return $result;
    }

    public static function pathFor(string $name): ?string
    {
        // Only ever resolve a plain filename inside the backups directory.
        $name = basename(str_replace(['..', '/', '\\', "\0"], '', $name));

        if (!str_ends_with($name, '.sql')) {
            return null;
        }

        $path = Path::storage('backups/' . $name);

        return is_file($path) ? $path : null;
    }

    public static function delete(string $name): bool
    {
        $path = self::pathFor($name);

        if ($path === null) {
            return false;
        }

        $removed = @unlink($path);

        if ($removed) {
            AuditService::log('delete_backup', 'Administration', 'Deleted the backup file ' . $name . '.', 'backup', null);
        }

        return $removed;
    }

    /** Remove backups older than the retention window. */
    public static function prune(): int
    {
        $days = max(1, Env::int('BACKUP_RETENTION_DAYS', 30));
        $edge = time() - ($days * 86400);
        $gone = 0;

        foreach (self::listBackups() as $backup) {
            if ($backup['created'] < $edge) {
                $path = self::pathFor($backup['name']);
                if ($path !== null && @unlink($path)) {
                    $gone++;
                }
            }
        }

        return $gone;
    }

    /** Figures for the Administration → Backups screen. */
    public static function statistics(): array
    {
        $backups   = self::listBackups();
        $totalSize = array_sum(array_column($backups, 'size'));

        $tableRows = Database::all(
            'SELECT table_name AS name, table_rows AS rows_estimate,
                    (data_length + index_length) AS bytes
             FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = "BASE TABLE"
             ORDER BY (data_length + index_length) DESC'
        );

        return [
            'count'        => count($backups),
            'total_size'   => (int) $totalSize,
            'latest'       => $backups[0] ?? null,
            'tables'       => $tableRows,
            'table_count'  => count($tableRows),
            'db_size'      => (int) array_sum(array_column($tableRows, 'bytes')),
            'retention'    => max(1, Env::int('BACKUP_RETENTION_DAYS', 30)),
        ];
    }

    private static function safeTable(string $table): string
    {
        return str_replace('`', '', $table);
    }
}
