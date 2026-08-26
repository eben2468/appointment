<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;

/**
 * Reporting queries.
 *
 * Every figure returned here is an aggregate over the appointments table. There
 * are no sample numbers, no rounded-up demonstration values and no client-side
 * arithmetic: if the office cancels one meeting, the cancellation count moves by
 * one.
 */
final class ReportService
{
    /** Shared WHERE builder so every report honours the same filters. */
    private static function scope(array $filters): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['from'])) {
            $where[]          = 'a.appointment_date >= :from';
            $bindings['from'] = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $where[]        = 'a.appointment_date <= :to';
            $bindings['to'] = $filters['to'];
        }

        if (!empty($filters['category_id'])) {
            $where[]         = 'a.category_id = :cat';
            $bindings['cat'] = (int) $filters['category_id'];
        }

        if (!empty($filters['room_id'])) {
            $where[]          = 'a.room_id = :room';
            $bindings['room'] = (int) $filters['room_id'];
        }

        if (!empty($filters['status'])) {
            $where[]            = 'a.status = :status';
            $bindings['status'] = $filters['status'];
        }

        if (!empty($filters['mode'])) {
            $where[]          = 'a.meeting_mode = :mode';
            $bindings['mode'] = $filters['mode'];
        }

        if (!empty($filters['organization'])) {
            $where[]         = 'v.organization = :org';
            $bindings['org'] = $filters['organization'];
        }

        return ['clause' => implode(' AND ', $where), 'bindings' => $bindings];
    }

    /** Headline counts. */
    public static function summary(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $row = Database::first(
            "SELECT
                COUNT(*)                                                          AS total,
                SUM(a.status = 'pending')                                          AS pending,
                SUM(a.status = 'info_requested')                                   AS info_requested,
                SUM(a.status = 'confirmed')                                        AS confirmed,
                SUM(a.status = 'rescheduled')                                      AS rescheduled,
                SUM(a.status = 'checked_in')                                       AS checked_in,
                SUM(a.status = 'completed')                                        AS completed,
                SUM(a.status = 'declined')                                         AS declined,
                SUM(a.status = 'cancelled')                                        AS cancelled,
                SUM(a.status = 'no_show')                                          AS no_show,
                SUM(a.is_private = 1)                                              AS private_count,
                SUM(a.reschedule_count > 0)                                        AS rescheduled_ever,
                COALESCE(SUM(a.duration_minutes), 0)                               AS total_minutes,
                COALESCE(ROUND(AVG(a.duration_minutes), 1), 0)                      AS average_minutes,
                COALESCE(SUM(a.number_of_visitors), 0)                             AS total_visitors,
                COUNT(DISTINCT a.visitor_id)                                       AS distinct_visitors
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause",
            $bindings
        ) ?? [];

        $total     = (int) ($row['total'] ?? 0);
        $completed = (int) ($row['completed'] ?? 0);
        $cancelled = (int) ($row['cancelled'] ?? 0);
        $noShow    = (int) ($row['no_show'] ?? 0);
        $declined  = (int) ($row['declined'] ?? 0);

        // Average time from request to decision, in hours.
        $responseHours = Database::value(
            "SELECT ROUND(AVG(TIMESTAMPDIFF(HOUR, a.created_at, a.approved_at)), 1)
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause AND a.approved_at IS NOT NULL AND a.source <> 'recurring'",
            $bindings
        );

        return [
            'total'             => $total,
            'pending'           => (int) ($row['pending'] ?? 0),
            'info_requested'    => (int) ($row['info_requested'] ?? 0),
            'confirmed'         => (int) ($row['confirmed'] ?? 0),
            'rescheduled'       => (int) ($row['rescheduled'] ?? 0),
            'checked_in'        => (int) ($row['checked_in'] ?? 0),
            'completed'         => $completed,
            'declined'          => $declined,
            'cancelled'         => $cancelled,
            'no_show'           => $noShow,
            'private'           => (int) ($row['private_count'] ?? 0),
            'rescheduled_ever'  => (int) ($row['rescheduled_ever'] ?? 0),
            'total_minutes'     => (int) ($row['total_minutes'] ?? 0),
            'average_minutes'   => (float) ($row['average_minutes'] ?? 0),
            'total_visitors'    => (int) ($row['total_visitors'] ?? 0),
            'distinct_visitors' => (int) ($row['distinct_visitors'] ?? 0),
            'completion_rate'   => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
            'cancellation_rate' => $total > 0 ? round(($cancelled / $total) * 100, 1) : 0.0,
            'no_show_rate'      => $total > 0 ? round(($noShow / $total) * 100, 1) : 0.0,
            'decline_rate'      => $total > 0 ? round(($declined / $total) * 100, 1) : 0.0,
            'response_hours'    => $responseHours === null ? null : (float) $responseHours,
        ];
    }

    /** Month-by-month trend for the chart. */
    public static function monthlyTrend(int $months = 12, array $filters = []): array
    {
        $from = Dates::startOfMonth(Dates::addDays(Dates::today(), -30 * max(1, $months - 1)));
        $to   = Dates::endOfMonth(Dates::today());

        $filters['from'] = $filters['from'] ?? $from;
        $filters['to']   = $filters['to'] ?? $to;

        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT DATE_FORMAT(a.appointment_date, '%Y-%m') AS period,
                    COUNT(*)                        AS total,
                    SUM(a.status = 'completed')      AS completed,
                    SUM(a.status = 'cancelled')      AS cancelled,
                    SUM(a.status = 'declined')       AS declined,
                    SUM(a.status = 'no_show')        AS no_show,
                    SUM(a.status IN ('confirmed','rescheduled','checked_in')) AS scheduled,
                    SUM(a.status IN ('pending','info_requested')) AS pending
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY period
             ORDER BY period",
            $bindings
        );

        // Fill in months with no activity so the chart has no gaps.
        $series = [];
        $cursor = new \DateTimeImmutable(($filters['from'] ?? $from) . ' 00:00:00');
        $end    = new \DateTimeImmutable(($filters['to'] ?? $to) . ' 00:00:00');
        $byKey  = [];

        foreach ($rows as $row) {
            $byKey[$row['period']] = $row;
        }

        $guard = 0;
        while ($cursor <= $end && $guard < 60) {
            $key = $cursor->format('Y-m');
            $row = $byKey[$key] ?? [];

            $series[] = [
                'period'    => $key,
                'label'     => $cursor->format('M Y'),
                'short'     => $cursor->format('M'),
                'total'     => (int) ($row['total'] ?? 0),
                'completed' => (int) ($row['completed'] ?? 0),
                'cancelled' => (int) ($row['cancelled'] ?? 0),
                'declined'  => (int) ($row['declined'] ?? 0),
                'no_show'   => (int) ($row['no_show'] ?? 0),
                'scheduled' => (int) ($row['scheduled'] ?? 0),
                'pending'   => (int) ($row['pending'] ?? 0),
            ];

            $cursor = $cursor->modify('first day of next month');
            $guard++;
        }

        return $series;
    }

    public static function byCategory(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT COALESCE(c.name, 'Uncategorised') AS label,
                    COALESCE(c.colour, '#667085')      AS colour,
                    COUNT(*)                           AS total,
                    SUM(a.status = 'completed')         AS completed,
                    SUM(a.status = 'cancelled')         AS cancelled,
                    SUM(a.status = 'no_show')           AS no_show,
                    COALESCE(SUM(a.duration_minutes),0) AS minutes
             FROM appointments a
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY label, colour
             ORDER BY total DESC",
            $bindings
        );
    }

    public static function byMode(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT a.meeting_mode AS mode, COUNT(*) AS total
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY a.meeting_mode
             ORDER BY total DESC",
            $bindings
        );

        return array_map(
            static fn (array $r): array => [
                'label'  => NotificationService::modeLabel((string) $r['mode']),
                'mode'   => (string) $r['mode'],
                'total'  => (int) $r['total'],
                'colour' => match ((string) $r['mode']) {
                    'virtual'   => '#0E7090',
                    'telephone' => '#B54708',
                    default     => '#1557B0',
                },
            ],
            $rows
        );
    }

    public static function byStatus(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT a.status, COALESCE(s.name, a.status) AS label, COALESCE(s.colour,'#667085') AS colour,
                    COUNT(*) AS total
             FROM appointments a
             LEFT JOIN appointment_statuses s ON s.slug = a.status
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY a.status, label, colour
             ORDER BY total DESC",
            $bindings
        );
    }

    public static function roomUtilisation(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT COALESCE(r.name, 'No room assigned') AS label,
                    r.capacity,
                    r.room_type,
                    COUNT(*)                                       AS bookings,
                    COALESCE(SUM(a.duration_minutes), 0)            AS minutes,
                    COALESCE(SUM(a.number_of_visitors), 0)          AS visitors,
                    SUM(a.status = 'completed')                     AS completed,
                    SUM(a.status = 'cancelled')                     AS cancelled
             FROM appointments a
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY label, r.capacity, r.room_type
             ORDER BY bookings DESC",
            $bindings
        );
    }

    public static function topVisitors(array $filters, int $limit = 15): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT v.id, v.full_name, v.organization, v.email, v.phone, v.visitor_type, v.is_vip,
                    COUNT(*)                    AS total,
                    SUM(a.status = 'completed')  AS completed,
                    SUM(a.status = 'cancelled')  AS cancelled,
                    SUM(a.status = 'no_show')    AS no_show,
                    MAX(a.appointment_date)     AS last_date
             FROM appointments a
             JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY v.id, v.full_name, v.organization, v.email, v.phone, v.visitor_type, v.is_vip
             ORDER BY total DESC, v.full_name
             LIMIT " . max(1, $limit),
            $bindings
        );
    }

    public static function topOrganisations(array $filters, int $limit = 12): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT v.organization AS label,
                    COUNT(*)                    AS total,
                    COUNT(DISTINCT v.id)        AS people,
                    SUM(a.status = 'completed')  AS completed
             FROM appointments a
             JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause AND v.organization IS NOT NULL AND v.organization <> ''
             GROUP BY v.organization
             ORDER BY total DESC
             LIMIT " . max(1, $limit),
            $bindings
        );
    }

    /** New versus returning visitors within the period. */
    public static function visitorMix(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT visitor_id, COUNT(*) AS visits FROM (
                SELECT a.visitor_id
                FROM appointments a
                LEFT JOIN visitors v ON v.id = a.visitor_id
                WHERE $clause AND a.visitor_id IS NOT NULL
             ) t GROUP BY visitor_id",
            $bindings
        );

        $first  = 0;
        $repeat = 0;

        foreach ($rows as $row) {
            if ((int) $row['visits'] > 1) {
                $repeat++;
            } else {
                $first++;
            }
        }

        return [
            ['label' => 'Visited once', 'total' => $first, 'colour' => '#1557B0'],
            ['label' => 'Returning visitors', 'total' => $repeat, 'colour' => '#C9A227'],
        ];
    }

    /** Demand by hour of day — helps the office plan the diary. */
    public static function byHour(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT HOUR(a.start_time) AS hour, COUNT(*) AS total
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY hour ORDER BY hour",
            $bindings
        );

        $byHour = [];
        foreach ($rows as $row) {
            $byHour[(int) $row['hour']] = (int) $row['total'];
        }

        $series = [];
        for ($hour = 7; $hour <= 18; $hour++) {
            $series[] = [
                'label'  => Dates::humanTime(sprintf('%02d:00:00', $hour)),
                'short'  => sprintf('%02d', $hour),
                'total'  => $byHour[$hour] ?? 0,
                'colour' => '#1557B0',
            ];
        }

        return $series;
    }

    public static function byWeekday(array $filters): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT DAYOFWEEK(a.appointment_date) AS dow, COUNT(*) AS total
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause
             GROUP BY dow ORDER BY dow",
            $bindings
        );

        // MySQL DAYOFWEEK: 1 = Sunday … 7 = Saturday
        $byDow = [];
        foreach ($rows as $row) {
            $byDow[(int) $row['dow']] = (int) $row['total'];
        }

        $series = [];
        for ($dow = 1; $dow <= 7; $dow++) {
            $series[] = [
                'label'  => Dates::dayName($dow - 1),
                'short'  => substr(Dates::dayName($dow - 1), 0, 3),
                'total'  => $byDow[$dow] ?? 0,
                'colour' => '#1557B0',
            ];
        }

        return $series;
    }

    /** Cancellations with reasons and who called them off. */
    public static function cancellations(array $filters, int $limit = 100): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        $rows = Database::all(
            "SELECT a.id, a.reference, a.appointment_date, a.start_time, a.title, a.is_private,
                    a.cancellation_reason, a.cancelled_by_visitor, a.cancelled_at,
                    v.full_name AS visitor_name, v.organization AS visitor_organization,
                    c.name AS category_name,
                    u.first_name, u.last_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN users u ON u.id = a.cancelled_by
             WHERE $clause AND a.status = 'cancelled'
             ORDER BY a.cancelled_at DESC
             LIMIT " . max(1, $limit),
            $bindings
        );

        $split = Database::first(
            "SELECT SUM(a.cancelled_by_visitor = 1) AS by_visitor,
                    SUM(a.cancelled_by_visitor = 0) AS by_office
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE $clause AND a.status = 'cancelled'",
            $bindings
        ) ?? [];

        return [
            'rows'  => $rows,
            'split' => [
                ['label' => 'Cancelled by the office', 'total' => (int) ($split['by_office'] ?? 0), 'colour' => '#1557B0'],
                ['label' => 'Cancelled by the visitor', 'total' => (int) ($split['by_visitor'] ?? 0), 'colour' => '#C9A227'],
            ],
        ];
    }

    public static function noShows(array $filters, int $limit = 100): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT a.id, a.reference, a.appointment_date, a.start_time, a.title, a.is_private,
                    v.id AS visitor_id, v.full_name AS visitor_name, v.organization AS visitor_organization,
                    v.email AS visitor_email, v.phone AS visitor_phone,
                    c.name AS category_name,
                    (SELECT COUNT(*) FROM appointments x WHERE x.visitor_id = v.id AND x.status = 'no_show') AS visitor_no_shows
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             WHERE $clause AND a.status = 'no_show'
             ORDER BY a.appointment_date DESC
             LIMIT " . max(1, $limit),
            $bindings
        );
    }

    public static function followUpSummary(array $filters): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['from'])) {
            $where[]          = 'f.due_date >= :from';
            $bindings['from'] = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $where[]        = 'f.due_date <= :to';
            $bindings['to'] = $filters['to'];
        }

        $clause = implode(' AND ', $where);

        $row = Database::first(
            "SELECT COUNT(*) AS total,
                    SUM(f.status = 'pending')     AS pending,
                    SUM(f.status = 'in_progress') AS in_progress,
                    SUM(f.status = 'completed')   AS completed,
                    SUM(f.status = 'cancelled')   AS cancelled,
                    SUM(f.status IN ('pending','in_progress') AND f.due_date < CURDATE()) AS overdue
             FROM appointment_followups f WHERE $clause",
            $bindings
        ) ?? [];

        $byOwner = Database::all(
            "SELECT CONCAT(COALESCE(u.first_name,'Unassigned'), ' ', COALESCE(u.last_name,'')) AS label,
                    COUNT(*) AS total,
                    SUM(f.status = 'completed') AS completed,
                    SUM(f.status IN ('pending','in_progress') AND f.due_date < CURDATE()) AS overdue
             FROM appointment_followups f
             LEFT JOIN users u ON u.id = f.assigned_to
             WHERE $clause
             GROUP BY label ORDER BY total DESC",
            $bindings
        );

        return [
            'total'       => (int) ($row['total'] ?? 0),
            'pending'     => (int) ($row['pending'] ?? 0),
            'in_progress' => (int) ($row['in_progress'] ?? 0),
            'completed'   => (int) ($row['completed'] ?? 0),
            'cancelled'   => (int) ($row['cancelled'] ?? 0),
            'overdue'     => (int) ($row['overdue'] ?? 0),
            'by_owner'    => $byOwner,
        ];
    }

    /** Rows for the detailed appointment listing in exports. */
    public static function appointmentRows(array $filters, int $limit = 5000): array
    {
        ['clause' => $clause, 'bindings' => $bindings] = self::scope($filters);

        return Database::all(
            "SELECT a.reference, a.appointment_date, a.start_time, a.end_time, a.duration_minutes,
                    a.title, a.purpose, a.status, a.priority, a.meeting_mode, a.number_of_visitors,
                    a.is_private, a.reschedule_count, a.outcome, a.created_at, a.source,
                    v.full_name AS visitor_name, v.organization AS visitor_organization,
                    v.email AS visitor_email, v.phone AS visitor_phone, v.country AS visitor_country,
                    c.name AS category_name, r.name AS room_name,
                    s.name AS status_name,
                    CONCAT(COALESCE(ap.first_name,''),' ',COALESCE(ap.last_name,'')) AS approved_by_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             LEFT JOIN appointment_statuses s ON s.slug = a.status
             LEFT JOIN users ap ON ap.id = a.approved_by
             WHERE $clause
             ORDER BY a.appointment_date DESC, a.start_time DESC
             LIMIT " . max(1, $limit),
            $bindings
        );
    }

    /** Sensible default period: the current month. */
    public static function defaultPeriod(): array
    {
        return [
            'from' => Dates::startOfMonth(Dates::today()),
            'to'   => Dates::endOfMonth(Dates::today()),
        ];
    }

    public static function periodLabel(array $filters): string
    {
        $from = $filters['from'] ?? null;
        $to   = $filters['to'] ?? null;

        if ($from && $to) {
            return Dates::humanDate($from) . ' to ' . Dates::humanDate($to);
        }

        if ($from) {
            return 'From ' . Dates::humanDate($from);
        }

        if ($to) {
            return 'Up to ' . Dates::humanDate($to);
        }

        return 'All records';
    }
}
