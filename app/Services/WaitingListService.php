<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Support\Mailer;

/**
 * The waiting list.
 *
 * When a visitor's preferred day is full they can ask to be told if something
 * frees up. Whenever an appointment is cancelled, declined or moved,
 * onSlotChanged() re-examines the list for that date and writes to the people
 * whose stated window now fits, oldest request first.
 */
final class WaitingListService
{
    /** @return array{ok:bool,message:string,id?:int} */
    public static function join(int $visitorId, array $data): array
    {
        if (!Settings::bool('waiting_list_enabled', true)) {
            return ['ok' => false, 'message' => 'The waiting list is not open at the moment.'];
        }

        $date = (string) $data['preferred_date'];

        $duplicate = Database::value(
            'SELECT id FROM waiting_list WHERE visitor_id = ? AND preferred_date = ? AND status = "waiting"',
            [$visitorId, $date]
        );

        if ($duplicate !== null) {
            return [
                'ok'      => false,
                'message' => 'You are already on the waiting list for ' . Dates::humanDate($date) . '.',
            ];
        }

        $id = Database::insert('waiting_list', [
            'visitor_id'       => $visitorId,
            'category_id'      => empty($data['category_id']) ? null : (int) $data['category_id'],
            'purpose'          => isset($data['purpose']) ? Str::limit((string) $data['purpose'], 250, '') : null,
            'preferred_date'   => $date,
            'earliest_time'    => !empty($data['earliest_time']) ? Dates::normaliseTime((string) $data['earliest_time']) : null,
            'latest_time'      => !empty($data['latest_time']) ? Dates::normaliseTime((string) $data['latest_time']) : null,
            'duration_minutes' => max(10, (int) ($data['duration_minutes'] ?? Settings::int('default_duration', 30))),
            'flexible_dates'   => !empty($data['flexible_dates']) ? 1 : 0,
            'notes'            => isset($data['notes']) ? Str::limit((string) $data['notes'], 2000, '') : null,
            'status'           => 'waiting',
            'created_at'       => Dates::utcStamp(),
            'updated_at'       => Dates::utcStamp(),
        ]);

        NotificationService::notifyOffice(
            'waiting_list',
            'Someone joined the waiting list',
            sprintf('A visitor is waiting for a slot on %s.', Dates::humanDate($date)),
            '/waiting-list',
            'hourglass',
            'info'
        );

        AuditService::log(
            'waiting_list_join',
            'Waiting list',
            sprintf('A visitor joined the waiting list for %s.', Dates::humanDate($date)),
            'waiting_list',
            $id
        );

        return [
            'ok'      => true,
            'message' => 'You are on the waiting list. We will write to you if a time becomes available.',
            'id'      => $id,
        ];
    }

    /**
     * A slot on this date has just been freed — tell whoever is waiting for it.
     *
     * @return int number of people notified
     */
    public static function onSlotChanged(string $date, string $freedTime): int
    {
        if (!Settings::bool('waiting_list_enabled', true)) {
            return 0;
        }

        // Nothing to offer for a date that has passed.
        if ($date < Dates::today()) {
            return 0;
        }

        $entries = Database::all(
            'SELECT w.*, v.full_name, v.email, v.phone
             FROM waiting_list w
             JOIN visitors v ON v.id = w.visitor_id
             WHERE w.status = "waiting" AND (w.preferred_date = ? OR (w.flexible_dates = 1 AND w.preferred_date <= ?))
             ORDER BY w.created_at ASC
             LIMIT 20',
            [$date, $date]
        );

        if ($entries === []) {
            return 0;
        }

        $notified = 0;

        foreach ($entries as $entry) {
            $slots = AvailabilityService::availableSlots($date, (int) $entry['duration_minutes']);

            if ($slots === []) {
                continue;
            }

            $match = self::firstSlotInWindow($slots, $entry['earliest_time'], $entry['latest_time']);

            if ($match === null) {
                continue;
            }

            $email = (string) ($entry['email'] ?? '');

            if ($email !== '') {
                Mailer::sendTemplate(
                    'waiting_list_available',
                    $email,
                    (string) $entry['full_name'],
                    [
                        'visitor_name'     => (string) $entry['full_name'],
                        'appointment_date' => Dates::humanDate($date),
                        'appointment_time' => Dates::humanTime($match['start']),
                        'tracking_link'    => Url::absolute('/appointment/request', [
                            'date' => $date,
                            'time' => substr($match['start'], 0, 5),
                            'wl'   => (string) $entry['id'],
                        ]),
                    ]
                );
            }

            if (Settings::bool('sms_enabled', false) && ($entry['phone'] ?? '') !== '') {
                NotificationService::sendCustomSms(
                    (string) $entry['phone'],
                    sprintf(
                        '%s: a time has opened with the Vice-Chancellor on %s at %s. Visit %s to request it.',
                        Settings::officeName(),
                        Dates::shortDate($date),
                        Dates::humanTime($match['start']),
                        Url::absolute('/appointment')
                    )
                );
            }

            Database::update('waiting_list', [
                'status'      => 'notified',
                'notified_at' => Dates::utcStamp(),
                'updated_at'  => Dates::utcStamp(),
            ], 'id = :id', ['id' => (int) $entry['id']]);

            $notified++;

            // Offer each freed slot to one person at a time.
            break;
        }

        if ($notified > 0) {
            AuditService::system(
                'waiting_list_notify',
                'Waiting list',
                sprintf('Offered a freed slot on %s to %d waiting visitor(s).', Dates::humanDate($date), $notified)
            );
        }

        return $notified;
    }

