<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;

/**
 * The availability engine.
 *
 * Everything that decides whether the Vice-Chancellor can be met at a given
 * moment goes through this class, so the public portal, the Secretary's calendar,
 * the drag-and-drop reschedule and the recurring-meeting generator all agree.
 *
 * It takes account of:
 *   • the weekly working pattern, including the lunch break;
 *   • public holidays (fixed and recurring);
 *   • blocked periods — leave, travel, conferences, official engagements;
 *   • appointments already on the schedule, including private ones;
 *   • a configurable buffer between meetings;
 *   • minimum notice and maximum advance-booking windows;
 *   • meeting-room occupancy.
 *
 * Public callers only ever learn "available" or "unavailable" with a neutral
 * reason — never who the Vice-Chancellor is meeting. That distinction is made by
 * the $forOffice flag, and enforced here rather than in the views.
 */
final class AvailabilityService
{
    /** Statuses that occupy the diary. */
    public static function blockingStatuses(): array
    {
        $statuses = array_column(
            Database::all('SELECT slug FROM appointment_statuses WHERE blocks_slot = 1'),
            'slug'
        );

        if ($statuses === []) {
            $statuses = ['confirmed', 'rescheduled', 'checked_in'];
        }

        // A request awaiting review normally holds its slot so two people cannot
        // both be promised the same time.
        if (Settings::bool('block_slots_for_pending', true)) {
            $statuses[] = 'pending';
        }

        return array_values(array_unique($statuses));
    }

    // ------------------------------------------------------- working pattern

    /** @return array{is_working_day:bool,start_time:string,end_time:string,break_start:?string,break_end:?string,slot_minutes:int}|null */
    public static function rule(string $date): ?array
    {
        static $cache = [];

        $dayOfWeek = Dates::dayOfWeek($date);

        if (!isset($cache[$dayOfWeek])) {
            $row = Database::first('SELECT * FROM availability_rules WHERE day_of_week = ?', [$dayOfWeek]);

            $cache[$dayOfWeek] = $row === null ? null : [
                'is_working_day' => (int) $row['is_working_day'] === 1,
                'start_time'     => (string) $row['start_time'],
                'end_time'       => (string) $row['end_time'],
                'break_start'    => $row['break_start'] ?: null,
                'break_end'      => $row['break_end'] ?: null,
                'slot_minutes'   => (int) $row['slot_minutes'],
            ];
        }

        return $cache[$dayOfWeek];
    }

