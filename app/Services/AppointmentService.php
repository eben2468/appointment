<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;

/**
 * The appointment lifecycle.
 *
 * Every state change goes through one of the methods here so that four things
 * always happen together: the row is updated, the change is written to
 * appointment_status_history, the audit trail records who did it, and the people
 who need to know are notified. Nothing in the controllers writes to the
 * appointments table directly.
 */
final class AppointmentService
{
    /** Statuses in which an appointment is still live. */
    public const ACTIVE_STATUSES = ['pending', 'info_requested', 'confirmed', 'rescheduled', 'checked_in'];

    /** Statuses which put the visitor on the diary. */
    public const SCHEDULED_STATUSES = ['confirmed', 'rescheduled', 'checked_in'];

    public const CLOSED_STATUSES = ['completed', 'declined', 'cancelled', 'no_show'];

    // =====================================================================
    // Reference numbers
    // =====================================================================

    /** APT-2026-000123 — sequential within the calendar year. */
    public static function nextReference(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) Settings::get('reference_prefix', 'APT')) ?: 'APT');
        $year   = Dates::now()->format('Y');
        $like   = $prefix . '-' . $year . '-%';

        $last = (string) Database::value(
            'SELECT reference FROM appointments WHERE reference LIKE ? ORDER BY id DESC LIMIT 1',
            [$like],
            ''
        );

        $sequence = 1;
        if ($last !== '' && preg_match('/-(\d+)$/', $last, $matches)) {
            $sequence = (int) $matches[1] + 1;
        }

        return sprintf('%s-%s-%06d', $prefix, $year, $sequence);
    }

    // =====================================================================
    // Creating
    // =====================================================================

    /**
     * Create an appointment.
     *
     * @param array $data expects: visitor_id, category_id, title, purpose,
     *        description, appointment_date, start_time, duration_minutes,
     *        meeting_mode, room_id, location_text, virtual_link,
     *        number_of_visitors, status, priority, is_private, source,
     *        preferred_*, alternative_*, staff_user_id, assigned_to
     * @return array{ok:bool,message:string,appointment_id?:int,reference?:string,reason?:string}
     */
    public static function create(array $data, bool $skipAvailabilityCheck = false): array
    {
        $date     = (string) $data['appointment_date'];
        $start    = Dates::normaliseTime((string) $data['start_time']);
        $duration = max(5, (int) ($data['duration_minutes'] ?? Settings::int('default_duration', 30)));
        $end      = Dates::addMinutes($start, $duration);
        $status   = (string) ($data['status'] ?? 'pending');

        // Only check the diary when the appointment will actually occupy it.
        if (!$skipAvailabilityCheck && in_array($status, AvailabilityService::blockingStatuses(), true)) {
            $check = AvailabilityService::check(
                $date,
                $start,
                $duration,
                null,
                isset($data['room_id']) ? (int) $data['room_id'] : null,
                (bool) ($data['allow_outside_hours'] ?? false),
                (bool) ($data['ignore_notice'] ?? false)
            );

            if (!$check['ok']) {
                return ['ok' => false, 'message' => $check['reason'], 'reason' => $check['code']];
            }
        }

        $attempt = 0;

        while (true) {
            $attempt++;
            $reference = self::nextReference();

            try {
                $id = Database::transaction(static function () use ($data, $reference, $date, $start, $end, $duration, $status): int {
                    $newId = Database::insert('appointments', [
                        'reference'          => $reference,
                        'visitor_id'         => isset($data['visitor_id']) ? (int) $data['visitor_id'] : null,
                        'category_id'        => !empty($data['category_id']) ? (int) $data['category_id'] : null,
                        'room_id'            => !empty($data['room_id']) ? (int) $data['room_id'] : null,
                        'recurring_id'       => !empty($data['recurring_id']) ? (int) $data['recurring_id'] : null,
                        'assigned_to'        => !empty($data['assigned_to']) ? (int) $data['assigned_to'] : self::defaultExecutiveId(),
                        'staff_user_id'      => !empty($data['staff_user_id']) ? (int) $data['staff_user_id'] : null,
                        'title'              => Str::limit((string) $data['title'], 195, ''),
                        'purpose'            => self::nullable($data['purpose'] ?? null, 250),
                        'description'        => self::nullable($data['description'] ?? null, 5000),
                        'appointment_date'   => $date,
                        'start_time'         => $start,
                        'end_time'           => $end,
                        'duration_minutes'   => $duration,
                        'meeting_mode'       => self::mode($data['meeting_mode'] ?? 'physical'),
                        'location_text'      => self::nullable($data['location_text'] ?? null, 195),
                        'virtual_link'       => self::nullable($data['virtual_link'] ?? null, 480),
                        'number_of_visitors' => max(1, (int) ($data['number_of_visitors'] ?? 1)),
                        'status'             => $status,
                        'priority'           => self::priority($data['priority'] ?? 'normal'),
                        'is_private'         => !empty($data['is_private']) ? 1 : 0,
                        'source'             => self::source($data['source'] ?? 'public'),
                        'preferred_date'     => $data['preferred_date'] ?? $date,
                        'preferred_time'     => isset($data['preferred_time']) ? Dates::normaliseTime((string) $data['preferred_time']) : $start,
                        'alternative_date'   => !empty($data['alternative_date']) ? $data['alternative_date'] : null,
                        'alternative_time'   => !empty($data['alternative_time']) ? Dates::normaliseTime((string) $data['alternative_time']) : null,
                        'public_token'       => Str::randomToken(20),
                        'approved_by'        => in_array($status, self::SCHEDULED_STATUSES, true) ? Auth::id() : null,
                        'approved_at'        => in_array($status, self::SCHEDULED_STATUSES, true) ? Dates::utcStamp() : null,
                        'is_demo'            => !empty($data['is_demo']) ? 1 : 0,
                        'created_by'         => Auth::id(),
                        'created_at'         => Dates::utcStamp(),
                        'updated_at'         => Dates::utcStamp(),
                    ]);

                    self::recordHistory($newId, null, $status, $data['history_reason'] ?? 'Appointment created', null, null, $date, $start);

                    return $newId;
                });

                if (in_array($status, self::SCHEDULED_STATUSES, true)) {
                    ReminderService::schedule($id);
                }

                return [
                    'ok'             => true,
                    'message'        => 'Appointment created.',
                    'appointment_id' => $id,
                    'reference'      => $reference,
                ];
            } catch (\PDOException $e) {
                // Two requests can pick the same reference at the same instant;
                // the unique index catches it and we simply try the next number.
                $duplicate = str_contains($e->getMessage(), '1062') || str_contains(strtolower($e->getMessage()), 'duplicate');

                if ($duplicate && $attempt < 5) {
                    usleep(random_int(10000, 60000));
                    continue;
                }

                throw $e;
            }
        }
    }

    // =====================================================================
    // Reading
    // =====================================================================

    /** Fully joined appointment row, or null. */
    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT a.*,
                    v.full_name    AS visitor_name,
                    v.email        AS visitor_email,
                    v.phone        AS visitor_phone,
                    v.organization AS visitor_organization,
                    v.position     AS visitor_position,
                    v.country      AS visitor_country,
                    v.address      AS visitor_address,
                    v.is_vip       AS visitor_is_vip,
                    v.uuid         AS visitor_uuid,
                    c.name         AS category_name,
                    c.colour       AS category_colour,
                    r.name         AS room_name,
                    r.location     AS room_location,
                    r.capacity     AS room_capacity,
                    st.name        AS status_name,
                    st.colour      AS status_colour,
                    ex.first_name  AS executive_first_name,
                    ex.last_name   AS executive_last_name,
                    ab.first_name  AS approver_first_name,
                    ab.last_name   AS approver_last_name,
                    cb.first_name  AS creator_first_name,
                    cb.last_name   AS creator_last_name,
                    su.first_name  AS staff_first_name,
                    su.last_name   AS staff_last_name,
                    su.email       AS staff_email
             FROM appointments a
             LEFT JOIN visitors v               ON v.id  = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id  = a.category_id
             LEFT JOIN meeting_rooms r          ON r.id  = a.room_id
             LEFT JOIN appointment_statuses st  ON st.slug = a.status
             LEFT JOIN users ex                 ON ex.id = a.assigned_to
             LEFT JOIN users ab                 ON ab.id = a.approved_by
             LEFT JOIN users cb                 ON cb.id = a.created_by
             LEFT JOIN users su                 ON su.id = a.staff_user_id
             WHERE a.id = ?',
            [$id]
        );
    }

    public static function findByReference(string $reference): ?array
    {
        $id = Database::value('SELECT id FROM appointments WHERE reference = ?', [strtoupper(trim($reference))]);

        return $id === null ? null : self::find((int) $id);
    }

    public static function findByToken(string $token): ?array
    {
        $id = Database::value('SELECT id FROM appointments WHERE public_token = ?', [$token]);

        return $id === null ? null : self::find((int) $id);
    }

    /**
     * May the current user see the confidential detail of this appointment?
     * Enforced in the controllers before any private field is rendered.
     */
    public static function canSeePrivateDetail(array $appointment): bool
    {
        if ((int) $appointment['is_private'] !== 1) {
            return true;
        }

        if (Auth::guest()) {
            return false;
        }

        if (Auth::can('appointments.view_private')) {
            return true;
        }

        // The person who created it, and the executive it belongs to, always may.
        return in_array(Auth::id(), [
            $appointment['created_by'] === null ? null : (int) $appointment['created_by'],
            $appointment['assigned_to'] === null ? null : (int) $appointment['assigned_to'],
        ], true);
    }

    /** May the current user open this appointment at all? */
    public static function canView(array $appointment): bool
    {
        if (Auth::can('appointments.view')) {
            return true;
        }

        // Staff may see their own requests only.
        if (Auth::can('appointments.view_own')) {
            return $appointment['staff_user_id'] !== null && (int) $appointment['staff_user_id'] === Auth::id();
        }

        return false;
    }

    /**
     * Redact the confidential fields of a private appointment for a viewer who
     * is not entitled to them. Applied server-side; the client never receives
     * the hidden values.
     */
    public static function redact(array $appointment): array
    {
        if (self::canSeePrivateDetail($appointment)) {
            return $appointment;
        }

        $appointment['title']                = 'Private appointment';
        $appointment['purpose']              = 'Confidential';
        $appointment['description']          = null;
        $appointment['visitor_name']         = 'Restricted';
        $appointment['visitor_email']        = null;
        $appointment['visitor_phone']        = null;
        $appointment['visitor_organization'] = null;
        $appointment['visitor_position']     = null;
        $appointment['visitor_address']      = null;
        $appointment['category_name']        = null;
        $appointment['room_name']            = null;
        $appointment['location_text']        = null;
        $appointment['virtual_link']         = null;
        $appointment['is_redacted']          = true;

        return $appointment;
    }

    /**
     * Listing query with filters, used by the appointments table, the requests
     * queue, the reports module and the exports.
     *
     * @return array{rows: array, total: int}
     */
    public static function search(array $filters, int $perPage = 20, int $offset = 0): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['search'])) {
            $where[]       = '(a.reference LIKE :q OR a.title LIKE :q OR a.purpose LIKE :q
                               OR v.full_name LIKE :q OR v.email LIKE :q OR v.phone LIKE :q
                               OR v.organization LIKE :q)';
            $bindings['q'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $statuses = array_values(array_filter($statuses));

            if ($statuses !== []) {
                $names = [];
                foreach ($statuses as $index => $status) {
                    $key            = 'st' . $index;
                    $names[]        = ':' . $key;
                    $bindings[$key] = $status;
                }
                $where[] = 'a.status IN (' . implode(',', $names) . ')';
            }
        }

        if (!empty($filters['category_id'])) {
            $where[]              = 'a.category_id = :cat';
            $bindings['cat']      = (int) $filters['category_id'];
        }

        if (!empty($filters['room_id'])) {
            $where[]              = 'a.room_id = :room';
            $bindings['room']     = (int) $filters['room_id'];
        }

        if (!empty($filters['mode'])) {
            $where[]              = 'a.meeting_mode = :mode';
            $bindings['mode']     = $filters['mode'];
        }

        if (!empty($filters['priority'])) {
            $where[]              = 'a.priority = :prio';
            $bindings['prio']     = $filters['priority'];
        }

        if (!empty($filters['organization'])) {
            $where[]              = 'v.organization = :org';
            $bindings['org']      = $filters['organization'];
        }

        if (!empty($filters['visitor_id'])) {
            $where[]              = 'a.visitor_id = :vid';
            $bindings['vid']      = (int) $filters['visitor_id'];
        }

        if (!empty($filters['staff_user_id'])) {
            $where[]              = 'a.staff_user_id = :suid';
            $bindings['suid']     = (int) $filters['staff_user_id'];
        }

        if (!empty($filters['date'])) {
            $where[]              = 'a.appointment_date = :date';
            $bindings['date']     = $filters['date'];
        }

        if (!empty($filters['from'])) {
            $where[]              = 'a.appointment_date >= :from';
            $bindings['from']     = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $where[]              = 'a.appointment_date <= :to';
            $bindings['to']       = $filters['to'];
        }

        if (!empty($filters['upcoming'])) {
            $where[]              = 'a.appointment_date >= :today';
            $bindings['today']    = Dates::today();
        }

        if (!empty($filters['past'])) {
            $where[]              = 'a.appointment_date < :today2';
            $bindings['today2']   = Dates::today();
        }

        if (isset($filters['is_private']) && $filters['is_private'] !== '') {
            $where[]              = 'a.is_private = :priv';
            $bindings['priv']     = (int) $filters['is_private'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM appointments a LEFT JOIN visitors v ON v.id = a.visitor_id WHERE $clause",
            $bindings
        );

        $sort = match ($filters['sort'] ?? 'date_desc') {
            'date_asc'  => 'a.appointment_date ASC, a.start_time ASC',
            'created'   => 'a.created_at DESC',
            'visitor'   => 'v.full_name ASC',
            'status'    => 'a.status ASC, a.appointment_date DESC',
            'priority'  => "FIELD(a.priority,'urgent','high','normal','low'), a.appointment_date ASC",
            default     => 'a.appointment_date DESC, a.start_time DESC',
        };

        $perPage = max(1, min(200, $perPage));
        $offset  = max(0, $offset);

        $rows = Database::all(
            "SELECT a.*,
                    v.full_name AS visitor_name, v.email AS visitor_email, v.phone AS visitor_phone,
                    v.organization AS visitor_organization, v.is_vip AS visitor_is_vip,
                    c.name AS category_name, c.colour AS category_colour,
                    r.name AS room_name,
                    st.name AS status_name, st.colour AS status_colour
             FROM appointments a
             LEFT JOIN visitors v               ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r          ON r.id = a.room_id
             LEFT JOIN appointment_statuses st  ON st.slug = a.status
             WHERE $clause
             ORDER BY $sort
             LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    // =====================================================================
    // Workflow transitions
    // =====================================================================

    /** @return array{ok:bool,message:string} */
    public static function approve(int $id, array $options = []): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (!in_array($appointment['status'], ['pending', 'info_requested'], true)) {
            return [
                'ok'      => false,
                'message' => 'Only a pending request can be approved. This one is ' . self::statusLabel($appointment['status']) . '.',
            ];
        }

        // The office may move the meeting while approving it.
        $date     = (string) ($options['appointment_date'] ?? $appointment['appointment_date']);
        $start    = Dates::normaliseTime((string) ($options['start_time'] ?? $appointment['start_time']));
        $duration = max(5, (int) ($options['duration_minutes'] ?? $appointment['duration_minutes']));
        $roomId   = array_key_exists('room_id', $options)
            ? (empty($options['room_id']) ? null : (int) $options['room_id'])
            : ($appointment['room_id'] === null ? null : (int) $appointment['room_id']);

        $check = AvailabilityService::check($date, $start, $duration, $id, $roomId, true, true);

        if (!$check['ok']) {
            return ['ok' => false, 'message' => $check['reason']];
        }

        $moved = $date !== $appointment['appointment_date'] || $start !== $appointment['start_time'];

        Database::transaction(static function () use ($id, $appointment, $date, $start, $duration, $roomId, $options, $moved): void {
            $update = [
                'status'           => 'confirmed',
                'appointment_date' => $date,
                'start_time'       => $start,
                'end_time'         => Dates::addMinutes($start, $duration),
                'duration_minutes' => $duration,
                'room_id'          => $roomId,
                'approved_by'      => Auth::id(),
                'approved_at'      => Dates::utcStamp(),
                'decline_reason'   => null,
                'updated_at'       => Dates::utcStamp(),
            ];

            if (array_key_exists('location_text', $options)) {
                $update['location_text'] = self::nullable($options['location_text'], 195);
            }

            if (array_key_exists('virtual_link', $options)) {
                $update['virtual_link'] = self::nullable($options['virtual_link'], 480);
            }

            if (array_key_exists('meeting_mode', $options) && $options['meeting_mode'] !== '') {
                $update['meeting_mode'] = self::mode($options['meeting_mode']);
            }

            if ($moved) {
                $update['original_date']       = $appointment['original_date'] ?? $appointment['appointment_date'];
                $update['original_start_time'] = $appointment['original_start_time'] ?? $appointment['start_time'];
            }

            Database::update('appointments', $update, 'id = :id', ['id' => $id]);

            self::recordHistory(
                $id,
                (string) $appointment['status'],
                'confirmed',
                $moved ? 'Approved and moved to a new time' : 'Request approved',
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                $date,
                $start
            );
        });

        $fresh = self::find($id);

        ReminderService::schedule($id);

        AuditService::log(
            'approve',
            'Appointments',
            sprintf('Approved appointment %s for %s on %s at %s.',
                $appointment['reference'],
                $appointment['visitor_name'] ?? 'a visitor',
                Dates::humanDate($date),
                Dates::humanTime($start)
            ),
            'appointment',
            $id,
            ['status' => $appointment['status'], 'appointment_date' => $appointment['appointment_date'], 'start_time' => $appointment['start_time']],
            ['status' => 'confirmed', 'appointment_date' => $date, 'start_time' => $start]
        );

        if ($fresh !== null && empty($options['skip_notifications'])) {
            NotificationService::sendToVisitor(
                'appointment_confirmed',
                $fresh,
                ['message' => (string) ($options['message'] ?? ''), 'approved_by' => Auth::name()],
                true
            );

            self::notifyStaffRequester($fresh, 'Appointment confirmed',
                'Your appointment request ' . $fresh['reference'] . ' has been confirmed.', 'calendar-check', 'success');

            NotificationService::notifyExecutive(
                'appointment_confirmed',
                'Appointment added to your schedule',
                sprintf('%s · %s at %s', $fresh['title'], Dates::shortDate($date), Dates::humanTime($start)),
                '/appointments/' . $id,
                'calendar-check',
                'info',
                $id
            );

            WaitingListService::onSlotChanged($appointment['appointment_date'], (string) $appointment['start_time']);
        }

        return ['ok' => true, 'message' => 'Appointment approved and the visitor has been notified.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function decline(int $id, string $reason, bool $notify = true): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (in_array($appointment['status'], ['completed', 'checked_in'], true)) {
            return ['ok' => false, 'message' => 'A meeting that has already taken place cannot be declined.'];
        }

        Database::transaction(static function () use ($id, $appointment, $reason): void {
            Database::update('appointments', [
                'status'         => 'declined',
                'decline_reason' => Str::limit($reason, 480, ''),
                'declined_by'    => Auth::id(),
                'updated_at'     => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory($id, (string) $appointment['status'], 'declined', $reason);
        });

        ReminderService::cancelFor($id);

        AuditService::log(
            'decline',
            'Appointments',
            sprintf('Declined appointment %s. Reason: %s', $appointment['reference'], Str::limit($reason, 200)),
            'appointment',
            $id,
            ['status' => $appointment['status']],
            ['status' => 'declined']
        );

        $fresh = self::find($id);

        if ($notify && $fresh !== null) {
            NotificationService::sendToVisitor('appointment_declined', $fresh, ['reason' => $reason]);

            self::notifyStaffRequester($fresh, 'Appointment request declined',
                'Request ' . $fresh['reference'] . ' was not granted. Reason: ' . Str::limit($reason, 160), 'x-circle', 'warning');
        }

        WaitingListService::onSlotChanged((string) $appointment['appointment_date'], (string) $appointment['start_time']);

        return ['ok' => true, 'message' => 'Request declined and the visitor has been informed.'];
    }

    /** Ask the requester for more detail before deciding. */
    public static function requestInformation(int $id, string $message): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (!in_array($appointment['status'], ['pending', 'info_requested'], true)) {
            return ['ok' => false, 'message' => 'Only a pending request can be queried.'];
        }

        Database::update('appointments', [
            'status'     => 'info_requested',
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        self::recordHistory($id, (string) $appointment['status'], 'info_requested', $message);

        AuditService::log(
            'request_information',
            'Appointments',
            sprintf('Asked the requester of %s for more information.', $appointment['reference']),
            'appointment',
            $id
        );

        $fresh = self::find($id);
        if ($fresh !== null) {
            NotificationService::sendToVisitor('appointment_info_requested', $fresh, ['message' => $message]);
            self::notifyStaffRequester($fresh, 'More information needed',
                'The office has asked for more detail about ' . $fresh['reference'] . '.', 'help', 'info');
        }

        return ['ok' => true, 'message' => 'The requester has been asked for more information.'];
    }

    /** Propose a different time for a request the office cannot meet as asked. */
    public static function suggestAlternative(int $id, string $date, string $startTime, ?int $duration, string $message): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        $start    = Dates::normaliseTime($startTime);
        $duration = max(5, $duration ?? (int) $appointment['duration_minutes']);

        $check = AvailabilityService::check($date, $start, $duration, $id, $appointment['room_id'] === null ? null : (int) $appointment['room_id'], true, true);

        if (!$check['ok']) {
            return ['ok' => false, 'message' => $check['reason']];
        }

        Database::transaction(static function () use ($id, $appointment, $date, $start, $duration, $message): void {
            Database::update('appointments', [
                'original_date'       => $appointment['original_date'] ?? $appointment['appointment_date'],
                'original_start_time' => $appointment['original_start_time'] ?? $appointment['start_time'],
                'appointment_date'    => $date,
                'start_time'          => $start,
                'end_time'            => Dates::addMinutes($start, $duration),
                'duration_minutes'    => $duration,
                'status'              => 'rescheduled',
                'reschedule_reason'   => Str::limit($message, 480, ''),
                'reschedule_count'    => (int) $appointment['reschedule_count'] + 1,
                'approved_by'         => Auth::id(),
                'approved_at'         => Dates::utcStamp(),
                'updated_at'          => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory(
                $id,
                (string) $appointment['status'],
                'rescheduled',
                'Alternative time offered: ' . $message,
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                $date,
                $start
            );
        });

        ReminderService::schedule($id);

        AuditService::log(
            'suggest_alternative',
            'Appointments',
            sprintf('Offered %s an alternative time: %s at %s.', $appointment['reference'], Dates::humanDate($date), Dates::humanTime($start)),
            'appointment',
            $id
        );

        $fresh = self::find($id);
        if ($fresh !== null) {
            NotificationService::sendToVisitor('appointment_alternative', $fresh, [
                'original_date' => Dates::humanDate((string) $appointment['appointment_date']),
                'original_time' => Dates::humanTime((string) $appointment['start_time']),
                'message'       => $message,
            ]);
        }

        return ['ok' => true, 'message' => 'The alternative time has been offered to the visitor.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function reschedule(int $id, string $date, string $startTime, ?int $duration, string $reason, ?string $message = null, ?int $roomId = null, bool $notify = true): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (in_array($appointment['status'], ['completed', 'cancelled', 'declined', 'no_show'], true)) {
            return [
                'ok'      => false,
                'message' => 'A ' . self::statusLabel($appointment['status']) . ' appointment cannot be rescheduled. Create a new one instead.',
            ];
        }

        $start    = Dates::normaliseTime($startTime);
        $duration = max(5, $duration ?? (int) $appointment['duration_minutes']);
        $room     = $roomId ?? ($appointment['room_id'] === null ? null : (int) $appointment['room_id']);

        if ($date === $appointment['appointment_date'] && $start === $appointment['start_time'] && $duration === (int) $appointment['duration_minutes']) {
            return ['ok' => false, 'message' => 'That is the time the appointment is already set for.'];
        }

        $check = AvailabilityService::check($date, $start, $duration, $id, $room, true, true);

        if (!$check['ok']) {
            return ['ok' => false, 'message' => $check['reason']];
        }

        Database::transaction(static function () use ($id, $appointment, $date, $start, $duration, $room, $reason): void {
            Database::update('appointments', [
                'original_date'       => $appointment['original_date'] ?? $appointment['appointment_date'],
                'original_start_time' => $appointment['original_start_time'] ?? $appointment['start_time'],
                'appointment_date'    => $date,
                'start_time'          => $start,
                'end_time'            => Dates::addMinutes($start, $duration),
                'duration_minutes'    => $duration,
                'room_id'             => $room,
                'status'              => 'rescheduled',
                'reschedule_reason'   => Str::limit($reason, 480, ''),
                'reschedule_count'    => (int) $appointment['reschedule_count'] + 1,
                'reminder_24h_sent'   => 0,
                'reminder_1h_sent'    => 0,
                'updated_at'          => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory(
                $id,
                (string) $appointment['status'],
                'rescheduled',
                $reason,
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                $date,
                $start
            );
        });

        ReminderService::schedule($id, true);

        AuditService::log(
            'reschedule',
            'Appointments',
            sprintf(
                'Moved appointment %s from %s at %s to %s at %s. Reason: %s',
                $appointment['reference'],
                Dates::humanDate((string) $appointment['appointment_date']),
                Dates::humanTime((string) $appointment['start_time']),
                Dates::humanDate($date),
                Dates::humanTime($start),
                Str::limit($reason, 160)
            ),
            'appointment',
            $id,
            ['appointment_date' => $appointment['appointment_date'], 'start_time' => $appointment['start_time']],
            ['appointment_date' => $date, 'start_time' => $start]
        );

        $fresh = self::find($id);

        if ($notify && $fresh !== null) {
            NotificationService::sendToVisitor('appointment_rescheduled', $fresh, [
                'original_date' => Dates::humanDate((string) $appointment['appointment_date']),
                'original_time' => Dates::humanTime((string) $appointment['start_time']),
                'reason'        => $reason,
                'message'       => (string) $message,
            ]);

            self::notifyStaffRequester($fresh, 'Appointment rescheduled',
                $fresh['reference'] . ' has moved to ' . Dates::shortDate($date) . ' at ' . Dates::humanTime($start) . '.',
                'calendar-clock', 'warning');

            NotificationService::notifyExecutive(
                'appointment_rescheduled',
                'An appointment has moved',
                sprintf('%s is now %s at %s', $fresh['title'], Dates::shortDate($date), Dates::humanTime($start)),
                '/appointments/' . $id,
                'calendar-clock',
                'warning',
                $id
            );
        }

        // The vacated time may suit somebody on the waiting list.
        WaitingListService::onSlotChanged((string) $appointment['appointment_date'], (string) $appointment['start_time']);

        return ['ok' => true, 'message' => 'Appointment rescheduled and the visitor has been notified.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function cancel(int $id, string $reason, bool $byVisitor = false, bool $notify = true): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if ($appointment['status'] === 'cancelled') {
            return ['ok' => false, 'message' => 'This appointment is already cancelled.'];
        }

        if (in_array($appointment['status'], ['completed', 'no_show'], true)) {
            return ['ok' => false, 'message' => 'A meeting that has already happened cannot be cancelled.'];
        }

        Database::transaction(static function () use ($id, $appointment, $reason, $byVisitor): void {
            Database::update('appointments', [
                'status'               => 'cancelled',
                'cancellation_reason'  => Str::limit($reason, 480, ''),
                'cancelled_by'         => Auth::id(),
                'cancelled_by_visitor' => $byVisitor ? 1 : 0,
                'cancelled_at'         => Dates::utcStamp(),
                'updated_at'           => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory($id, (string) $appointment['status'], 'cancelled', $reason);
        });

        ReminderService::cancelFor($id);

        $who = $byVisitor ? ($appointment['visitor_name'] ?? 'the visitor') : Auth::name();

        AuditService::log(
            'cancel',
            'Appointments',
            sprintf('Appointment %s on %s was cancelled by %s. Reason: %s',
                $appointment['reference'],
                Dates::humanDate((string) $appointment['appointment_date']),
                $who,
                Str::limit($reason, 160)
            ),
            'appointment',
            $id,
            ['status' => $appointment['status']],
            ['status' => 'cancelled']
        );

        $fresh = self::find($id);

        if ($notify && $fresh !== null) {
            if (!$byVisitor) {
                NotificationService::sendToVisitor('appointment_cancelled', $fresh, [
                    'reason'       => $reason,
                    'cancelled_by' => 'the Office of the Vice-Chancellor',
                ]);
            }

            self::notifyStaffRequester($fresh, 'Appointment cancelled',
                $fresh['reference'] . ' on ' . Dates::shortDate((string) $fresh['appointment_date']) . ' was cancelled.',
                'calendar-x', 'danger');

            if ($byVisitor) {
                NotificationService::notifyOffice(
                    'appointment_cancelled',
                    'A visitor cancelled their appointment',
                    sprintf('%s (%s) cancelled %s on %s. Reason: %s',
                        $fresh['visitor_name'] ?? 'A visitor',
                        $fresh['visitor_organization'] ?? 'no organisation given',
                        $fresh['reference'],
                        Dates::shortDate((string) $fresh['appointment_date']),
                        Str::limit($reason, 120)
                    ),
                    '/appointments/' . $id,
                    'calendar-x',
                    'warning',
                    $id
                );
            }

            NotificationService::notifyExecutive(
                'appointment_cancelled',
                'An appointment was cancelled',
                sprintf('%s on %s is off.', $fresh['title'], Dates::shortDate((string) $fresh['appointment_date'])),
                '/appointments/' . $id,
                'calendar-x',
                'warning',
                $id
            );
        }

        // Free time is worth offering to the waiting list.
        WaitingListService::onSlotChanged((string) $appointment['appointment_date'], (string) $appointment['start_time']);

        return ['ok' => true, 'message' => 'Appointment cancelled and the time is free again.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function complete(int $id, ?string $outcome = null, ?string $note = null): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (!in_array($appointment['status'], ['confirmed', 'rescheduled', 'checked_in'], true)) {
            return [
                'ok'      => false,
                'message' => 'Only a scheduled appointment can be marked completed. This one is ' . self::statusLabel($appointment['status']) . '.',
            ];
        }

        $allowedOutcomes = ['completed', 'follow_up_required', 'referred', 'rescheduled', 'resolved', 'other'];
        $outcome         = in_array((string) $outcome, $allowedOutcomes, true) ? (string) $outcome : 'completed';

        Database::transaction(static function () use ($id, $appointment, $outcome, $note): void {
            Database::update('appointments', [
                'status'       => 'completed',
                'outcome'      => $outcome,
                'completed_at' => Dates::utcStamp(),
                'updated_at'   => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory($id, (string) $appointment['status'], 'completed', 'Outcome: ' . str_replace('_', ' ', $outcome));

            // Close the check-in if the visitor was never checked out.
            Database::update('check_ins', [
                'checked_out_at' => Dates::utcStamp(),
                'checked_out_by' => Auth::id(),
            ], 'appointment_id = :aid AND checked_out_at IS NULL', ['aid' => $id]);

            if ($note !== null && trim($note) !== '') {
                Database::insert('appointment_notes', [
                    'appointment_id' => $id,
                    'user_id'        => Auth::id(),
                    'author_name'    => Auth::name(),
                    'note'           => trim($note),
                    'note_type'      => 'outcome',
                    'is_private'     => 1,
                    'created_at'     => Dates::utcStamp(),
                ]);
            }
        });

        ReminderService::cancelFor($id);

        AuditService::log(
            'complete',
            'Appointments',
            sprintf('Marked appointment %s completed (outcome: %s).', $appointment['reference'], str_replace('_', ' ', $outcome)),
            'appointment',
            $id,
            ['status' => $appointment['status']],
            ['status' => 'completed', 'outcome' => $outcome]
        );

        return ['ok' => true, 'message' => 'Appointment marked as completed.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function markNoShow(int $id, ?string $note = null): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (!in_array($appointment['status'], ['confirmed', 'rescheduled'], true)) {
            return [
                'ok'      => false,
                'message' => 'Only a confirmed appointment can be recorded as a no-show.',
            ];
        }

        Database::transaction(static function () use ($id, $appointment, $note): void {
            Database::update('appointments', [
                'status'     => 'no_show',
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            self::recordHistory($id, (string) $appointment['status'], 'no_show', $note ?? 'Visitor did not attend');

            if ($note !== null && trim($note) !== '') {
                Database::insert('appointment_notes', [
                    'appointment_id' => $id,
                    'user_id'        => Auth::id(),
                    'author_name'    => Auth::name(),
                    'note'           => trim($note),
                    'note_type'      => 'outcome',
                    'is_private'     => 1,
                    'created_at'     => Dates::utcStamp(),
                ]);
            }
        });

        ReminderService::cancelFor($id);

        AuditService::log(
            'no_show',
            'Appointments',
            sprintf('Recorded a no-show for appointment %s (%s on %s).',
                $appointment['reference'],
                $appointment['visitor_name'] ?? 'visitor',
                Dates::humanDate((string) $appointment['appointment_date'])
            ),
            'appointment',
            $id,
            ['status' => $appointment['status']],
            ['status' => 'no_show']
        );

        return ['ok' => true, 'message' => 'Recorded as a no-show.'];
    }

    // ---------------------------------------------------------- check in/out

    /** @return array{ok:bool,message:string} */
    public static function checkIn(int $id, ?int $partySize = null, ?string $note = null, ?string $badgeNo = null): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if ($appointment['status'] === 'checked_in') {
            return ['ok' => false, 'message' => 'This visitor is already checked in.'];
        }

        if (!in_array($appointment['status'], ['confirmed', 'rescheduled'], true)) {
            return [
                'ok'      => false,
                'message' => 'Only a confirmed appointment can be checked in. This one is ' . self::statusLabel($appointment['status']) . '.',
            ];
        }

        Database::transaction(static function () use ($id, $appointment, $partySize, $note, $badgeNo): void {
            Database::update('appointments', [
                'status'     => 'checked_in',
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            Database::insert('check_ins', [
                'appointment_id' => $id,
                'badge_no'       => $badgeNo !== null && $badgeNo !== '' ? substr($badgeNo, 0, 20) : 'V-' . Str::code(5),
                'checked_in_at'  => Dates::utcStamp(),
                'checked_in_by'  => Auth::id(),
                'party_size'     => max(1, $partySize ?? (int) $appointment['number_of_visitors']),
                'notes'          => $note === null ? null : Str::limit($note, 480, ''),
                'created_at'     => Dates::utcStamp(),
            ]);

            self::recordHistory($id, (string) $appointment['status'], 'checked_in', 'Visitor arrived and was checked in');
        });

        AuditService::log(
            'check_in',
            'Check-in',
            sprintf('Checked in %s for appointment %s.', $appointment['visitor_name'] ?? 'a visitor', $appointment['reference']),
            'appointment',
            $id
        );

        NotificationService::notifyExecutive(
            'visitor_arrived',
            'Your visitor has arrived',
            sprintf('%s%s is waiting.',
                $appointment['visitor_name'] ?? 'A visitor',
                ($appointment['visitor_organization'] ?? '') !== '' ? ' (' . $appointment['visitor_organization'] . ')' : ''
            ),
            '/appointments/' . $id,
            'user-check',
            'success',
            $id
        );

        return ['ok' => true, 'message' => 'Visitor checked in.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function checkOut(int $id, ?string $note = null): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        $checkIn = Database::first(
            'SELECT * FROM check_ins WHERE appointment_id = ? AND checked_out_at IS NULL ORDER BY id DESC LIMIT 1',
            [$id]
        );

        if ($checkIn === null) {
            return ['ok' => false, 'message' => 'There is no open check-in for this appointment.'];
        }

        Database::update('check_ins', [
            'checked_out_at' => Dates::utcStamp(),
            'checked_out_by' => Auth::id(),
            'notes'          => $note === null || trim($note) === ''
                ? $checkIn['notes']
                : trim(((string) $checkIn['notes']) . ' | ' . $note),
        ], 'id = :id', ['id' => (int) $checkIn['id']]);

        AuditService::log(
            'check_out',
            'Check-in',
            sprintf('Checked out %s from appointment %s.', $appointment['visitor_name'] ?? 'a visitor', $appointment['reference']),
            'appointment',
            $id
        );

        return ['ok' => true, 'message' => 'Visitor checked out.'];
    }

    // ---------------------------------------------------------------- editing

    /** @return array{ok:bool,message:string} */
    public static function updateDetails(int $id, array $data): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        $date     = (string) ($data['appointment_date'] ?? $appointment['appointment_date']);
        $start    = Dates::normaliseTime((string) ($data['start_time'] ?? $appointment['start_time']));
        $duration = max(5, (int) ($data['duration_minutes'] ?? $appointment['duration_minutes']));
        $roomId   = empty($data['room_id']) ? null : (int) $data['room_id'];

        $timeChanged = $date !== $appointment['appointment_date']
            || $start !== $appointment['start_time']
            || $duration !== (int) $appointment['duration_minutes']
            || $roomId !== ($appointment['room_id'] === null ? null : (int) $appointment['room_id']);

        if ($timeChanged && in_array($appointment['status'], AvailabilityService::blockingStatuses(), true)) {
            $check = AvailabilityService::check($date, $start, $duration, $id, $roomId, true, true);

            if (!$check['ok']) {
                return ['ok' => false, 'message' => $check['reason']];
            }
        }

        $update = [
            'category_id'        => empty($data['category_id']) ? null : (int) $data['category_id'],
            'room_id'            => $roomId,
            'title'              => Str::limit((string) ($data['title'] ?? $appointment['title']), 195, ''),
            'purpose'            => self::nullable($data['purpose'] ?? $appointment['purpose'], 250),
            'description'        => self::nullable($data['description'] ?? $appointment['description'], 5000),
            'appointment_date'   => $date,
            'start_time'         => $start,
            'end_time'           => Dates::addMinutes($start, $duration),
            'duration_minutes'   => $duration,
            'meeting_mode'       => self::mode($data['meeting_mode'] ?? $appointment['meeting_mode']),
            'location_text'      => self::nullable($data['location_text'] ?? $appointment['location_text'], 195),
            'virtual_link'       => self::nullable($data['virtual_link'] ?? $appointment['virtual_link'], 480),
            'number_of_visitors' => max(1, (int) ($data['number_of_visitors'] ?? $appointment['number_of_visitors'])),
            'priority'           => self::priority($data['priority'] ?? $appointment['priority']),
            'is_private'         => !empty($data['is_private']) ? 1 : 0,
            'updated_at'         => Dates::utcStamp(),
        ];

        if (!empty($data['assigned_to'])) {
            $update['assigned_to'] = (int) $data['assigned_to'];
        }

        Database::update('appointments', $update, 'id = :id', ['id' => $id]);

        if ($timeChanged) {
            self::recordHistory(
                $id,
                (string) $appointment['status'],
                (string) $appointment['status'],
                'Details amended by the office',
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                $date,
                $start
            );

            ReminderService::schedule($id, true);
        }

        AuditService::log(
            'update',
            'Appointments',
            sprintf('Updated the details of appointment %s.', $appointment['reference']),
            'appointment',
            $id,
            $appointment,
            $update
        );

        return ['ok' => true, 'message' => 'Changes saved.'];
    }

    public static function delete(int $id): array
    {
        $appointment = self::find($id);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        Database::delete('appointments', 'id = :id', ['id' => $id]);

        AuditService::log(
            'delete',
            'Appointments',
            sprintf('Deleted appointment %s (%s on %s).',
                $appointment['reference'],
                $appointment['visitor_name'] ?? 'no visitor',
                Dates::humanDate((string) $appointment['appointment_date'])
            ),
            'appointment',
            $id,
            $appointment,
            null
        );

        return ['ok' => true, 'message' => 'Appointment deleted.'];
    }

    // =====================================================================
    // Notes
    // =====================================================================

    public static function addNote(int $appointmentId, string $note, string $type = 'general', bool $isPrivate = true): int
    {
        $id = Database::insert('appointment_notes', [
            'appointment_id' => $appointmentId,
            'user_id'        => Auth::id(),
            'author_name'    => Auth::name(),
            'note'           => trim($note),
            'note_type'      => in_array($type, ['general', 'briefing', 'outcome', 'internal'], true) ? $type : 'general',
            'is_private'     => $isPrivate ? 1 : 0,
            'created_at'     => Dates::utcStamp(),
        ]);

        $reference = (string) Database::value('SELECT reference FROM appointments WHERE id = ?', [$appointmentId], '');

        AuditService::log(
            'add_note',
            'Appointments',
            sprintf('Added a %s note to appointment %s.', $type, $reference),
            'appointment',
            $appointmentId
        );

        return $id;
    }

    public static function notes(int $appointmentId, bool $includePrivate = true): array
    {
        $sql = 'SELECT * FROM appointment_notes WHERE appointment_id = ?';

        if (!$includePrivate) {
            $sql .= ' AND is_private = 0';
        }

        return Database::all($sql . ' ORDER BY created_at DESC, id DESC', [$appointmentId]);
    }

    public static function statusHistory(int $appointmentId): array
    {
        return Database::all(
            'SELECT h.*, u.first_name, u.last_name
             FROM appointment_status_history h
             LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.appointment_id = ?
             ORDER BY h.created_at ASC, h.id ASC',
            [$appointmentId]
        );
    }

    public static function attachments(int $appointmentId): array
    {
        return Database::all(
            'SELECT a.*, u.first_name, u.last_name
             FROM attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by
             WHERE a.appointment_id = ?
             ORDER BY a.created_at DESC',
            [$appointmentId]
        );
    }

    public static function checkInRecord(int $appointmentId): ?array
    {
        return Database::first(
            'SELECT ci.*, ins.first_name AS in_first, ins.last_name AS in_last,
                    outs.first_name AS out_first, outs.last_name AS out_last
             FROM check_ins ci
             LEFT JOIN users ins  ON ins.id  = ci.checked_in_by
             LEFT JOIN users outs ON outs.id = ci.checked_out_by
             WHERE ci.appointment_id = ?
             ORDER BY ci.id DESC LIMIT 1',
            [$appointmentId]
        );
    }

    // =====================================================================
    // Dashboard figures
    // =====================================================================

    /** Every number here is counted from the database — none are invented. */
    public static function dashboardCounts(): array
    {
        $today = Dates::today();

        $row = Database::first(
            'SELECT
                SUM(CASE WHEN appointment_date = :today AND status IN ("confirmed","rescheduled","checked_in") THEN 1 ELSE 0 END) AS today_count,
                SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END)                                            AS pending,
                SUM(CASE WHEN status = "info_requested" THEN 1 ELSE 0 END)                                     AS info_requested,
                SUM(CASE WHEN status IN ("confirmed","rescheduled") AND appointment_date >= :today2 THEN 1 ELSE 0 END) AS confirmed_upcoming,
                SUM(CASE WHEN status = "checked_in" THEN 1 ELSE 0 END)                                         AS checked_in,
                SUM(CASE WHEN appointment_date > :today3 AND status IN ("confirmed","rescheduled") THEN 1 ELSE 0 END) AS upcoming,
                SUM(CASE WHEN status = "cancelled" AND appointment_date >= :monthStart THEN 1 ELSE 0 END)       AS cancelled_month,
                SUM(CASE WHEN status = "no_show" AND appointment_date >= :monthStart2 THEN 1 ELSE 0 END)        AS no_show_month,
                SUM(CASE WHEN status = "completed" AND appointment_date >= :monthStart3 THEN 1 ELSE 0 END)      AS completed_month,
                SUM(CASE WHEN appointment_date BETWEEN :weekStart AND :weekEnd
                          AND status IN ("confirmed","rescheduled","checked_in") THEN 1 ELSE 0 END)            AS this_week
             FROM appointments',
            [
                'today'       => $today,
                'today2'      => $today,
                'today3'      => $today,
                'monthStart'  => Dates::startOfMonth($today),
                'monthStart2' => Dates::startOfMonth($today),
                'monthStart3' => Dates::startOfMonth($today),
                'weekStart'   => Dates::startOfWeek($today),
                'weekEnd'     => Dates::addDays(Dates::startOfWeek($today), 6),
            ]
        ) ?? [];

        $followupsDue = (int) Database::value(
            'SELECT COUNT(*) FROM appointment_followups WHERE status IN ("pending","in_progress") AND due_date <= ?',
            [$today]
        );

        $followupsOverdue = (int) Database::value(
            'SELECT COUNT(*) FROM appointment_followups WHERE status IN ("pending","in_progress") AND due_date < ?',
            [$today]
        );

        $waitingList = (int) Database::value('SELECT COUNT(*) FROM waiting_list WHERE status = "waiting"');

        return [
            'today'             => (int) ($row['today_count'] ?? 0),
            'pending'           => (int) ($row['pending'] ?? 0),
            'info_requested'    => (int) ($row['info_requested'] ?? 0),
            'confirmed'         => (int) ($row['confirmed_upcoming'] ?? 0),
            'checked_in'        => (int) ($row['checked_in'] ?? 0),
            'upcoming'          => (int) ($row['upcoming'] ?? 0),
            'this_week'         => (int) ($row['this_week'] ?? 0),
            'cancelled_month'   => (int) ($row['cancelled_month'] ?? 0),
            'no_show_month'     => (int) ($row['no_show_month'] ?? 0),
            'completed_month'   => (int) ($row['completed_month'] ?? 0),
            'followups_due'     => $followupsDue,
            'followups_overdue' => $followupsOverdue,
            'waiting_list'      => $waitingList,
        ];
    }

    public static function upcoming(int $limit = 5, ?string $fromDate = null, bool $includePrivateDetail = false): array
    {
        $fromDate ??= Dates::today();

        $rows = Database::all(
            'SELECT a.*, v.full_name AS visitor_name, v.organization AS visitor_organization,
                    v.is_vip AS visitor_is_vip,
                    c.name AS category_name, c.colour AS category_colour, r.name AS room_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE a.status IN ("confirmed","rescheduled","checked_in")
               AND (a.appointment_date > ? OR (a.appointment_date = ? AND a.end_time >= ?))
             ORDER BY a.appointment_date, a.start_time
             LIMIT ' . max(1, $limit),
            [$fromDate, $fromDate, Dates::nowTime()]
        );

        if ($includePrivateDetail) {
            return $rows;
        }

        return array_map(
            static fn (array $row): array => (int) $row['is_private'] === 1 ? self::redact($row) : $row,
            $rows
        );
    }

    public static function pendingQueue(int $limit = 6): array
    {
        return Database::all(
            'SELECT a.*, v.full_name AS visitor_name, v.organization AS visitor_organization,
                    v.email AS visitor_email, v.phone AS visitor_phone, v.is_vip AS visitor_is_vip,
                    c.name AS category_name, c.colour AS category_colour
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             WHERE a.status IN ("pending","info_requested")
             ORDER BY FIELD(a.priority,"urgent","high","normal","low"), a.created_at ASC
             LIMIT ' . max(1, $limit)
        );
    }

    // =====================================================================
    // Internals
    // =====================================================================

    public static function recordHistory(
        int $appointmentId,
        ?string $fromStatus,
        string $toStatus,
        ?string $reason = null,
        ?string $fromDate = null,
        ?string $fromTime = null,
        ?string $toDate = null,
        ?string $toTime = null
    ): void {
        Database::insert('appointment_status_history', [
            'appointment_id'  => $appointmentId,
            'from_status'     => $fromStatus,
            'to_status'       => $toStatus,
            'from_date'       => $fromDate,
            'from_time'       => $fromTime,
            'to_date'         => $toDate,
            'to_time'         => $toTime,
            'reason'          => $reason === null ? null : Str::limit($reason, 480, ''),
            'changed_by'      => Auth::id(),
            'changed_by_name' => Auth::check() ? Auth::name() : 'Visitor / system',
            'created_at'      => Dates::utcStamp(),
        ]);
    }

    private static function notifyStaffRequester(array $appointment, string $title, string $message, string $icon, string $severity): void
    {
        if ($appointment['staff_user_id'] === null) {
            return;
        }

        NotificationService::notify(
            (int) $appointment['staff_user_id'],
            'appointment_update',
            $title,
            $message,
            '/my/appointments/' . (int) $appointment['id'],
            $icon,
            $severity,
            (int) $appointment['id']
        );
    }

    public static function defaultExecutiveId(): ?int
    {
        $configured = Settings::int('default_executive_id', 0);

        if ($configured > 0) {
            $exists = Database::value('SELECT id FROM users WHERE id = ? AND deleted_at IS NULL', [$configured]);
            if ($exists !== null) {
                return (int) $exists;
            }
        }

        $id = Database::value(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.slug = "vice-chancellor" AND u.status = "active" AND u.deleted_at IS NULL
             ORDER BY u.id LIMIT 1'
        );

        return $id === null ? null : (int) $id;
    }

    public static function statusLabel(string $slug): string
    {
        static $labels = null;

        if ($labels === null) {
            $labels = [];
            foreach (Database::all('SELECT slug, name FROM appointment_statuses') as $row) {
                $labels[$row['slug']] = $row['name'];
            }
        }

        return $labels[$slug] ?? Str::title($slug);
    }

    /** @return array<string, array{name:string,colour:string}> */
    public static function statusCatalogue(): array
    {
        static $catalogue = null;

        if ($catalogue === null) {
            $catalogue = [];
            foreach (Database::all('SELECT * FROM appointment_statuses ORDER BY sort_order') as $row) {
                $catalogue[$row['slug']] = [
                    'name'     => (string) $row['name'],
                    'colour'   => (string) $row['colour'],
                    'terminal' => (int) $row['is_terminal'] === 1,
                ];
            }
        }

        return $catalogue;
    }

    private static function nullable(mixed $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, $limit, '');
    }

    private static function mode(mixed $mode): string
    {
        $mode = strtolower(trim((string) $mode));

        return in_array($mode, ['physical', 'virtual', 'telephone'], true) ? $mode : 'physical';
    }

    private static function priority(mixed $priority): string
    {
        $priority = strtolower(trim((string) $priority));

        return in_array($priority, ['low', 'normal', 'high', 'urgent'], true) ? $priority : 'normal';
    }

    private static function source(mixed $source): string
    {
        $source = strtolower(trim((string) $source));

        return in_array($source, ['public', 'staff', 'office', 'recurring'], true) ? $source : 'public';
    }
}
