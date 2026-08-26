<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Validator;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;

/**
 * Read-only JSON endpoints.
 *
 * The two availability endpoints are reachable without signing in, because the
 * public request form needs them. They are deliberately thin: a date, a label and
 * whether it is free. No titles, no visitor names, no reasons beyond
 * "unavailable" — the $forOffice flag in AvailabilityService is false here.
 */
final class LookupController extends Controller
{
    // -------------------------------------------------- public availability

    public function availabilityMonth(): void
    {
        $year  = $this->request->integer('year', (int) Dates::now()->format('Y'));
        $month = $this->request->integer('month', (int) Dates::now()->format('n'));

        if ($year < 2000 || $year > 2100) {
            $this->fail('That year is out of range.');

            return;
        }

        $duration  = $this->duration();
        $forOffice = Auth::check() && Auth::can('calendar.view');

        $overview = AvailabilityService::monthOverview($year, $month, $duration, $forOffice);

        $days = [];
        foreach ($overview as $date => $summary) {
            $days[$date] = [
                'state' => $summary['state'],
                'label' => $summary['label'],
                'free'  => $summary['free'],
                'total' => $summary['total'],
                'note'  => $forOffice ? $summary['note'] : null,
            ];
        }

        $this->json([
            'ok'    => true,
            'year'  => $year,
            'month' => $month,
            'days'  => $days,
        ]);
    }

    public function availabilitySlots(): void
    {
        $date = (string) $this->request->query('date', '');

        if (!Validator::isDate($date)) {
            $this->fail('Please supply a valid date.');

            return;
        }

        $duration  = $this->duration();
        $forOffice = Auth::check() && Auth::can('calendar.view');
        $exclude   = $this->request->integer('exclude', 0) ?: null;

        // The office may book outside the notice window; the public may not.
        $slots = $forOffice
            ? AvailabilityService::slots($date, $duration, true, $exclude)
            : AvailabilityService::availableSlots($date, $duration, $exclude);

        $status = AvailabilityService::dayStatus($date, $duration, $forOffice);

        $payload = array_map(
            static fn (array $slot): array => [
                'start'     => $slot['start'],
                'end'       => $slot['end'],
                'label'     => $slot['label'],
                'available' => $slot['available'],
                'reason'    => $slot['reason'],
            ],
            $forOffice ? $slots : array_values($slots)
        );

        $this->json([
            'ok'                   => true,
            'date'                 => $date,
            'date_label'           => Dates::humanDate($date),
            'slots'                => $payload,
            'free_count'           => $status['free'],
            'total_count'          => $status['total'],
            'state'                => $status['state'],
            'reason'               => $status['state'] === 'open' ? null : $status['label'],
            'waiting_list_enabled' => Settings::bool('waiting_list_enabled', true),
        ]);
    }

    private function duration(): ?int
    {
        $duration = $this->request->integer('duration', 0);

        return $duration > 0 ? max(10, min(480, $duration)) : null;
    }

    // -------------------------------------------------------- global search

