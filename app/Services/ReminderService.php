<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Appointment reminders.
 *
 * Reminders are materialised as rows the moment an appointment is confirmed, so
 * the schedule is inspectable ("what is queued to go out?") rather than being
 * recomputed on every cron tick. They are re-planned whenever the appointment
 * moves, and withdrawn when it is cancelled or declined — a cancelled
 * appointment never generates a reminder.
 *
 * Delivery is driven by bin/console.php reminders:send, which the host schedules
 * every five to fifteen minutes.
 */
final class ReminderService
{
    /** Plan (or re-plan) the reminders for one appointment. */
    public static function schedule(int $appointmentId, bool $replan = false): void
    {
        $appointment = Database::first(
            'SELECT a.id, a.appointment_date, a.start_time, a.status, a.visitor_id,
                    v.email AS visitor_email, v.phone AS visitor_phone
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE a.id = ?',
            [$appointmentId]
        );

        if ($appointment === null) {
            return;
        }

        if (!in_array((string) $appointment['status'], AppointmentService::SCHEDULED_STATUSES, true)) {
            self::cancelFor($appointmentId);

            return;
        }

        // An internal engagement — a management meeting, a site visit — has no
        // outside visitor to remind. Queueing one would only ever fail.
        $hasContact = ($appointment['visitor_email'] ?? '') !== '' || ($appointment['visitor_phone'] ?? '') !== '';

        if ($appointment['visitor_id'] === null || !$hasContact) {
            self::cancelFor($appointmentId);

            return;
        }

        if ($replan) {
            // Anything not yet sent is discarded and planned afresh.
            Database::delete(
                'reminders',
                'appointment_id = :aid AND status = :status',
                ['aid' => $appointmentId, 'status' => 'scheduled']
            );
        }

        $localStart = (string) $appointment['appointment_date'] . ' ' . (string) $appointment['start_time'];
        $nowUtc     = Dates::utcNow();

        $plans = [];

        if (Settings::bool('reminder_first_enabled', true)) {
            $plans[] = ['24h', max(1, Settings::int('reminder_first_hours', 24))];
        }

        if (Settings::bool('reminder_second_enabled', true)) {
            $plans[] = ['1h', max(1, Settings::int('reminder_second_hours', 1))];
        }

        foreach ($plans as [$kind, $hoursBefore]) {
            try {
                $remindAtUtc = (new \DateTimeImmutable($localStart, Dates::timezone()))
                    ->modify('-' . $hoursBefore . ' hours')
                    ->setTimezone(new \DateTimeZone('UTC'));
            } catch (\Throwable) {
                continue;
            }

            // Never queue a reminder whose moment has already passed.
            if ($remindAtUtc <= $nowUtc) {
                continue;
            }

            foreach (self::activeChannels() as $channel) {
                self::upsert($appointmentId, $kind, $hoursBefore * 60, $remindAtUtc->format('Y-m-d H:i:s'), $channel);
            }
        }
    }

    /** @return string[] */
    private static function activeChannels(): array
    {
        $channels = [];

        if (Settings::bool('email_enabled', true)) {
            $channels[] = 'email';
        }

        if (Settings::bool('sms_enabled', false)) {
            $channels[] = 'sms';
        }

        if (Settings::bool('whatsapp_enabled', false)) {
            $channels[] = 'whatsapp';
        }

        return $channels === [] ? ['email'] : $channels;
    }

    private static function upsert(int $appointmentId, string $kind, int $offsetMinutes, string $remindAt, string $channel): void
    {
        try {
            Database::run(
                'INSERT INTO reminders (appointment_id, kind, offset_minutes, remind_at, channel, status, created_at)
                 VALUES (?, ?, ?, ?, ?, "scheduled", ?)
                 ON DUPLICATE KEY UPDATE
                     offset_minutes = VALUES(offset_minutes),
                     remind_at      = VALUES(remind_at),
                     status         = IF(status = "sent", "sent", "scheduled"),
                     error          = NULL',
                [$appointmentId, $kind, $offsetMinutes, $remindAt, $channel, Dates::utcStamp()]
            );
        } catch (\Throwable $e) {
            Logger::error('Could not schedule reminder: ' . $e->getMessage(), ['appointment' => $appointmentId]);
        }
    }

