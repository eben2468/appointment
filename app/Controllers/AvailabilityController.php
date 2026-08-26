<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Str;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\AvailabilityService;

/**
 * Working hours, blocked periods and public holidays — the three things that
 * decide when the Vice-Chancellor can be met.
 */
final class AvailabilityController extends Controller
{
    public function index(): void
    {
        $rules = Database::all('SELECT * FROM availability_rules ORDER BY day_of_week');

        // Present Monday first, as an office diary does.
        usort($rules, static function (array $a, array $b): int {
            $order = [1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 0 => 6];

            return ($order[(int) $a['day_of_week']] ?? 9) <=> ($order[(int) $b['day_of_week']] ?? 9);
        });

        $blocks = Database::all(
            'SELECT b.*, u.first_name, u.last_name
             FROM blocked_times b
             LEFT JOIN users u ON u.id = b.created_by
             WHERE b.end_date >= ?
             ORDER BY b.start_date',
            [Dates::addDays(Dates::today(), -30)]
        );

        $holidays = Database::all('SELECT * FROM holidays ORDER BY DATE_FORMAT(holiday_date, "%m-%d")');

        // A fortnight of capacity, so the effect of the settings is visible.
        $preview = [];

        for ($offset = 0; $offset < 14; $offset++) {
            $date      = Dates::addDays(Dates::today(), $offset);
            $status    = AvailabilityService::dayStatus($date, null, true);
            $preview[] = [
                'date'   => $date,
                'status' => $status,
                'booked' => (int) Database::value(
                    'SELECT COUNT(*) FROM appointments WHERE appointment_date = ?
                     AND status IN ("confirmed","rescheduled","checked_in")',
                    [$date]
                ),
            ];
        }

        $this->view('availability/index', [
            'title'       => 'Availability',
            'rules'       => $rules,
            'blocks'      => $blocks,
            'holidays'    => $holidays,
            'preview'     => $preview,
            'appointmentSettings' => [
                'default_duration'  => Settings::int('default_duration', 30),
                'buffer_minutes'    => Settings::int('buffer_minutes', 10),
                'min_notice_hours'  => Settings::int('min_notice_hours', 24),
                'max_advance_days'  => Settings::int('max_advance_days', 120),
                'block_pending'     => Settings::bool('block_slots_for_pending', true),
            ],
        ]);
    }

    // ------------------------------------------------------------ work pattern

    public function saveHours(): void
    {
        $days    = $this->request->array('days');
        $updated = 0;
        $before  = Database::all('SELECT * FROM availability_rules ORDER BY day_of_week');

        foreach ($days as $dayOfWeek => $row) {
            $dayOfWeek = (int) $dayOfWeek;

            if ($dayOfWeek < 0 || $dayOfWeek > 6) {
                continue;
            }

            $working = !empty($row['is_working_day']);
            $start   = Dates::normaliseTime((string) ($row['start_time'] ?? '08:00'));
            $end     = Dates::normaliseTime((string) ($row['end_time'] ?? '17:00'));

            if ($working && Dates::toMinutes($end) <= Dates::toMinutes($start)) {
                $this->back(
                    null,
                    'On ' . Dates::dayName($dayOfWeek) . ' the closing time must be later than the opening time.',
                    '/availability'
                );

                return;
            }

            $breakStart = !empty($row['break_start']) ? Dates::normaliseTime((string) $row['break_start']) : null;
            $breakEnd   = !empty($row['break_end']) ? Dates::normaliseTime((string) $row['break_end']) : null;

            if ($breakStart !== null && $breakEnd !== null && Dates::toMinutes($breakEnd) <= Dates::toMinutes($breakStart)) {
                $this->back(
                    null,
                    'On ' . Dates::dayName($dayOfWeek) . ' the break must end after it begins.',
                    '/availability'
                );

                return;
            }

            // A half-supplied break is treated as no break at all.
            if ($breakStart === null || $breakEnd === null) {
                $breakStart = null;
                $breakEnd   = null;
            }

            Database::update('availability_rules', [
                'is_working_day' => $working ? 1 : 0,
                'start_time'     => $start,
                'end_time'       => $end,
                'break_start'    => $breakStart,
                'break_end'      => $breakEnd,
                'slot_minutes'   => max(5, min(240, (int) ($row['slot_minutes'] ?? 30))),
                'notes'          => isset($row['notes']) ? Str::limit((string) $row['notes'], 240, '') : null,
                'updated_by'     => Auth::id(),
                'updated_at'     => Dates::utcStamp(),
            ], 'day_of_week = :dow', ['dow' => $dayOfWeek]);

            $updated++;
        }

        AuditService::log(
            'update',
            'Availability',
            'Updated the weekly working pattern for the Office of the Vice-Chancellor.',
            'availability',
            null,
            ['days' => count($before)],
            ['days' => $updated]
        );

        // Existing appointments that now fall outside the pattern are worth flagging.
        $outside = $this->appointmentsOutsideHours();

        if ($outside > 0) {
            Session::flashInfo(sprintf(
                '%d upcoming appointment(s) now fall outside the working pattern. They keep their times — review '
                . 'them on the calendar if that is not what you intended.',
                $outside
            ));
        }

        $this->redirect('/availability', 'Working hours saved.');
    }