    public function search(): void
    {
        $term = trim((string) $this->request->query('q', ''));

        if (mb_strlen($term) < 2) {
            $this->json(['ok' => true, 'groups' => []]);

            return;
        }

        $like   = '%' . $term . '%';
        // Compare only the last nine digits, so 0244 111 222, +233 24 411 1222
        // and 233244111222 all find the same person.
        $digits = substr(Str::normalisePhone($term), -9);
        $groups = [];

        // Appointments — by reference, title, purpose or visitor.
        $appointments = Database::all(
            'SELECT a.id, a.reference, a.title, a.appointment_date, a.start_time, a.status, a.is_private,
                    v.full_name AS visitor_name, v.organization
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE a.reference LIKE :q OR a.title LIKE :q OR a.purpose LIKE :q
                OR v.full_name LIKE :q OR v.organization LIKE :q OR v.email LIKE :q
                OR v.phone LIKE :q OR (LENGTH(:digits) >= 6 AND v.phone_digits LIKE :digitsLike)
             ORDER BY a.appointment_date DESC
             LIMIT 7',
            ['q' => $like, 'digits' => $digits, 'digitsLike' => '%' . $digits]
        );

        if ($appointments !== []) {
            $groups[] = [
                'label' => 'Appointments',
                'items' => array_map(
                    static function (array $row): array {
                        $private = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private');

                        return [
                            'title' => $row['reference'] . ' — ' . ($private ? 'Private appointment' : $row['title']),
                            'meta'  => Dates::shortDate((string) $row['appointment_date'])
                                . ' at ' . Dates::humanTime((string) $row['start_time'])
                                . ' · ' . AppointmentService::statusLabel((string) $row['status']),
                            'href'  => '/appointments/' . (int) $row['id'],
                            'icon'  => 'calendar',
                        ];
                    },
                    $appointments
                ),
            ];
        }

        // Visitors
        if (Auth::can('visitors.view')) {
            $visitors = Database::all(
                'SELECT id, full_name, organization, email, phone,
                        (SELECT COUNT(*) FROM appointments a WHERE a.visitor_id = visitors.id) AS visits
                 FROM visitors
                 WHERE full_name LIKE :q OR email LIKE :q OR phone LIKE :q OR organization LIKE :q
                    OR (LENGTH(:digits) >= 6 AND phone_digits LIKE :digitsLike)
                 ORDER BY full_name
                 LIMIT 6',
                ['q' => $like, 'digits' => $digits, 'digitsLike' => '%' . $digits]
            );

            if ($visitors !== []) {
                $groups[] = [
                    'label' => 'Visitors',
                    'items' => array_map(
                        static fn (array $row): array => [
                            'title' => (string) $row['full_name'],
                            'meta'  => trim(($row['organization'] ?? '') . ' · ' . ($row['email'] ?? $row['phone'] ?? ''), ' ·')
                                . ' · ' . (int) $row['visits'] . ' appointment(s)',
                            'href'  => '/visitors/' . (int) $row['id'],
                            'icon'  => 'user',
                        ],
                        $visitors
                    ),
                ];
            }
        }

        // Follow-ups
        if (Auth::can('followups.view')) {
            $followUps = Database::all(
                'SELECT id, task, due_date, status FROM appointment_followups
                 WHERE task LIKE :q OR description LIKE :q
                 ORDER BY due_date LIMIT 4',
                ['q' => $like]
            );

            if ($followUps !== []) {
                $groups[] = [
                    'label' => 'Follow-ups',
                    'items' => array_map(
                        static fn (array $row): array => [
                            'title' => Str::limit((string) $row['task'], 70),
                            'meta'  => 'Due ' . Dates::shortDate((string) $row['due_date'])
                                . ' · ' . str_replace('_', ' ', (string) $row['status']),
                            'href'  => '/follow-ups/' . (int) $row['id'],
                            'icon'  => 'clipboard-check',
                        ],
                        $followUps
                    ),
                ];
            }
        }

        $this->json(['ok' => true, 'term' => $term, 'groups' => $groups]);
    }

    // ------------------------------------------------------------- calendar

