<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Str;

/**
 * Append-only activity trail.
 *
 * Nothing in the application updates or deletes an audit row; the only
 * housekeeping operation is prune(), which drops entries older than the
 * retention period configured in Settings. Descriptions are written in plain
 * office language ("Secretary approved appointment APT-2026-000125") so the log
 * is readable by the people who have to answer for it, not just by developers.
 */
final class AuditService
{
    public static function log(
        string $action,
        string $module,
        string $description,
        ?string $recordType = null,
        ?int $recordId = null,
        ?array $before = null,
        ?array $after = null
    ): void {
        try {
            $user = Auth::user();

            // Only record fields that actually changed, and never record secrets.
            if ($before !== null && $after !== null) {
                [$before, $after] = self::diff($before, $after);
            }

            Database::insert('audit_logs', [
                'user_id'     => $user === null ? null : (int) $user['id'],
                'user_name'   => $user === null ? 'System' : trim($user['first_name'] . ' ' . $user['last_name']),
                'user_role'   => $user === null ? null : ($user['role_name'] ?? $user['role_slug'] ?? null),
                'action'      => Str::limit($action, 60, ''),
                'module'      => Str::limit($module, 60, ''),
                'description' => Str::limit($description, 480, '…'),
                'record_type' => $recordType,
                'record_id'   => $recordId,
                'before_json' => self::encode($before),
                'after_json'  => self::encode($after),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent'  => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 480) : 'CLI',
                'created_at'  => Dates::utcStamp(),
            ]);
        } catch (\Throwable $e) {
            // The audit trail must never be the reason an action fails, but a
            // failure to write it is itself worth recording.
            Logger::error('Audit write failed: ' . $e->getMessage(), ['action' => $action, 'module' => $module]);
        }
    }

    /** Record something done by the scheduler or installer rather than a person. */
    public static function system(string $action, string $module, string $description): void
    {
        try {
            Database::insert('audit_logs', [
                'user_id'     => null,
                'user_name'   => 'System',
                'user_role'   => 'system',
                'action'      => $action,
                'module'      => $module,
                'description' => Str::limit($description, 480, '…'),
                'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? 'localhost',
                'user_agent'  => PHP_SAPI === 'cli' ? 'Scheduled task' : 'System',
                'created_at'  => Dates::utcStamp(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('System audit write failed: ' . $e->getMessage());
        }
    }

    private const REDACTED = [
        'password', 'password_hash', 'two_factor_secret', 'token_hash', 'public_token',
        'selector', 'password_confirmation', 'current_password',
    ];

    /** @return array{0: array, 1: array} only the keys whose value changed */
    private static function diff(array $before, array $after): array
    {
        $changedBefore = [];
        $changedAfter  = [];

        foreach ($after as $key => $newValue) {
            if (in_array($key, self::REDACTED, true)) {
                continue;
            }

            $oldValue = $before[$key] ?? null;

            if ((string) $oldValue !== (string) $newValue) {
                $changedBefore[$key] = $oldValue;
                $changedAfter[$key]  = $newValue;
            }
        }

        return [$changedBefore, $changedAfter];
    }

    private static function encode(?array $values): ?string
    {
        if ($values === null || $values === []) {
            return null;
        }

        foreach (self::REDACTED as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = '[redacted]';
            }
        }

        $json = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? null : Str::limit($json, 60000, '');
    }

    // ------------------------------------------------------------- retrieval

    /** @return array{rows: array, total: int} */
    public static function search(array $filters, int $perPage, int $offset): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['search'])) {
            $where[]            = '(description LIKE :q OR user_name LIKE :q OR record_type LIKE :q)';
            $bindings['q']      = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['module'])) {
            $where[]             = 'module = :module';
            $bindings['module']  = $filters['module'];
        }

        if (!empty($filters['action'])) {
            $where[]             = 'action = :action';
            $bindings['action']  = $filters['action'];
        }

        if (!empty($filters['user_id'])) {
            $where[]             = 'user_id = :uid';
            $bindings['uid']     = (int) $filters['user_id'];
        }

        if (!empty($filters['from'])) {
            $where[]             = 'created_at >= :from';
            $bindings['from']    = $filters['from'] . ' 00:00:00';
        }

        if (!empty($filters['to'])) {
            $where[]             = 'created_at <= :to';
            $bindings['to']      = $filters['to'] . ' 23:59:59';
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE $clause", $bindings);

        $rows = Database::all(
            "SELECT * FROM audit_logs WHERE $clause ORDER BY created_at DESC, id DESC LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** Trail for one record, shown on the appointment detail screen. */
    public static function forRecord(string $recordType, int $recordId, int $limit = 40): array
    {
        return Database::all(
            'SELECT * FROM audit_logs WHERE record_type = ? AND record_id = ?
             ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$recordType, $recordId]
        );
    }

    /** @return string[] */
    public static function modules(): array
    {
        return array_column(Database::all('SELECT DISTINCT module FROM audit_logs ORDER BY module'), 'module');
    }

    /** @return string[] */
    public static function actions(): array
    {
        return array_column(Database::all('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action');
    }

    public static function prune(?int $retentionDays = null): int
    {
        $days = $retentionDays ?? \App\Core\Settings::int('audit_retention_days', 1095);

        if ($days <= 0) {
            return 0;
        }

        $cutoff = Dates::utcNow()->modify('-' . $days . ' days')->format('Y-m-d H:i:s');

        return Database::run('DELETE FROM audit_logs WHERE created_at < ?', [$cutoff])->rowCount();
    }
}
