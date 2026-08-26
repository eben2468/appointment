<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;

/**
 * Visitor records and the returning-visitor logic.
 *
 * A member of the public does not need an account, so the visitor record is the
 * system's memory of them. Matching on email first and normalised telephone
 * digits second means "0244 123 456" and "+233244123456" resolve to the same
 * person, which is what makes "Existing visitor found" reliable in practice.
 *
 * Two rules keep that from going wrong. A shared telephone number alone never
 * merges two people who give different email addresses, and a recognised
 * visitor's details are refreshed from the request they have just submitted
 * rather than frozen at whatever was recorded first.
 */
final class VisitorService
{
    /** Find an existing visitor by email or telephone. */
    public static function findExisting(?string $email, ?string $phone): ?array
    {
        $email  = self::nullable($email);
        $digits = Str::normalisePhone($phone);

        // The address is the strongest signal of identity we have, so it is
        // tried first and settles the question on its own.
        if ($email !== null) {
            $row = Database::first('SELECT * FROM visitors WHERE LOWER(email) = ? ORDER BY id LIMIT 1', [mb_strtolower($email)]);

            if ($row !== null) {
                return $row;
            }
        }

        if (strlen($digits) < 9) {
            return null;
        }

        // Compare the last nine digits so country-code differences do not matter.
        $row = Database::first(
            'SELECT * FROM visitors WHERE phone_digits LIKE ? ORDER BY id LIMIT 1',
            ['%' . substr($digits, -9)]
        );

        if ($row === null) {
            return null;
        }

        // A telephone number is not proof of identity: switchboards, office
        // lines and family handsets are shared. If this request carries an
        // address and the record on that number carries a different one, they
        // are two different people — and merging them would hand one visitor's
        // appointment, and every notification about it, to the other.
        $stored = self::nullable($row['email'] ?? null);

        if ($email !== null && $stored !== null && !Str::emailsMatch($stored, $email)) {
            return null;
        }

        return $row;
    }

    /**
     * Find or create the visitor for an incoming request, updating any details
     * they have supplied more completely this time.
     */
    public static function resolve(array $data, ?int $createdBy = null, bool $isDemo = false): array
    {
        $existing = self::findExisting($data['email'] ?? null, $data['phone'] ?? null);

        if ($existing !== null) {
            self::enrich((int) $existing['id'], $data);

            $refreshed = Database::first('SELECT * FROM visitors WHERE id = ?', [(int) $existing['id']]);

            return ['visitor' => $refreshed ?? $existing, 'created' => false];
        }

        $id = self::create($data, $createdBy, $isDemo);

        return [
            'visitor' => Database::first('SELECT * FROM visitors WHERE id = ?', [$id]),
            'created' => true,
        ];
    }

    public static function create(array $data, ?int $createdBy = null, bool $isDemo = false): int
    {
        return Database::insert('visitors', [
            'uuid'         => Str::uuid(),
            'full_name'    => trim((string) $data['full_name']),
            'email'        => self::nullable($data['email'] ?? null),
            'phone'        => self::nullable($data['phone'] ?? null),
            'phone_digits' => Str::normalisePhone($data['phone'] ?? null) ?: null,
            'organization' => self::nullable($data['organization'] ?? null),
            'position'     => self::nullable($data['position'] ?? null),
            'country'      => self::nullable($data['country'] ?? null) ?? 'Ghana',
            'address'      => self::nullable($data['address'] ?? null),
            'visitor_type' => self::visitorType($data['visitor_type'] ?? 'public'),
            'notes'        => self::nullable($data['notes'] ?? null),
            'is_vip'       => !empty($data['is_vip']) ? 1 : 0,
            'user_id'      => isset($data['user_id']) ? (int) $data['user_id'] : null,
            'is_demo'      => $isDemo ? 1 : 0,
            'created_by'   => $createdBy,
            'created_at'   => Dates::utcStamp(),
            'updated_at'   => Dates::utcStamp(),
        ]);
    }