    /** Withdraw pending reminders — used on cancel, decline, complete and no-show. */
    public static function cancelFor(int $appointmentId): int
    {
        return Database::update(
            'reminders',
            ['status' => 'skipped'],
            'appointment_id = :aid AND status = :status',
            ['aid' => $appointmentId, 'status' => 'scheduled']
        );
    }

    /** Reminders that are due now. */
    public static function due(int $limit = 50): array
    {
        return Database::all(
            'SELECT r.* FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             WHERE r.status = "scheduled"
               AND r.remind_at <= UTC_TIMESTAMP()
               AND a.status IN ("confirmed","rescheduled","checked_in")
             ORDER BY r.remind_at
             LIMIT ' . max(1, $limit)
        );
    }

    /** Everything queued, for the Notifications → Reminders screen. */
    public static function queued(int $limit = 60): array
    {
        return Database::all(
            'SELECT r.*, a.reference, a.appointment_date, a.start_time, a.title, a.is_private,
                    v.full_name AS visitor_name
             FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE r.status = "scheduled"
             ORDER BY r.remind_at
             LIMIT ' . max(1, $limit)
        );
    }

    public static function history(int $limit = 60): array
    {
        return Database::all(
            'SELECT r.*, a.reference, a.appointment_date, a.start_time, a.title, a.is_private,
                    v.full_name AS visitor_name
             FROM reminders r
             JOIN appointments a ON a.id = r.appointment_id
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE r.status <> "scheduled"
             ORDER BY COALESCE(r.sent_at, r.remind_at) DESC
             LIMIT ' . max(1, $limit)
        );
    }

    /**
     * Send everything that is due.
     *
     * @return array{sent:int,skipped:int,failed:int,details:array<int,string>}
     */
    public static function process(int $limit = 50): array
    {
        $sent    = 0;
        $skipped = 0;
        $failed  = 0;
        $details = [];

        foreach (self::due($limit) as $reminder) {
            $appointment = AppointmentService::find((int) $reminder['appointment_id']);

            if ($appointment === null || !in_array((string) $appointment['status'], AppointmentService::SCHEDULED_STATUSES, true)) {
                Database::update('reminders', ['status' => 'skipped', 'error' => 'Appointment is no longer scheduled.'], 'id = :id', ['id' => (int) $reminder['id']]);
                $skipped++;
                continue;
            }

            // If the appointment has already started, the reminder is pointless.
            if (Dates::isPast((string) $appointment['appointment_date'], (string) $appointment['start_time'])) {
                Database::update('reminders', ['status' => 'skipped', 'error' => 'The appointment time had already passed.'], 'id = :id', ['id' => (int) $reminder['id']]);
                $skipped++;
                continue;
            }

            // No way to reach this visitor: skip quietly rather than reporting a
            // failure the office can do nothing about.
            $channel = (string) $reminder['channel'];
            $address = $channel === 'email'
                ? (string) ($appointment['visitor_email'] ?? '')
                : (string) ($appointment['visitor_phone'] ?? '');

            if ($address === '') {
                Database::update('reminders', [
                    'status' => 'skipped',
                    'error'  => 'No ' . ($channel === 'email' ? 'email address' : 'telephone number')
                        . ' on file for this visitor.',
                ], 'id = :id', ['id' => (int) $reminder['id']]);

                $skipped++;
                continue;
            }

            $window = self::windowPhrase((int) $reminder['offset_minutes']);
            $result = ['ok' => false, 'message' => 'No channel handled this reminder.'];

            try {
                switch ((string) $reminder['channel']) {
                    case 'email':
                        $email = (string) ($appointment['visitor_email'] ?? '');

                        if ($email === '') {
                            $result = ['ok' => false, 'message' => 'No email address on file for this visitor.'];
                            break;
                        }

                        $mailResult = \App\Support\Mailer::sendTemplate(
                            'appointment_reminder',
                            $email,
                            (string) ($appointment['visitor_name'] ?? ''),
                            array_merge(
                                NotificationService::appointmentVariables($appointment, true),
                                ['reminder_window' => $window]
                            ),
                            (int) $appointment['id']
                        );

                        $result = ['ok' => $mailResult['ok'], 'message' => $mailResult['message']];
                        break;

                    case 'sms':
                        $result = NotificationService::sendSms(
                            'appointment_reminder',
                            (string) ($appointment['visitor_phone'] ?? ''),
                            array_merge(NotificationService::appointmentVariables($appointment), ['reminder_window' => $window]),
                            (int) $appointment['id']
                        );
                        break;

                    case 'whatsapp':
                        $result = NotificationService::sendWhatsApp(
                            'appointment_confirmed',
                            (string) ($appointment['visitor_phone'] ?? ''),
                            array_merge(NotificationService::appointmentVariables($appointment), ['reminder_window' => $window]),
                            (int) $appointment['id']
                        );
                        break;
                }
            } catch (\Throwable $e) {
                $result = ['ok' => false, 'message' => $e->getMessage()];
            }

            if ($result['ok']) {
                Database::update('reminders', [
                    'status'  => 'sent',
                    'sent_at' => Dates::utcStamp(),
                    'error'   => null,
                ], 'id = :id', ['id' => (int) $reminder['id']]);

                // Keep the convenience flags on the appointment in step.
                if ((string) $reminder['kind'] === '24h') {
                    Database::update('appointments', ['reminder_24h_sent' => 1], 'id = :id', ['id' => (int) $appointment['id']]);
                } elseif ((string) $reminder['kind'] === '1h') {
                    Database::update('appointments', ['reminder_1h_sent' => 1], 'id = :id', ['id' => (int) $appointment['id']]);
                }

                $sent++;
                $details[] = sprintf('Sent %s %s reminder for %s.', $reminder['channel'], $reminder['kind'], $appointment['reference']);
            } else {
                Database::update('reminders', [
                    'status' => 'failed',
                    'error'  => \App\Core\Str::limit($result['message'], 480, ''),
                ], 'id = :id', ['id' => (int) $reminder['id']]);

                $failed++;
                $details[] = sprintf('Failed %s reminder for %s: %s', $reminder['channel'], $appointment['reference'], $result['message']);
            }
        }

        if ($sent > 0 || $failed > 0) {
            AuditService::system(
                'reminders',
                'Notifications',
                sprintf('Reminder run: %d sent, %d skipped, %d failed.', $sent, $skipped, $failed)
            );
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'failed' => $failed, 'details' => $details];
    }

