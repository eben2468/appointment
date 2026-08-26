<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * PDO wrapper. Every query in the application goes through here, and every one
 * of them is a prepared statement — there is no string interpolation of user
 * input anywhere in the data layer.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $queryCount = 0;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host    = (string) Env::get('DB_HOST', '127.0.0.1');
        $port    = Env::int('DB_PORT', 3306);
        $name    = (string) Env::get('DB_DATABASE', 'vvu_eams');
        $charset = (string) Env::get('DB_CHARSET', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$pdo = new PDO(
                $dsn,
                (string) Env::get('DB_USERNAME', 'root'),
                (string) Env::get('DB_PASSWORD', ''),
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                ]
            );
            self::$pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            throw new DatabaseUnavailableException($e->getMessage(), (int) $e->getCode(), $e);
        }

        return self::$pdo;
    }

    /** Connect to the server without selecting a database (installer use). */
    public static function serverConnection(array $override = []): PDO
    {
        $host = (string) ($override['host'] ?? Env::get('DB_HOST', '127.0.0.1'));
        $port = (int) ($override['port'] ?? Env::int('DB_PORT', 3306));
        $user = (string) ($override['username'] ?? Env::get('DB_USERNAME', 'root'));
        $pass = (string) ($override['password'] ?? Env::get('DB_PASSWORD', ''));

        return new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }

    public static function run(string $sql, array $bindings = []): PDOStatement
    {
        self::$queryCount++;

        // Native prepared statements reject the same named placeholder used more
        // than once, which is exactly what a search across several columns wants
        // to do. Expand any repeats into distinct names before preparing.
        [$sql, $bindings] = self::expandRepeatedPlaceholders($sql, $bindings);

        $statement = self::connection()->prepare($sql);

        foreach ($bindings as $key => $value) {
            $param = is_int($key) ? $key + 1 : (str_starts_with($key, ':') ? $key : ':' . $key);

            $type = match (true) {
                is_int($value)  => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_INT,
                is_null($value) => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };

            $statement->bindValue($param, is_bool($value) ? (int) $value : $value, $type);
        }

        $statement->execute();

        return $statement;
    }

    /**
     * Rewrite ":name" placeholders that appear more than once into ":name",
     * ":name__2", ":name__3" … and duplicate their bound value to match.
     *
     * Quoted strings and backtick-quoted identifiers are skipped, so a literal
     * such as '%H:%i' is never mistaken for a placeholder.
     *
     * @return array{0: string, 1: array}
     */
    private static function expandRepeatedPlaceholders(string $sql, array $bindings): array
    {
        if ($bindings === [] || !str_contains($sql, ':')) {
            return [$sql, $bindings];
        }

        $out        = '';
        $seen       = [];
        $additional = [];
        $length     = strlen($sql);
        $inSingle   = false;
        $inDouble   = false;
        $inBacktick = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($char === "'" && !$inDouble && !$inBacktick) {
                $inSingle = !$inSingle;
            } elseif ($char === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($char === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            if ($inSingle || $inDouble || $inBacktick || $char !== ':') {
                $out .= $char;
                continue;
            }

            // "::" is a cast, not a placeholder.
            if (($sql[$i + 1] ?? '') === ':') {
                $out .= '::';
                $i++;
                continue;
            }

            if (!preg_match('/^:([A-Za-z_][A-Za-z0-9_]*)/', substr($sql, $i, 64), $match)) {
                $out .= $char;
                continue;
            }

            $name = $match[1];
            $i   += strlen($match[0]) - 1;

            $seen[$name] = ($seen[$name] ?? 0) + 1;

            if ($seen[$name] === 1 || !array_key_exists($name, $bindings)) {
                $out .= ':' . $name;
                continue;
            }

            $alias              = $name . '__' . $seen[$name];
            $additional[$alias] = $bindings[$name];
            $out               .= ':' . $alias;
        }

        return [$out, $additional === [] ? $bindings : array_merge($bindings, $additional)];
    }

    public static function all(string $sql, array $bindings = []): array
    {
        return self::run($sql, $bindings)->fetchAll();
    }

    public static function first(string $sql, array $bindings = []): ?array
    {
        $row = self::run($sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $bindings = [], mixed $default = null): mixed
    {
        $value = self::run($sql, $bindings)->fetchColumn();

        return $value === false ? $default : $value;
    }

    public static function insert(string $table, array $data): int
    {
        $columns      = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            '`' . implode('`, `', $columns) . '`',
            implode(', ', $placeholders)
        );

        self::run($sql, $data);

        return (int) self::connection()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereBindings = []): int
    {
        $assignments = [];
        foreach (array_keys($data) as $column) {
            $assignments[] = sprintf('`%s` = :set_%s', $column, $column);
        }

        $bindings = [];
        foreach ($data as $column => $value) {
            $bindings['set_' . $column] = $value;
        }

        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $assignments), $where);

        return self::run($sql, array_merge($bindings, $whereBindings))->rowCount();
    }

    public static function delete(string $table, string $where, array $bindings = []): int
    {
        return self::run(sprintf('DELETE FROM `%s` WHERE %s', $table, $where), $bindings)->rowCount();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();

        if ($pdo->inTransaction()) {
            return $callback($pdo);
        }

        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function tableExists(string $table): bool
    {
        try {
            $found = self::value(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = ?',
                [$table]
            );

            return (int) $found > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function queryCount(): int
    {
        return self::$queryCount;
    }
}

final class DatabaseUnavailableException extends \RuntimeException
{
}