    /**
     * Bring a returning visitor's record up to date from the request they have
     * just submitted.
     *
     * The form they filled in is the most recent thing they have told us, so it
     * wins over what is already on file. This used to fill blanks only, which
     * meant a visitor who had moved job, changed address or given a different
     * telephone saw their old details on the appointment — and, because every
     * notification reads the visitor record, their confirmation went to the
     * address they had replaced.
     *
     * A field left empty on the form is not an instruction to erase what we
     * already hold, so only non-empty values are written.
     */
    private static function enrich(int $visitorId, array $data): void
    {
        $current = Database::first('SELECT * FROM visitors WHERE id = ?', [$visitorId]);

        if ($current === null) {
            return;
        }

        $update = [];

        foreach (['full_name', 'email', 'phone', 'organization', 'position', 'country', 'address'] as $field) {
            $incoming = self::nullable($data[$field] ?? null);

            if ($incoming !== null && $incoming !== self::nullable($current[$field] ?? null)) {
                $update[$field] = $incoming;
            }
        }

        if (isset($update['phone'])) {
            $update['phone_digits'] = Str::normalisePhone($update['phone']) ?: null;
        }

        if ($update !== []) {
            $update['updated_at'] = Dates::utcStamp();
            Database::update('visitors', $update, 'id = :id', ['id' => $visitorId]);
        }
    }

    public static function update(int $visitorId, array $data): void
    {
        $payload = [
            'full_name'    => trim((string) $data['full_name']),
            'email'        => self::nullable($data['email'] ?? null),
            'phone'        => self::nullable($data['phone'] ?? null),
            'phone_digits' => Str::normalisePhone($data['phone'] ?? null) ?: null,
            'organization' => self::nullable($data['organization'] ?? null),
            'position'     => self::nullable($data['position'] ?? null),
            'country'      => self::nullable($data['country'] ?? null),
            'address'      => self::nullable($data['address'] ?? null),
            'visitor_type' => self::visitorType($data['visitor_type'] ?? 'public'),
            'notes'        => self::nullable($data['notes'] ?? null),
            'is_vip'       => !empty($data['is_vip']) ? 1 : 0,
            'updated_at'   => Dates::utcStamp(),
        ];

        if (array_key_exists('is_blacklisted', $data)) {
            $payload['is_blacklisted'] = !empty($data['is_blacklisted']) ? 1 : 0;
        }

        Database::update('visitors', $payload, 'id = :id', ['id' => $visitorId]);
    }

    public static function find(int $visitorId): ?array
    {
        return Database::first('SELECT * FROM visitors WHERE id = ?', [$visitorId]);
    }