    public static function windowPhrase(int $offsetMinutes): string
    {
        if ($offsetMinutes >= 1440) {
            $days = intdiv($offsetMinutes, 1440);

            return $days === 1 ? 'tomorrow' : 'in ' . $days . ' days';
        }

        if ($offsetMinutes >= 60) {
            $hours = intdiv($offsetMinutes, 60);

            return 'in ' . $hours . ' hour' . ($hours === 1 ? '' : 's');
        }

        return 'in ' . max(1, $offsetMinutes) . ' minutes';
    }

    /** Send an ad-hoc reminder now, from the appointment screen. */
    public static function sendNow(int $appointmentId): array
    {
        $appointment = AppointmentService::find($appointmentId);

        if ($appointment === null) {
            return ['ok' => false, 'message' => 'That appointment could not be found.'];
        }

        if (!in_array((string) $appointment['status'], AppointmentService::SCHEDULED_STATUSES, true)) {
            return ['ok' => false, 'message' => 'Reminders are only sent for scheduled appointments.'];
        }

        $email = (string) ($appointment['visitor_email'] ?? '');

        if ($email === '') {
            return ['ok' => false, 'message' => 'There is no email address on file for this visitor.'];
        }

        $result = \App\Support\Mailer::sendTemplate(
            'appointment_reminder',
            $email,
            (string) ($appointment['visitor_name'] ?? ''),
            array_merge(
                NotificationService::appointmentVariables($appointment, true),
                ['reminder_window' => 'shortly']
            ),
            $appointmentId
        );

        AuditService::log(
            'send_reminder',
            'Notifications',
            sprintf('Sent a manual reminder for appointment %s to %s.', $appointment['reference'], $email),
            'appointment',
            $appointmentId
        );

        return $result;
    }
}