    private static function firstSlotInWindow(array $slots, ?string $earliest, ?string $latest): ?array
    {
        foreach ($slots as $slot) {
            $start = Dates::toMinutes($slot['start']);

            if ($earliest !== null && $start < Dates::toMinutes($earliest)) {
                continue;
            }

            if ($latest !== null && $start > Dates::toMinutes($latest)) {
                continue;
            }

            return $slot;
        }

        return null;
    }

    /** @return array{rows:array,total:int} */
    public static function search(array $filters, int $perPage, int $offset): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['status'])) {
            $where[]            = 'w.status = :status';
            $bindings['status'] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $where[]       = '(v.full_name LIKE :q OR v.email LIKE :q OR v.organization LIKE :q)';
            $bindings['q'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['date'])) {
            $where[]          = 'w.preferred_date = :date';
            $bindings['date'] = $filters['date'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM waiting_list w JOIN visitors v ON v.id = w.visitor_id WHERE $clause",
            $bindings
        );

        $rows = Database::all(
            "SELECT w.*, v.full_name, v.email, v.phone, v.organization, c.name AS category_name
             FROM waiting_list w
             JOIN visitors v ON v.id = w.visitor_id
             LEFT JOIN appointment_categories c ON c.id = w.category_id
             WHERE $clause
             ORDER BY FIELD(w.status,'waiting','notified','converted','expired','cancelled'), w.preferred_date, w.created_at
             LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT w.*, v.full_name, v.email, v.phone, v.organization, v.position, v.country, v.address,
                    c.name AS category_name
             FROM waiting_list w
             JOIN visitors v ON v.id = w.visitor_id
             LEFT JOIN appointment_categories c ON c.id = w.category_id
             WHERE w.id = ?',
            [$id]
        );
    }

    /** Turn a waiting-list entry into a real appointment. */
    public static function convert(int $id, string $date, string $startTime, ?int $duration, ?int $roomId): array
    {
        $entry = self::find($id);

        if ($entry === null) {
            return ['ok' => false, 'message' => 'That waiting-list entry could not be found.'];
        }

        if ($entry['status'] === 'converted') {
            return ['ok' => false, 'message' => 'This entry has already been turned into an appointment.'];
        }

        $result = AppointmentService::create([
            'visitor_id'       => (int) $entry['visitor_id'],
            'category_id'      => $entry['category_id'],
            'room_id'          => $roomId,
            'title'            => 'Meeting with ' . $entry['full_name'],
            'purpose'          => $entry['purpose'] ?: 'Offered from the waiting list',
            'description'      => $entry['notes'],
            'appointment_date' => $date,
            'start_time'       => $startTime,
            'duration_minutes' => $duration ?? (int) $entry['duration_minutes'],
            'meeting_mode'     => 'physical',
            'status'           => 'confirmed',
            'source'           => 'office',
            'history_reason'   => 'Created from the waiting list',
        ]);

        if (!$result['ok']) {
            return $result;
        }

        Database::update('waiting_list', [
            'status'         => 'converted',
            'appointment_id' => (int) $result['appointment_id'],
            'updated_at'     => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        $appointment = AppointmentService::find((int) $result['appointment_id']);

        if ($appointment !== null) {
            NotificationService::sendToVisitor('appointment_confirmed', $appointment, [
                'message'     => 'This appointment was arranged from the waiting list you joined.',
                'approved_by' => \App\Core\Auth::name(),
            ], true);
        }

        AuditService::log(
            'waiting_list_convert',
            'Waiting list',
            sprintf('Converted a waiting-list entry for %s into appointment %s.', $entry['full_name'], $result['reference']),
            'waiting_list',
            $id
        );

        return [
            'ok'             => true,
            'message'        => 'Appointment ' . $result['reference'] . ' created and the visitor has been notified.',
            'appointment_id' => (int) $result['appointment_id'],
        ];
    }

    public static function setStatus(int $id, string $status): array
    {
        $allowed = ['waiting', 'notified', 'expired', 'cancelled'];

        if (!in_array($status, $allowed, true)) {
            return ['ok' => false, 'message' => 'That is not a valid waiting-list status.'];
        }

        Database::update('waiting_list', [
            'status'     => $status,
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        AuditService::log(
            'waiting_list_update',
            'Waiting list',
            sprintf('Set waiting-list entry #%d to %s.', $id, $status),
            'waiting_list',
            $id
        );

        return ['ok' => true, 'message' => 'Waiting-list entry updated.'];
    }

    /** Mark entries for past dates as expired — run by the daily task. */
    public static function expirePast(): int
    {
        return Database::update(
            'waiting_list',
            ['status' => 'expired', 'updated_at' => Dates::utcStamp()],
            'status IN ("waiting","notified") AND preferred_date < :today AND flexible_dates = 0',
            ['today' => Dates::today()]
        );
    }

    public static function waitingCount(): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM waiting_list WHERE status = "waiting"');
    }
}