    /**
     * Events for the calendar between two dates.
     *
     * Private appointments are reduced to "Private appointment" here, on the
     * server, so the browser never receives the confidential detail.
     */
    public function calendar(): void
    {
        $from = (string) $this->request->query('from', Dates::today());
        $to   = (string) $this->request->query('to', Dates::addDays(Dates::today(), 30));

        if (!Validator::isDate($from) || !Validator::isDate($to)) {
            $this->fail('Please supply a valid date range.');

            return;
        }

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        // Guard against an unbounded range.
        if ((strtotime($to) - strtotime($from)) / 86400 > 400) {
            $to = Dates::addDays($from, 400);
        }

        $seePrivate = Auth::can('appointments.view_private');
        $canManage  = Auth::can('calendar.manage');

        $rows = Database::all(
            'SELECT a.id, a.reference, a.title, a.purpose, a.appointment_date, a.start_time, a.end_time,
                    a.duration_minutes, a.status, a.is_private, a.meeting_mode, a.number_of_visitors,
                    v.full_name AS visitor_name, v.organization,
                    c.id AS category_id, c.name AS category_name, c.colour AS category_colour,
                    r.name AS room_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE a.appointment_date BETWEEN ? AND ?
               AND a.status NOT IN ("declined")
             ORDER BY a.appointment_date, a.start_time',
            [$from, $to]
        );

        $events = [];

        foreach ($rows as $row) {
            $private = (int) $row['is_private'] === 1;
            $hidden  = $private && !$seePrivate;

            $events[] = [
                'id'         => (int) $row['id'],
                'kind'       => 'appointment',
                'date'       => (string) $row['appointment_date'],
                'start'      => substr((string) $row['start_time'], 0, 5),
                'end'        => substr((string) $row['end_time'], 0, 5),
                'duration'   => (int) $row['duration_minutes'],
                'title'      => $hidden
                    ? 'Private appointment'
                    : ($row['visitor_name'] !== null ? (string) $row['visitor_name'] : (string) $row['title']),
                'subtitle'   => $hidden ? null : ($row['organization'] ?? $row['purpose'] ?? null),
                'status'     => (string) $row['status'],
                'is_private' => $private,
                'location'   => $hidden ? null : ($row['room_name'] ?? null),
                'category'    => $hidden ? null : ($row['category_name'] ?? null),
                'category_id' => $hidden ? 0 : (int) ($row['category_id'] ?? 0),
                'colour'     => $hidden ? '#3A3A44' : (string) ($row['category_colour'] ?? '#1557B0'),
                'all_day'    => false,
                'movable'    => $canManage
                    && in_array((string) $row['status'], ['pending', 'confirmed', 'rescheduled'], true)
                    && (!$private || $seePrivate),
            ];
        }

        // Blocked periods appear as all-day bars.
        $blocks = Database::all(
            'SELECT * FROM blocked_times WHERE start_date <= ? AND end_date >= ? ORDER BY start_date',
            [$to, $from]
        );

        foreach ($blocks as $block) {
            $cursor = max((string) $block['start_date'], $from);
            $end    = min((string) $block['end_date'], $to);
            $guard  = 0;

            while ($cursor <= $end && $guard < 400) {
                $allDay = (int) $block['is_all_day'] === 1 || $block['start_time'] === null;

                $events[] = [
                    'id'         => (int) $block['id'],
                    'kind'       => 'block',
                    'date'       => $cursor,
                    'start'      => $allDay ? '00:00' : substr((string) $block['start_time'], 0, 5),
                    'end'        => $allDay ? '23:59' : substr((string) $block['end_time'], 0, 5),
                    'duration'   => $allDay ? 1440 : Dates::minutesBetween((string) $block['start_time'], (string) $block['end_time']),
                    'title'      => (string) $block['title'],
                    'subtitle'   => ucfirst(str_replace('_', ' ', (string) $block['reason_type'])),
                    'status'     => 'blocked',
                    'is_private' => false,
                    'location'   => null,
                    'category'   => null,
                    'colour'     => '#98A2B3',
                    'all_day'    => $allDay,
                    'movable'    => false,
                ];

                $cursor = Dates::addDays($cursor, 1);
                $guard++;
            }
        }

        // Day states, so the grid can shade closed days and holidays.
        $days   = [];
        $cursor = $from;
        $guard  = 0;

        while ($cursor <= $to && $guard < 400) {
            $status        = AvailabilityService::dayStatus($cursor, null, true);
            $days[$cursor] = [
                'state' => $status['state'],
                'label' => $status['label'],
                'free'  => $status['free'],
                'note'  => $status['note'],
            ];

            $cursor = Dates::addDays($cursor, 1);
            $guard++;
        }

        $this->json([
            'ok'     => true,
            'from'   => $from,
            'to'     => $to,
            'events' => $events,
            'days'   => $days,
        ]);
    }