    /** The profile figures shown on the visitor page and in the executive brief. */
    public static function statistics(int $visitorId): array
    {
        $row = Database::first(
            'SELECT
                COUNT(*)                                                              AS total,
                SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END)                  AS completed,
                SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END)                  AS cancelled,
                SUM(CASE WHEN status = "declined"  THEN 1 ELSE 0 END)                  AS declined,
                SUM(CASE WHEN status = "no_show"   THEN 1 ELSE 0 END)                  AS no_show,
                SUM(CASE WHEN status IN ("pending","info_requested") THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status IN ("confirmed","rescheduled","checked_in") THEN 1 ELSE 0 END) AS upcoming
             FROM appointments WHERE visitor_id = ?',
            [$visitorId]
        ) ?? [];

        $lastVisit = Database::first(
            'SELECT appointment_date, start_time, reference, id, title
             FROM appointments
             WHERE visitor_id = ? AND status IN ("completed","checked_in")
             ORDER BY appointment_date DESC, start_time DESC LIMIT 1',
            [$visitorId]
        );

        $next = Database::first(
            'SELECT appointment_date, start_time, reference, id, title
             FROM appointments
             WHERE visitor_id = ? AND status IN ("confirmed","rescheduled","checked_in","pending")
               AND appointment_date >= ?
             ORDER BY appointment_date, start_time LIMIT 1',
            [$visitorId, Dates::today()]
        );

        return [
            'total'      => (int) ($row['total'] ?? 0),
            'completed'  => (int) ($row['completed'] ?? 0),
            'cancelled'  => (int) ($row['cancelled'] ?? 0),
            'declined'   => (int) ($row['declined'] ?? 0),
            'no_show'    => (int) ($row['no_show'] ?? 0),
            'pending'    => (int) ($row['pending'] ?? 0),
            'upcoming'   => (int) ($row['upcoming'] ?? 0),
            'last_visit' => $lastVisit,
            'next_visit' => $next,
        ];
    }

    public static function appointments(int $visitorId, int $limit = 25): array
    {
        return Database::all(
            'SELECT a.*, c.name AS category_name, c.colour AS category_colour, r.name AS room_name
             FROM appointments a
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE a.visitor_id = ?
             ORDER BY a.appointment_date DESC, a.start_time DESC
             LIMIT ' . max(1, $limit),
            [$visitorId]
        );
    }

    /** @return array{rows: array, total: int} */
    public static function search(array $filters, int $perPage, int $offset): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['search'])) {
            $where[]       = '(v.full_name LIKE :q OR v.email LIKE :q OR v.phone LIKE :q OR v.organization LIKE :q)';
            $bindings['q'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['type'])) {
            $where[]          = 'v.visitor_type = :type';
            $bindings['type'] = $filters['type'];
        }

        if (!empty($filters['organization'])) {
            $where[]         = 'v.organization = :org';
            $bindings['org'] = $filters['organization'];
        }

        if (!empty($filters['vip'])) {
            $where[] = 'v.is_vip = 1';
        }

        if (!empty($filters['blacklisted'])) {
            $where[] = 'v.is_blacklisted = 1';
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value("SELECT COUNT(*) FROM visitors v WHERE $clause", $bindings);

        $sort = match ($filters['sort'] ?? 'recent') {
            'name'  => 'v.full_name ASC',
            'org'   => 'v.organization ASC, v.full_name ASC',
            'busy'  => 'appointment_count DESC, v.full_name ASC',
            default => 'v.created_at DESC',
        };

        $rows = Database::all(
            "SELECT v.*,
                    (SELECT COUNT(*) FROM appointments a WHERE a.visitor_id = v.id) AS appointment_count,
                    (SELECT MAX(a.appointment_date) FROM appointments a
                      WHERE a.visitor_id = v.id AND a.status IN ('completed','checked_in')) AS last_visit_date
             FROM visitors v
             WHERE $clause
             ORDER BY $sort
             LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return string[] distinct organisations, for the filter dropdown */
    public static function organisations(): array
    {
        $rows = Database::all(
            'SELECT DISTINCT organization FROM visitors
             WHERE organization IS NOT NULL AND organization <> "" ORDER BY organization'
        );

        return array_column($rows, 'organization');
    }

    public static function delete(int $visitorId): bool
    {
        $hasAppointments = (int) Database::value(
            'SELECT COUNT(*) FROM appointments WHERE visitor_id = ?',
            [$visitorId]
        );

        if ($hasAppointments > 0) {
            return false;
        }

        Database::delete('visitors', 'id = :id', ['id' => $visitorId]);

        return true;
    }

    /**
     * The briefing block: what the Vice-Chancellor should know before meeting
     * this person. Assembled from their history rather than invented.
     */
    public static function briefing(int $visitorId, ?int $excludeAppointmentId = null): array
    {
        $stats = self::statistics($visitorId);

        $previous = Database::all(
            'SELECT a.id, a.reference, a.appointment_date, a.start_time, a.title, a.outcome,
                    c.name AS category_name
             FROM appointments a
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             WHERE a.visitor_id = ? AND a.status = "completed"'
            . ($excludeAppointmentId !== null ? ' AND a.id <> ' . $excludeAppointmentId : '')
            . ' ORDER BY a.appointment_date DESC LIMIT 5',
            [$visitorId]
        );

        $outstanding = Database::all(
            'SELECT f.*, u.first_name, u.last_name
             FROM appointment_followups f
             LEFT JOIN users u ON u.id = f.assigned_to
             WHERE (f.visitor_id = ? OR f.appointment_id IN (SELECT id FROM appointments WHERE visitor_id = ?))
               AND f.status IN ("pending","in_progress")
             ORDER BY f.due_date LIMIT 5',
            [$visitorId, $visitorId]
        );

        $notes = Database::all(
            'SELECT n.note, n.note_type, n.created_at, n.author_name
             FROM appointment_notes n
             JOIN appointments a ON a.id = n.appointment_id
             WHERE a.visitor_id = ? AND n.note_type IN ("outcome","briefing")'
            . ($excludeAppointmentId !== null ? ' AND n.appointment_id <> ' . $excludeAppointmentId : '')
            . ' ORDER BY n.created_at DESC LIMIT 3',
            [$visitorId]
        );

        return [
            'statistics'  => $stats,
            'previous'    => $previous,
            'outstanding' => $outstanding,
            'notes'       => $notes,
        ];
    }

    private static function nullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function visitorType(mixed $type): string
    {
        $allowed = ['public', 'staff', 'student', 'organisation', 'government', 'media', 'partner'];
        $type    = strtolower(trim((string) $type));

        return in_array($type, $allowed, true) ? $type : 'public';
    }
}