    /** @return array<int, array{name:string, id:int}> */
    public static function holidaysOn(string $date): array
    {
        $monthDay = substr($date, 5); // MM-DD

        $rows = Database::all(
            'SELECT id, name FROM holidays
             WHERE holiday_date = ?
                OR (is_recurring_yearly = 1 AND DATE_FORMAT(holiday_date, "%m-%d") = ?)',
            [$date, $monthDay]
        );

        return array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']],
            $rows
        );
    }

    /**
     * Blocked periods that touch the given date, normalised to time intervals.
     *
     * @return array<int, array{id:int,title:string,reason_type:string,start:int,end:int,all_day:bool}>
     */
    public static function blocksOn(string $date): array
    {
        $rows = Database::all(
            'SELECT * FROM blocked_times WHERE start_date <= ? AND end_date >= ? ORDER BY start_date',
            [$date, $date]
        );

        $blocks = [];

        foreach ($rows as $row) {
            $allDay = (int) $row['is_all_day'] === 1 || $row['start_time'] === null;

            // A multi-day block only has partial times on its first and last day.
            $isFirst = $row['start_date'] === $date;
            $isLast  = $row['end_date'] === $date;
            $spans   = !$isFirst && !$isLast;

            if ($allDay || $spans) {
                $start = 0;
                $end   = 1440;
            } else {
                $start = $isFirst ? Dates::toMinutes((string) $row['start_time']) : 0;
                $end   = $isLast ? Dates::toMinutes((string) $row['end_time']) : 1440;

                if ($end <= $start) {
                    $end = 1440;
                }
            }

            $blocks[] = [
                'id'          => (int) $row['id'],
                'title'       => (string) $row['title'],
                'reason_type' => (string) $row['reason_type'],
                'start'       => $start,
                'end'         => $end,
                'all_day'     => $allDay || $spans,
            ];
        }

        return $blocks;
    }

    /**
     * Appointments occupying the diary on a date.
     *
     * @return array<int, array{id:int,reference:string,start:int,end:int,is_private:bool,title:string,status:string,room_id:?int}>
     */
    public static function busyOn(string $date, ?int $excludeAppointmentId = null): array
    {
        $statuses     = self::blockingStatuses();
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $bindings     = array_merge([$date], $statuses);

        $sql = "SELECT id, reference, title, start_time, end_time, is_private, status, room_id
                FROM appointments
                WHERE appointment_date = ? AND status IN ($placeholders)";

        if ($excludeAppointmentId !== null) {
            $sql       .= ' AND id <> ?';
            $bindings[] = $excludeAppointmentId;
        }

        $sql .= ' ORDER BY start_time';

        return array_map(
            static fn (array $r): array => [
                'id'         => (int) $r['id'],
                'reference'  => (string) $r['reference'],
                'title'      => (string) $r['title'],
                'start'      => Dates::toMinutes((string) $r['start_time']),
                'end'        => Dates::toMinutes((string) $r['end_time']),
                'is_private' => (int) $r['is_private'] === 1,
                'status'     => (string) $r['status'],
                'room_id'    => $r['room_id'] === null ? null : (int) $r['room_id'],
            ],
            Database::all($sql, $bindings)
        );
    }

    // ----------------------------------------------------------- slot engine

    /**
     * Every candidate slot on a date, with availability and a reason.
     *
     * @param bool $forOffice true for signed-in office staff (who may see what
     *                        occupies a slot); false for the public portal.
     * @return array<int, array{start:string,end:string,label:string,available:bool,reason:string,detail:?array}>
     */
    public static function slots(
        string $date,
        ?int $durationMinutes = null,
        bool $forOffice = false,
        ?int $excludeAppointmentId = null
    ): array {
        $rule = self::rule($date);

        if ($rule === null || !$rule['is_working_day']) {
            return [];
        }

        $duration = $durationMinutes ?? Settings::int('default_duration', 30);
        $duration = max(10, min(480, $duration));
        $buffer   = max(0, Settings::int('buffer_minutes', 10));
        $step     = max(5, $rule['slot_minutes']);

        $dayStart = Dates::toMinutes($rule['start_time']);
        $dayEnd   = Dates::toMinutes($rule['end_time']);

        $breakStart = $rule['break_start'] !== null ? Dates::toMinutes($rule['break_start']) : null;
        $breakEnd   = $rule['break_end'] !== null ? Dates::toMinutes($rule['break_end']) : null;

        $holidays = self::holidaysOn($date);
        $blocks   = self::blocksOn($date);
        $busy     = self::busyOn($date, $excludeAppointmentId);

        // Minimum notice / maximum advance window.
        $noticeCutoff = self::noticeCutoffMinutes($date);
        $tooFarAhead  = self::isBeyondBookingHorizon($date);

        $slots = [];

        for ($start = $dayStart; $start + $duration <= $dayEnd; $start += $step) {
            $end = $start + $duration;

            $available = true;
            $reason    = 'Available';
            $detail    = null;

            if ($holidays !== []) {
                $available = false;
                $reason    = $holidays[0]['name'] . ' — the University is closed';
            } elseif ($tooFarAhead) {
                $available = false;
                $reason    = 'Outside the booking window';
            } elseif ($noticeCutoff !== null && $start < $noticeCutoff) {
                $available = false;
                $reason    = 'Too soon — minimum notice required';
            } elseif ($breakStart !== null && $breakEnd !== null && $start < $breakEnd && $end > $breakStart) {
                $available = false;
                $reason    = 'Lunch break';
            }

            if ($available) {
                foreach ($blocks as $block) {
                    if ($start < $block['end'] && $end > $block['start']) {
                        $available = false;
                        $reason    = $forOffice
                            ? $block['title'] . ' (' . str_replace('_', ' ', $block['reason_type']) . ')'
                            : 'Unavailable';
                        $detail    = $forOffice ? ['type' => 'block', 'id' => $block['id'], 'title' => $block['title']] : null;
                        break;
                    }
                }
            }

            if ($available) {
                foreach ($busy as $appointment) {
                    // The buffer widens each existing meeting on both sides.
                    if ($start < $appointment['end'] + $buffer && $end > $appointment['start'] - $buffer) {
                        $available = false;

                        if ($forOffice) {
                            $reason = $appointment['is_private']
                                ? 'Private appointment'
                                : $appointment['title'];
                            $detail = [
                                'type'      => 'appointment',
                                'id'        => $appointment['id'],
                                'reference' => $appointment['reference'],
                                'private'   => $appointment['is_private'],
                            ];
                        } else {
                            // The public is told nothing about who is in the diary.
                            $reason = 'Unavailable';
                        }
                        break;
                    }
                }
            }

            $slots[] = [
                'start'     => Dates::fromMinutes($start),
                'end'       => Dates::fromMinutes($end),
                'label'     => Dates::humanTime(Dates::fromMinutes($start)),
                'available' => $available,
                'reason'    => $reason,
                'detail'    => $detail,
            ];
        }

        return $slots;
    }

    /** Only the free slots, for the public date/time picker. */
    public static function availableSlots(string $date, ?int $durationMinutes = null, ?int $excludeAppointmentId = null): array
    {
        return array_values(array_filter(
            self::slots($date, $durationMinutes, false, $excludeAppointmentId),
            static fn (array $slot): bool => $slot['available']
        ));
    }

    /**
     * The authoritative check before writing an appointment.
     *
     * @return array{ok:bool,reason:string,code:string}
     */
    public static function check(
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $excludeAppointmentId = null,
        ?int $roomId = null,
        bool $allowOutsideHours = false,
        bool $ignoreNotice = false
    ): array {
        if (!\App\Core\Validator::isDate($date)) {
            return ['ok' => false, 'reason' => 'That is not a valid date.', 'code' => 'invalid_date'];
        }

        $start = Dates::toMinutes($startTime);
        $end   = $start + max(5, $durationMinutes);

        if ($end > 1440) {
            return ['ok' => false, 'reason' => 'The meeting would run past midnight.', 'code' => 'overnight'];
        }

        $holidays = self::holidaysOn($date);
        if ($holidays !== [] && !$allowOutsideHours) {
            return [
                'ok'     => false,
                'reason' => $holidays[0]['name'] . ' is a public holiday and the University is closed.',
                'code'   => 'holiday',
            ];
        }

        $rule = self::rule($date);

        if (!$allowOutsideHours) {
            if ($rule === null || !$rule['is_working_day']) {
                return [
                    'ok'     => false,
                    'reason' => Dates::dayName(Dates::dayOfWeek($date)) . ' is not a working day for the office.',
                    'code'   => 'closed',
                ];
            }

            $dayStart = Dates::toMinutes($rule['start_time']);
            $dayEnd   = Dates::toMinutes($rule['end_time']);

            if ($start < $dayStart || $end > $dayEnd) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        'That falls outside office hours (%s to %s on a %s).',
                        Dates::humanTime($rule['start_time']),
                        Dates::humanTime($rule['end_time']),
                        Dates::dayName(Dates::dayOfWeek($date))
                    ),
                    'code'   => 'outside_hours',
                ];
            }

            if ($rule['break_start'] !== null && $rule['break_end'] !== null) {
                $breakStart = Dates::toMinutes($rule['break_start']);
                $breakEnd   = Dates::toMinutes($rule['break_end']);

                if ($start < $breakEnd && $end > $breakStart) {
                    return [
                        'ok'     => false,
                        'reason' => sprintf(
                            'That overlaps the lunch break (%s to %s).',
                            Dates::humanTime($rule['break_start']),
                            Dates::humanTime($rule['break_end'])
                        ),
                        'code'   => 'break',
                    ];
                }
            }
        }

        if (!$ignoreNotice) {
            $notice = self::noticeCutoffMinutes($date);
            if ($notice !== null && $start < $notice) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        'The office requires at least %d hours\' notice.',
                        Settings::int('min_notice_hours', 24)
                    ),
                    'code'   => 'notice',
                ];
            }

            if (self::isBeyondBookingHorizon($date)) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        'Appointments can only be requested up to %d days ahead.',
                        Settings::int('max_advance_days', 120)
                    ),
                    'code'   => 'horizon',
                ];
            }
        }

        foreach (self::blocksOn($date) as $block) {
            if ($start < $block['end'] && $end > $block['start']) {
                return [
                    'ok'     => false,
                    'reason' => 'That time is blocked: ' . $block['title'] . '.',
                    'code'   => 'blocked',
                ];
            }
        }

        $buffer = max(0, Settings::int('buffer_minutes', 10));

        foreach (self::busyOn($date, $excludeAppointmentId) as $appointment) {
            // Direct overlap is always a clash.
            if ($start < $appointment['end'] && $end > $appointment['start']) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        'That clashes with %s (%s–%s).',
                        $appointment['is_private'] ? 'a private appointment' : $appointment['reference'],
                        Dates::humanTime(Dates::fromMinutes($appointment['start'])),
                        Dates::humanTime(Dates::fromMinutes($appointment['end']))
                    ),
                    'code'   => 'clash',
                ];
            }

            // Otherwise the buffer must be respected.
            if ($buffer > 0 && $start < $appointment['end'] + $buffer && $end > $appointment['start'] - $buffer) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        'That leaves less than the %d-minute gap the office keeps between meetings (%s ends at %s).',
                        $buffer,
                        $appointment['is_private'] ? 'a private appointment' : $appointment['reference'],
                        Dates::humanTime(Dates::fromMinutes($appointment['end']))
                    ),
                    'code'   => 'buffer',
                ];
            }
        }

        if ($roomId !== null && $roomId > 0) {
            $roomCheck = self::roomAvailable($roomId, $date, $startTime, $durationMinutes, $excludeAppointmentId);
            if (!$roomCheck['ok']) {
                return $roomCheck;
            }
        }

        return ['ok' => true, 'reason' => 'That time is free.', 'code' => 'ok'];
    }

    /** @return array{ok:bool,reason:string,code:string} */
    public static function roomAvailable(
        int $roomId,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $excludeAppointmentId = null
    ): array {
        $room = Database::first('SELECT * FROM meeting_rooms WHERE id = ?', [$roomId]);

        if ($room === null) {
            return ['ok' => false, 'reason' => 'That meeting room no longer exists.', 'code' => 'room_missing'];
        }

        if ($room['status'] !== 'available') {
            return [
                'ok'     => false,
                'reason' => $room['name'] . ' is currently marked as ' . $room['status'] . '.',
                'code'   => 'room_unavailable',
            ];
        }

        // Virtual rooms have no physical capacity limit.
        if ($room['room_type'] === 'virtual') {
            return ['ok' => true, 'reason' => 'Virtual room available.', 'code' => 'ok'];
        }

        $start = Dates::toMinutes($startTime);
        $end   = $start + $durationMinutes;

        foreach (self::busyOn($date, $excludeAppointmentId) as $appointment) {
            if ($appointment['room_id'] === $roomId && $start < $appointment['end'] && $end > $appointment['start']) {
                return [
                    'ok'     => false,
                    'reason' => sprintf(
                        '%s is already booked from %s to %s.',
                        $room['name'],
                        Dates::humanTime(Dates::fromMinutes($appointment['start'])),
                        Dates::humanTime(Dates::fromMinutes($appointment['end']))
                    ),
                    'code'   => 'room_clash',
                ];
            }
        }

        return ['ok' => true, 'reason' => $room['name'] . ' is free.', 'code' => 'ok'];
    }

    /** Rooms that are free for a given slot — powers the room picker. */
    public static function freeRooms(string $date, string $startTime, int $durationMinutes, ?int $excludeAppointmentId = null): array
    {
        $rooms = Database::all('SELECT * FROM meeting_rooms WHERE status = "available" ORDER BY sort_order, name');
        $out   = [];

        foreach ($rooms as $room) {
            $check         = self::roomAvailable((int) $room['id'], $date, $startTime, $durationMinutes, $excludeAppointmentId);
            $room['free']  = $check['ok'];
            $room['note']  = $check['ok'] ? null : $check['reason'];
            $out[]         = $room;
        }

        return $out;
    }

    // ------------------------------------------------------- day-level views

    /**
     * One-line summary of a date, used by the public calendar and the month grid.
     *
     * @return array{date:string,state:string,label:string,free:int,total:int,note:?string}
     */
    public static function dayStatus(string $date, ?int $durationMinutes = null, bool $forOffice = false): array
    {
        // A date in the past is not "fully booked" — it has simply gone.
        if ($date < Dates::today()) {
            $rule = self::rule($date);

            return [
                'date'  => $date,
                'state' => 'past',
                'label' => 'Past',
                'free'  => 0,
                'total' => 0,
                'note'  => $rule !== null && $rule['is_working_day'] ? null : 'Office closed',
            ];
        }

        $holidays = self::holidaysOn($date);

        if ($holidays !== []) {
            return [
                'date'  => $date,
                'state' => 'holiday',
                'label' => 'Public holiday',
                'free'  => 0,
                'total' => 0,
                'note'  => $holidays[0]['name'],
            ];
        }

        $rule = self::rule($date);

        if ($rule === null || !$rule['is_working_day']) {
            return [
                'date'  => $date,
                'state' => 'closed',
                'label' => 'Office closed',
                'free'  => 0,
                'total' => 0,
                'note'  => Dates::dayName(Dates::dayOfWeek($date)),
            ];
        }

        if (!$forOffice && self::isBeyondBookingHorizon($date)) {
            return [
                'date'  => $date,
                'state' => 'closed',
                'label' => 'Outside booking window',
                'free'  => 0,
                'total' => 0,
                'note'  => null,
            ];
        }

        $blocks   = self::blocksOn($date);
        $fullyOut = false;

        foreach ($blocks as $block) {
            if ($block['all_day']) {
                $fullyOut = true;
                break;
            }
        }

        if ($fullyOut) {
            return [
                'date'  => $date,
                'state' => 'blocked',
                'label' => $forOffice ? ($blocks[0]['title'] ?? 'Blocked') : 'Unavailable',
                'free'  => 0,
                'total' => 0,
                'note'  => $forOffice ? str_replace('_', ' ', $blocks[0]['reason_type'] ?? '') : null,
            ];
        }

        $slots = self::slots($date, $durationMinutes, $forOffice);
        $free  = count(array_filter($slots, static fn (array $s): bool => $s['available']));
        $total = count($slots);

        if ($total === 0) {
            return ['date' => $date, 'state' => 'closed', 'label' => 'No slots', 'free' => 0, 'total' => 0, 'note' => null];
        }

        if ($free === 0) {
            return ['date' => $date, 'state' => 'full', 'label' => 'Fully booked', 'free' => 0, 'total' => $total, 'note' => null];
        }

        return [
            'date'  => $date,
            'state' => $free <= 2 ? 'limited' : 'open',
            'label' => $free . ' time' . ($free === 1 ? '' : 's') . ' available',
            'free'  => $free,
            'total' => $total,
            'note'  => null,
        ];
    }

    /**
     * Availability for a whole month, in one pass — used by the public picker so
     * it does not have to make thirty requests.
     *
     * @return array<string, array>
     */
    public static function monthOverview(int $year, int $month, ?int $durationMinutes = null, bool $forOffice = false): array
    {
        $month  = max(1, min(12, $month));
        $first  = sprintf('%04d-%02d-01', $year, $month);
        $days   = (int) (new \DateTimeImmutable($first))->format('t');
        $result = [];

        for ($day = 1; $day <= $days; $day++) {
            $date          = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $result[$date] = self::dayStatus($date, $durationMinutes, $forOffice);
        }

        return $result;
    }

    /**
     * The next N free slots from a starting date — used for "suggest an
     * alternative time" and the Secretary's quick-book control.
     *
     * @return array<int, array{date:string,start:string,end:string,label:string}>
     */
    public static function nextAvailable(string $fromDate, int $durationMinutes, int $limit = 6, int $searchDays = 45): array
    {
        $found = [];
        $date  = $fromDate;

        for ($i = 0; $i < $searchDays && count($found) < $limit; $i++) {
            foreach (self::availableSlots($date, $durationMinutes) as $slot) {
                $found[] = [
                    'date'  => $date,
                    'start' => $slot['start'],
                    'end'   => $slot['end'],
                    'label' => Dates::shortDate($date) . ' · ' . $slot['label'],
                ];

                if (count($found) >= $limit) {
                    break;
                }
            }

            $date = Dates::addDays($date, 1);
        }

        return $found;
    }

    // ------------------------------------------------------------- windows

    /**
     * The earliest minute-of-day that satisfies the minimum-notice rule, or null
     * when the whole date is far enough ahead.
     */
    private static function noticeCutoffMinutes(string $date): ?int
    {
        $noticeHours = Settings::int('min_notice_hours', 24);

        if ($noticeHours <= 0) {
            return null;
        }

        $earliest = Dates::now()->modify('+' . $noticeHours . ' hours');
        $cutDate  = $earliest->format('Y-m-d');

        if ($date > $cutDate) {
            return null;   // any time on this date is fine
        }

        if ($date < $cutDate) {
            return 1440;   // no time on this date is acceptable
        }

        return (int) $earliest->format('G') * 60 + (int) $earliest->format('i');
    }

    public static function isBeyondBookingHorizon(string $date): bool
    {
        $maxDays = Settings::int('max_advance_days', 120);

        if ($maxDays <= 0) {
            return false;
        }

        return $date > Dates::addDays(Dates::today(), $maxDays);
    }

    /** The window the public portal will accept, for the date input min/max. */
    public static function publicDateWindow(): array
    {
        $noticeHours = Settings::int('min_notice_hours', 24);
        $earliest    = Dates::now()->modify('+' . max(0, $noticeHours) . ' hours')->format('Y-m-d');

        return [
            'min' => $earliest,
            'max' => Dates::addDays(Dates::today(), max(1, Settings::int('max_advance_days', 120))),
        ];
    }

    /**
     * Timeline of a day for the office: appointments, blocks and free gaps in
     * chronological order. This is what the dashboard "Today's schedule" renders.
     */
    public static function daySchedule(string $date, bool $includePrivateDetail = false): array
    {
        $items = [];

        $appointments = Database::all(
            'SELECT a.*, v.full_name AS visitor_name, v.organization AS visitor_organization,
                    c.name AS category_name, c.colour AS category_colour, r.name AS room_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE a.appointment_date = ?
               AND a.status IN ("confirmed","rescheduled","checked_in","completed","no_show","pending")
             ORDER BY a.start_time',
            [$date]
        );

        foreach ($appointments as $appointment) {
            $private = (int) $appointment['is_private'] === 1;

            $items[] = [
                'kind'         => 'appointment',
                'start'        => (string) $appointment['start_time'],
                'end'          => (string) $appointment['end_time'],
                'start_minute' => Dates::toMinutes((string) $appointment['start_time']),
                'id'           => (int) $appointment['id'],
                'reference'    => (string) $appointment['reference'],
                'title'        => ($private && !$includePrivateDetail) ? 'Private appointment' : (string) $appointment['title'],
                'subtitle'     => ($private && !$includePrivateDetail)
                    ? 'Details restricted'
                    : trim((string) ($appointment['visitor_name'] ?? '') . (($appointment['visitor_organization'] ?? '') !== '' ? ' · ' . $appointment['visitor_organization'] : '')),
                'location'     => ($private && !$includePrivateDetail) ? null : ((string) ($appointment['room_name'] ?? $appointment['location_text'] ?? '')),
                'status'       => (string) $appointment['status'],
                'is_private'   => $private,
                'colour'       => (string) ($appointment['category_colour'] ?? '#1557B0'),
                'category'     => ($private && !$includePrivateDetail) ? null : ($appointment['category_name'] ?? null),
                'mode'         => (string) $appointment['meeting_mode'],
                'visitors'     => (int) $appointment['number_of_visitors'],
            ];
        }

        foreach (self::blocksOn($date) as $block) {
            $items[] = [
                'kind'         => 'block',
                'start'        => Dates::fromMinutes($block['start']),
                'end'          => Dates::fromMinutes($block['end']),
                'start_minute' => $block['start'],
                'id'           => $block['id'],
                'reference'    => null,
                'title'        => $block['title'],
                'subtitle'     => ucfirst(str_replace('_', ' ', $block['reason_type'])),
                'location'     => null,
                'status'       => 'blocked',
                'is_private'   => false,
                'colour'       => '#98A2B3',
                'category'     => null,
                'mode'         => null,
                'visitors'     => 0,
                'all_day'      => $block['all_day'],
            ];
        }

        foreach (self::holidaysOn($date) as $holiday) {
            $items[] = [
                'kind'         => 'holiday',
                'start'        => '00:00:00',
                'end'          => '23:59:00',
                'start_minute' => -1,
                'id'           => $holiday['id'],
                'reference'    => null,
                'title'        => $holiday['name'],
                'subtitle'     => 'Public holiday — the University is closed',
                'location'     => null,
                'status'       => 'holiday',
                'is_private'   => false,
                'colour'       => '#B54708',
                'category'     => null,
                'mode'         => null,
                'visitors'     => 0,
                'all_day'      => true,
            ];
        }

        usort($items, static fn (array $a, array $b): int => $a['start_minute'] <=> $b['start_minute']);

        return $items;
    }
}