    // ---------------------------------------------------------------- rooms

    public function freeRooms(): void
    {
        $date     = (string) $this->request->query('date', Dates::today());
        $start    = (string) $this->request->query('start', '09:00');
        $duration = max(10, $this->request->integer('duration', 30));
        $exclude  = $this->request->integer('exclude', 0) ?: null;

        if (!Validator::isDate($date)) {
            $this->fail('Please supply a valid date.');

            return;
        }

        $rooms = AvailabilityService::freeRooms($date, $start, $duration, $exclude);

        $this->json([
            'ok'    => true,
            'rooms' => array_map(
                static fn (array $room): array => [
                    'id'         => (int) $room['id'],
                    'name'       => (string) $room['name'],
                    'location'   => (string) ($room['location'] ?? ''),
                    'capacity'   => (int) $room['capacity'],
                    'type'       => (string) $room['room_type'],
                    'facilities' => (string) ($room['facilities'] ?? ''),
                    'free'       => (bool) $room['free'],
                    'note'       => $room['note'],
                ],
                $rooms
            ),
        ]);
    }

    // ------------------------------------------------------------- visitors

    /**
     * Returning-visitor lookup for the office's own booking form.
     *
     * Only available to signed-in staff who may already read visitor records; the
     * public form deliberately has no equivalent, so an email address cannot be
     * used to read somebody's details back.
     */
    public function visitorLookup(): void
    {
        $email = trim((string) $this->request->query('email', ''));
        $phone = trim((string) $this->request->query('phone', ''));

        if ($email === '' && $phone === '') {
            $this->json(['ok' => true, 'found' => false]);

            return;
        }

        $visitor = \App\Services\VisitorService::findExisting($email ?: null, $phone ?: null);

        if ($visitor === null) {
            $this->json(['ok' => true, 'found' => false]);

            return;
        }

        $stats = \App\Services\VisitorService::statistics((int) $visitor['id']);

        $this->json([
            'ok'      => true,
            'found'   => true,
            'visitor' => [
                'id'           => (int) $visitor['id'],
                'full_name'    => (string) $visitor['full_name'],
                'email'        => (string) ($visitor['email'] ?? ''),
                'phone'        => (string) ($visitor['phone'] ?? ''),
                'organization' => (string) ($visitor['organization'] ?? ''),
                'position'     => (string) ($visitor['position'] ?? ''),
                'country'      => (string) ($visitor['country'] ?? ''),
                'address'      => (string) ($visitor['address'] ?? ''),
                'is_vip'       => (int) $visitor['is_vip'] === 1,
                'blacklisted'  => (int) $visitor['is_blacklisted'] === 1,
            ],
            'history' => [
                'total'      => $stats['total'],
                'completed'  => $stats['completed'],
                'cancelled'  => $stats['cancelled'],
                'no_show'    => $stats['no_show'],
                'last_visit' => $stats['last_visit'] === null
                    ? null
                    : Dates::humanDate((string) $stats['last_visit']['appointment_date']),
            ],
        ]);
    }

    /** The next few free slots — powers "suggest an alternative time". */
    public function suggestSlots(): void
    {
        $from     = (string) $this->request->query('from', Dates::today());
        $duration = max(10, $this->request->integer('duration', 30));
        $limit    = max(1, min(12, $this->request->integer('limit', 6)));

        if (!Validator::isDate($from)) {
            $from = Dates::today();
        }

        $this->json([
            'ok'    => true,
            'slots' => AvailabilityService::nextAvailable($from, $duration, $limit),
        ]);
    }
}
