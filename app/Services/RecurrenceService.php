<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;

/**
 * Recurring engagements — the weekly Management Meeting, the monthly Council
 * meeting, the Wednesday Senate sitting.
 *
 * A series is stored once in recurring_appointments; individual occurrences are
 * materialised as ordinary appointment rows a horizon ahead. That means an
 * occurrence can be moved, cancelled or annotated on its own without disturbing
 * the pattern, and the availability engine treats it exactly like any other
 * appointment.
 *
 * Edit scopes: this occurrence only, this and all future occurrences, or the
 * whole series.
 */
final class RecurrenceService
{
    /** How far ahead occurrences are generated. */
    private const HORIZON_DAYS = 120;

    /** @return array{ok:bool,message:string,id?:int,created?:int} */
    public static function createSeries(array $data): array
    {
        $frequency = self::frequency($data['frequency'] ?? 'weekly');
        $startDate = (string) $data['start_date'];
        $startTime = Dates::normaliseTime((string) $data['start_time']);
        $duration  = max(10, (int) ($data['duration_minutes'] ?? 60));

        $daysOfWeek = self::daysOfWeekCsv($data['days_of_week'] ?? []);

        if ($frequency === 'weekly' && $daysOfWeek === null) {
            // Default to the weekday of the start date.
            $daysOfWeek = (string) Dates::dayOfWeek($startDate);
        }

        $id = Database::insert('recurring_appointments', [
            'title'            => Str::limit((string) $data['title'], 175, ''),
            'purpose'          => isset($data['purpose']) ? Str::limit((string) $data['purpose'], 250, '') : null,
            'category_id'      => empty($data['category_id']) ? null : (int) $data['category_id'],
            'room_id'          => empty($data['room_id']) ? null : (int) $data['room_id'],
            'frequency'        => $frequency,
            'interval_value'   => max(1, min(12, (int) ($data['interval_value'] ?? 1))),
            'days_of_week'     => $daysOfWeek,
            'day_of_month'     => $frequency === 'monthly'
                ? max(1, min(31, (int) ($data['day_of_month'] ?? (int) substr($startDate, 8, 2))))
                : null,
            'start_date'       => $startDate,
            'end_date'         => !empty($data['end_date']) ? (string) $data['end_date'] : null,
            'start_time'       => $startTime,
            'duration_minutes' => $duration,
            'is_private'       => !empty($data['is_private']) ? 1 : 0,
            'status'           => 'active',
            'created_by'       => Auth::id(),
            'created_at'       => Dates::utcStamp(),
            'updated_at'       => Dates::utcStamp(),
        ]);

        $generated = self::generate($id);

        AuditService::log(
            'create',
            'Recurring meetings',
            sprintf('Created the recurring meeting "%s" (%s) and generated %d occurrence(s).',
                $data['title'], self::describe(self::find($id) ?? []), $generated['created']),
            'recurring_appointment',
            $id
        );

        return [
            'ok'      => true,
            'message' => sprintf(
                'Recurring meeting saved. %d occurrence%s scheduled%s.',
                $generated['created'],
                $generated['created'] === 1 ? '' : 's',
                $generated['skipped'] > 0 ? ', ' . $generated['skipped'] . ' skipped because of clashes' : ''
            ),
            'id'      => $id,
            'created' => $generated['created'],
        ];
    }

    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT r.*, c.name AS category_name, m.name AS room_name,
                    u.first_name, u.last_name,
                    (SELECT COUNT(*) FROM appointments a WHERE a.recurring_id = r.id) AS occurrence_count
             FROM recurring_appointments r
             LEFT JOIN appointment_categories c ON c.id = r.category_id
             LEFT JOIN meeting_rooms m ON m.id = r.room_id
             LEFT JOIN users u ON u.id = r.created_by
             WHERE r.id = ?',
            [$id]
        );
    }

    public static function all(): array
    {
        return Database::all(
            'SELECT r.*, c.name AS category_name, m.name AS room_name,
                    (SELECT COUNT(*) FROM appointments a
                      WHERE a.recurring_id = r.id AND a.appointment_date >= CURDATE()
                        AND a.status IN ("confirmed","rescheduled")) AS upcoming_count,
                    (SELECT COUNT(*) FROM appointments a WHERE a.recurring_id = r.id) AS occurrence_count
             FROM recurring_appointments r
             LEFT JOIN appointment_categories c ON c.id = r.category_id
             LEFT JOIN meeting_rooms m ON m.id = r.room_id
             ORDER BY FIELD(r.status,"active","paused","ended"), r.start_time'
        );
    }

    public static function occurrences(int $seriesId, int $limit = 30): array
    {
        return Database::all(
            'SELECT a.*, m.name AS room_name
             FROM appointments a
             LEFT JOIN meeting_rooms m ON m.id = a.room_id
             WHERE a.recurring_id = ?
             ORDER BY a.appointment_date DESC
             LIMIT ' . max(1, $limit),
            [$seriesId]
        );
    }

    /**
     * Materialise occurrences up to the horizon.
     *
     * @return array{created:int,skipped:int,clashes:array<int,string>}
     */
    public static function generate(int $seriesId, ?string $fromDate = null): array
    {
        $series = Database::first('SELECT * FROM recurring_appointments WHERE id = ?', [$seriesId]);

        if ($series === null || $series['status'] !== 'active') {
            return ['created' => 0, 'skipped' => 0, 'clashes' => []];
        }

        $from    = $fromDate ?? max((string) $series['start_date'], Dates::today());
        $horizon = Dates::addDays(Dates::today(), self::HORIZON_DAYS);

        if ($series['end_date'] !== null && $series['end_date'] < $horizon) {
            $horizon = (string) $series['end_date'];
        }

        $dates    = self::occurrenceDates($series, $from, $horizon);
        $created  = 0;
        $skipped  = 0;
        $clashes  = [];
        $autoConfirm = Settings::bool('auto_approve_recurring', true);

        foreach ($dates as $date) {
            $exists = Database::value(
                'SELECT id FROM appointments WHERE recurring_id = ? AND appointment_date = ?',
                [$seriesId, $date]
            );

            if ($exists !== null) {
                continue;
            }

            // Never schedule an office meeting on a public holiday or a day the
            // office is closed. A monthly series pinned to a date will land on a
            // weekend from time to time; that occurrence is reported and skipped
            // rather than silently moved, so the office decides what to do.
            if (AvailabilityService::holidaysOn($date) !== []) {
                $skipped++;
                $clashes[] = Dates::shortDate($date) . ' — public holiday';
                continue;
            }

            $rule = AvailabilityService::rule($date);

            if ($rule === null || !$rule['is_working_day']) {
                $skipped++;
                $clashes[] = Dates::shortDate($date) . ' — ' . Dates::dayName(Dates::dayOfWeek($date)) . ', office closed';
                continue;
            }

            $result = AppointmentService::create([
                'visitor_id'       => null,
                'category_id'      => $series['category_id'],
                'room_id'          => $series['room_id'],
                'recurring_id'     => $seriesId,
                'title'            => (string) $series['title'],
                'purpose'          => $series['purpose'],
                'appointment_date' => $date,
                'start_time'       => (string) $series['start_time'],
                'duration_minutes' => (int) $series['duration_minutes'],
                'meeting_mode'     => 'physical',
                'status'           => $autoConfirm ? 'confirmed' : 'pending',
                'source'           => 'recurring',
                'is_private'       => (int) $series['is_private'],
                'number_of_visitors' => 1,
                'history_reason'   => 'Generated from the recurring series "' . $series['title'] . '"',
                'allow_outside_hours' => true,
                'ignore_notice'    => true,
            ]);

            if ($result['ok']) {
                $created++;
            } else {
                $skipped++;
                $clashes[] = Dates::shortDate($date) . ' — ' . $result['message'];
            }
        }

        Database::update('recurring_appointments', [
            'last_generated' => Dates::today(),
            'updated_at'     => Dates::utcStamp(),
        ], 'id = :id', ['id' => $seriesId]);

        return ['created' => $created, 'skipped' => $skipped, 'clashes' => $clashes];
    }

    /** @return string[] dates in Y-m-d */
    public static function occurrenceDates(array $series, string $from, string $to): array
    {
        $dates    = [];
        $interval = max(1, (int) $series['interval_value']);
        $start    = (string) $series['start_date'];

        if ($to < $from) {
            return [];
        }

        switch ((string) $series['frequency']) {
            case 'daily':
                $cursor = $start;
                while ($cursor <= $to) {
                    if ($cursor >= $from) {
                        $dates[] = $cursor;
                    }
                    $cursor = Dates::addDays($cursor, $interval);
                }
                break;

            case 'weekly':
            case 'custom':
                $days = array_map('intval', array_filter(explode(',', (string) $series['days_of_week']), 'strlen'));

                if ($days === []) {
                    $days = [Dates::dayOfWeek($start)];
                }

                // Walk week by week from the week the series starts.
                $weekCursor = Dates::startOfWeek($start);
                $weekIndex  = 0;

                while ($weekCursor <= $to) {
                    if ($weekIndex % $interval === 0) {
                        foreach ($days as $day) {
                            $date = Dates::addDays($weekCursor, $day);

                            if ($date >= $from && $date >= $start && $date <= $to) {
                                $dates[] = $date;
                            }
                        }
                    }

                    $weekCursor = Dates::addDays($weekCursor, 7);
                    $weekIndex++;
                }
                break;

            case 'monthly':
                $dayOfMonth = max(1, min(31, (int) ($series['day_of_month'] ?: substr($start, 8, 2))));
                $cursor     = new \DateTimeImmutable(substr($start, 0, 8) . '01', Dates::timezone());
                $limit      = new \DateTimeImmutable($to, Dates::timezone());
                $monthIndex = 0;

                while ($cursor <= $limit) {
                    if ($monthIndex % $interval === 0) {
                        $daysInMonth = (int) $cursor->format('t');
                        $day         = min($dayOfMonth, $daysInMonth);
                        $date        = $cursor->format('Y-m-') . sprintf('%02d', $day);

                        if ($date >= $from && $date >= $start && $date <= $to) {
                            $dates[] = $date;
                        }
                    }

                    $cursor = $cursor->modify('+1 month');
                    $monthIndex++;
                }
                break;
        }

        sort($dates);

        return array_values(array_unique($dates));
    }

    /**
     * Update a series.
     *
     * @param string $scope 'future' regenerates upcoming occurrences;
     *                      'series' also rewrites past ones that are still open.
     */
    public static function updateSeries(int $seriesId, array $data, string $scope = 'future'): array
    {
        $series = Database::first('SELECT * FROM recurring_appointments WHERE id = ?', [$seriesId]);

        if ($series === null) {
            return ['ok' => false, 'message' => 'That recurring meeting could not be found.'];
        }

        $frequency = self::frequency($data['frequency'] ?? $series['frequency']);

        Database::update('recurring_appointments', [
            'title'            => Str::limit((string) ($data['title'] ?? $series['title']), 175, ''),
            'purpose'          => isset($data['purpose']) ? Str::limit((string) $data['purpose'], 250, '') : $series['purpose'],
            'category_id'      => empty($data['category_id']) ? null : (int) $data['category_id'],
            'room_id'          => empty($data['room_id']) ? null : (int) $data['room_id'],
            'frequency'        => $frequency,
            'interval_value'   => max(1, min(12, (int) ($data['interval_value'] ?? $series['interval_value']))),
            'days_of_week'     => self::daysOfWeekCsv($data['days_of_week'] ?? []) ?? $series['days_of_week'],
            'day_of_month'     => $frequency === 'monthly'
                ? max(1, min(31, (int) ($data['day_of_month'] ?? $series['day_of_month'] ?? 1)))
                : null,
            'start_date'       => (string) ($data['start_date'] ?? $series['start_date']),
            'end_date'         => !empty($data['end_date']) ? (string) $data['end_date'] : null,
            'start_time'       => Dates::normaliseTime((string) ($data['start_time'] ?? $series['start_time'])),
            'duration_minutes' => max(10, (int) ($data['duration_minutes'] ?? $series['duration_minutes'])),
            'is_private'       => !empty($data['is_private']) ? 1 : 0,
            'status'           => in_array($data['status'] ?? '', ['active', 'paused', 'ended'], true)
                ? (string) $data['status']
                : (string) $series['status'],
            'updated_at'       => Dates::utcStamp(),
        ], 'id = :id', ['id' => $seriesId]);

        // Remove upcoming generated occurrences that nobody has touched, then rebuild.
        $cutoff  = $scope === 'series' ? '1970-01-01' : Dates::today();
        $removed = Database::run(
            'DELETE FROM appointments
             WHERE recurring_id = ? AND appointment_date >= ?
               AND status IN ("confirmed","pending","rescheduled")
               AND id NOT IN (SELECT DISTINCT appointment_id FROM appointment_notes WHERE appointment_id IS NOT NULL)',
            [$seriesId, $cutoff]
        )->rowCount();

        $generated = self::generate($seriesId, $cutoff === '1970-01-01' ? (string) ($data['start_date'] ?? $series['start_date']) : null);

        AuditService::log(
            'update',
            'Recurring meetings',
            sprintf('Updated the recurring meeting "%s": removed %d upcoming occurrence(s), created %d.',
                $data['title'] ?? $series['title'], $removed, $generated['created']),
            'recurring_appointment',
            $seriesId,
            $series,
            $data
        );

        return [
            'ok'      => true,
            'message' => sprintf('Series updated. %d occurrence(s) rescheduled.', $generated['created']),
        ];
    }

    /** End a series. Optionally remove upcoming occurrences too. */
    public static function endSeries(int $seriesId, bool $removeUpcoming = true): array
    {
        $series = Database::first('SELECT * FROM recurring_appointments WHERE id = ?', [$seriesId]);

        if ($series === null) {
            return ['ok' => false, 'message' => 'That recurring meeting could not be found.'];
        }

        Database::update('recurring_appointments', [
            'status'     => 'ended',
            'end_date'   => Dates::today(),
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $seriesId]);

        $cancelled = 0;

        if ($removeUpcoming) {
            $upcoming = Database::all(
                'SELECT id FROM appointments
                 WHERE recurring_id = ? AND appointment_date >= ? AND status IN ("confirmed","pending","rescheduled")',
                [$seriesId, Dates::today()]
            );

            foreach ($upcoming as $row) {
                $result = AppointmentService::cancel(
                    (int) $row['id'],
                    'The recurring series "' . $series['title'] . '" was ended.',
                    false,
                    false
                );

                if ($result['ok']) {
                    $cancelled++;
                }
            }
        }

        AuditService::log(
            'end',
            'Recurring meetings',
            sprintf('Ended the recurring meeting "%s" and cancelled %d upcoming occurrence(s).', $series['title'], $cancelled),
            'recurring_appointment',
            $seriesId
        );

        return [
            'ok'      => true,
            'message' => sprintf('Series ended%s.', $cancelled > 0 ? ' and ' . $cancelled . ' upcoming meeting(s) cancelled' : ''),
        ];
    }

    /** Top up every active series — run by the daily scheduled task. */
    public static function generateAll(): array
    {
        $total   = ['created' => 0, 'skipped' => 0];
        $series  = Database::all('SELECT id FROM recurring_appointments WHERE status = "active"');

        foreach ($series as $row) {
            $result             = self::generate((int) $row['id']);
            $total['created']  += $result['created'];
            $total['skipped']  += $result['skipped'];
        }

        if ($total['created'] > 0) {
            AuditService::system(
                'generate_recurring',
                'Recurring meetings',
                sprintf('Generated %d recurring occurrence(s); %d skipped.', $total['created'], $total['skipped'])
            );
        }

        return $total;
    }

    /** "Every Wednesday at 10:00 AM", "Monthly on day 15" */
    public static function describe(array $series): string
    {
        if ($series === []) {
            return '';
        }

        $time     = Dates::humanTime((string) $series['start_time']);
        $interval = (int) ($series['interval_value'] ?? 1);

        switch ((string) $series['frequency']) {
            case 'daily':
                $prefix = $interval === 1 ? 'Every day' : 'Every ' . $interval . ' days';
                break;

            case 'monthly':
                $day    = (int) ($series['day_of_month'] ?? 1);
                $prefix = ($interval === 1 ? 'Monthly' : 'Every ' . $interval . ' months')
                    . ' on day ' . $day;
                break;

            case 'weekly':
            case 'custom':
            default:
                $days  = array_filter(explode(',', (string) ($series['days_of_week'] ?? '')), 'strlen');
                $names = array_map(static fn (string $d): string => Dates::dayName((int) $d), $days);

                $prefix = ($interval === 1 ? 'Every ' : 'Every ' . $interval . ' weeks on ')
                    . ($names === [] ? 'week' : implode(', ', $names));
                break;
        }

        return $prefix . ' at ' . $time;
    }

    private static function frequency(mixed $frequency): string
    {
        $frequency = strtolower(trim((string) $frequency));

        return in_array($frequency, ['daily', 'weekly', 'monthly', 'custom'], true) ? $frequency : 'weekly';
    }

    private static function daysOfWeekCsv(mixed $days): ?string
    {
        if (!is_array($days) || $days === []) {
            return null;
        }

        $clean = [];
        foreach ($days as $day) {
            $value = (int) $day;
            if ($value >= 0 && $value <= 6) {
                $clean[$value] = $value;
            }
        }

        if ($clean === []) {
            return null;
        }

        ksort($clean);

        return implode(',', $clean);
    }
}