    private function appointmentsOutsideHours(): int
    {
        $rows  = Database::all(
            'SELECT appointment_date, start_time, end_time FROM appointments
             WHERE appointment_date >= ? AND status IN ("confirmed","rescheduled","pending")',
            [Dates::today()]
        );
        $count = 0;

        foreach ($rows as $row) {
            $rule = AvailabilityService::rule((string) $row['appointment_date']);

            if ($rule === null || !$rule['is_working_day']) {
                $count++;
                continue;
            }

            if (Dates::toMinutes((string) $row['start_time']) < Dates::toMinutes($rule['start_time'])
                || Dates::toMinutes((string) $row['end_time']) > Dates::toMinutes($rule['end_time'])) {
                $count++;
            }
        }

        return $count;
    }

    // --------------------------------------------------------- blocked periods

    public function storeBlock(): void
    {
        $data = $this->validate([
            'title'       => 'required|string|min:3|max:150',
            'reason_type' => 'required|in:leave,travel,conference,personal,official,holiday,other',
            'start_date'  => 'required|date',
            'end_date'    => 'required|date',
            'is_all_day'  => 'nullable',
            'start_time'  => 'nullable|time',
            'end_time'    => 'nullable|time',
            'notes'       => 'nullable|string|max:2000',
        ], [
            'title'       => 'Title',
            'reason_type' => 'Reason',
            'start_date'  => 'First day',
            'end_date'    => 'Last day',
        ]);

        if ($data['end_date'] < $data['start_date']) {
            $this->back(null, 'The last day cannot be before the first day.', '/availability');

            return;
        }

        $allDay = !empty($data['is_all_day']);

        if (!$allDay) {
            if (empty($data['start_time']) || empty($data['end_time'])) {
                $this->back(null, 'For a part-day block, please give both a start and an end time.', '/availability');

                return;
            }

            if (Dates::toMinutes($data['end_time']) <= Dates::toMinutes($data['start_time'])) {
                $this->back(null, 'The block must end after it begins.', '/availability');

                return;
            }
        }

        // Appointments already inside the period need the Secretary's attention.
        $clashes = Database::all(
            'SELECT a.id, a.reference, a.appointment_date, a.start_time, a.title, a.is_private,
                    v.full_name AS visitor_name, v.email AS visitor_email
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE a.appointment_date BETWEEN ? AND ?
               AND a.status IN ("confirmed","rescheduled","pending")
             ORDER BY a.appointment_date, a.start_time',
            [$data['start_date'], $data['end_date']]
        );

        $id = Database::insert('blocked_times', [
            'title'       => $data['title'],
            'reason_type' => $data['reason_type'],
            'start_date'  => $data['start_date'],
            'end_date'    => $data['end_date'],
            'start_time'  => $allDay ? null : Dates::normaliseTime($data['start_time']),
            'end_time'    => $allDay ? null : Dates::normaliseTime($data['end_time']),
            'is_all_day'  => $allDay ? 1 : 0,
            'notes'       => $data['notes'] ?? null,
            'created_by'  => Auth::id(),
            'created_at'  => Dates::utcStamp(),
            'updated_at'  => Dates::utcStamp(),
        ]);

        AuditService::log(
            'create',
            'Availability',
            sprintf('Blocked %s to %s: %s (%s).',
                Dates::humanDate($data['start_date']),
                Dates::humanDate($data['end_date']),
                $data['title'],
                $data['reason_type']
            ),
            'blocked_time',
            $id
        );

        if ($clashes !== []) {
            Session::flashInfo(sprintf(
                '%d appointment(s) already fall inside this period. They have not been cancelled — review them and '
                . 'reschedule or cancel each one so the visitors are told.',
                count($clashes)
            ));

            Session::put('__block_clashes', array_map(
                static fn (array $row): int => (int) $row['id'],
                $clashes
            ));
        }

        $this->redirect('/availability', 'Time blocked. The public portal will no longer offer it.');
    }

    public function deleteBlock(int $id): void
    {
        $block = Database::first('SELECT * FROM blocked_times WHERE id = ?', [$id]);

        if ($block === null) {
            $this->notFound('That blocked period could not be found.');
        }

        Database::delete('blocked_times', 'id = :id', ['id' => $id]);

        AuditService::log(
            'delete',
            'Availability',
            sprintf('Removed the block "%s" (%s to %s).',
                $block['title'],
                Dates::humanDate((string) $block['start_date']),
                Dates::humanDate((string) $block['end_date'])
            ),
            'blocked_time',
            $id,
            $block,
            null
        );

        // The freed time may suit somebody waiting.
        \App\Services\WaitingListService::onSlotChanged((string) $block['start_date'], '09:00:00');

        $this->redirect('/availability', 'Block removed — that time is available again.');
    }

    // ---------------------------------------------------------------- holidays

    public function storeHoliday(): void
    {
        $data = $this->validate([
            'name'                => 'required|string|min:3|max:150',
            'holiday_date'        => 'required|date',
            'is_recurring_yearly' => 'nullable',
            'notes'               => 'nullable|string|max:250',
        ], [
            'name'         => 'Holiday name',
            'holiday_date' => 'Date',
        ]);

        $exists = Database::value(
            'SELECT id FROM holidays WHERE name = ? AND holiday_date = ?',
            [$data['name'], $data['holiday_date']]
        );

        if ($exists !== null) {
            $this->back(null, 'That holiday is already recorded for this date.', '/availability');

            return;
        }

        $clashes = (int) Database::value(
            'SELECT COUNT(*) FROM appointments
             WHERE appointment_date = ? AND status IN ("confirmed","rescheduled","pending")',
            [$data['holiday_date']]
        );

        $id = Database::insert('holidays', [
            'name'                => $data['name'],
            'holiday_date'        => $data['holiday_date'],
            'is_recurring_yearly' => !empty($data['is_recurring_yearly']) ? 1 : 0,
            'notes'               => $data['notes'] ?? null,
            'created_at'          => Dates::utcStamp(),
        ]);

        AuditService::log(
            'create',
            'Availability',
            sprintf('Added the public holiday "%s" on %s.', $data['name'], Dates::humanDate($data['holiday_date'])),
            'holiday',
            $id
        );

        if ($clashes > 0) {
            Session::flashInfo(sprintf(
                '%d appointment(s) are already booked on that date. The University is now marked closed, so please '
                . 'reschedule or cancel them.',
                $clashes
            ));
        }

        $this->redirect('/availability', 'Public holiday added.');
    }

    public function deleteHoliday(int $id): void
    {
        $holiday = Database::first('SELECT * FROM holidays WHERE id = ?', [$id]);

        if ($holiday === null) {
            $this->notFound('That holiday could not be found.');
        }

        Database::delete('holidays', 'id = :id', ['id' => $id]);

        AuditService::log(
            'delete',
            'Availability',
            sprintf('Removed the public holiday "%s".', $holiday['name']),
            'holiday',
            $id,
            $holiday,
            null
        );

        $this->redirect('/availability', 'Holiday removed.');
    }
}
