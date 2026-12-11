<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Settings;
use App\Core\Str;
use App\Support\Mailer;

/**
 * The conversation between a visitor and the office about one appointment.
 *
 * Visitors write from their tracking page; the office reads and answers from
 * the appointment record or the "Visitor messages" inbox. Every visitor message
 * is also copied by email to every secretary and administrator, so no reply
 * depends on which single mailbox it happened to reach.
 */
final class VisitorMessageService
{
    public const PER_PAGE = 30;

    public static function available(): bool
    {
        static $exists = null;

        return $exists ??= Database::tableExists('visitor_messages');
    }

    /** @return array<int, array<string, mixed>> */
    public static function forAppointment(int $appointmentId): array
    {
        if (!self::available()) {
            return [];
        }

        return Database::all(
            'SELECT * FROM visitor_messages WHERE appointment_id = :id ORDER BY created_at ASC, id ASC',
            ['id' => $appointmentId]
        );
    }

    /** Whether the visitor has already accepted the time currently offered. */
    public static function hasAcceptedCurrentTime(array $appointment): bool
    {
        if (!self::available()) {
            return false;
        }

        $since = (string) ($appointment['approved_at'] ?? $appointment['updated_at'] ?? '1970-01-01 00:00:00');

        return (int) Database::value(
            'SELECT COUNT(*) FROM visitor_messages
              WHERE appointment_id = :id AND sender = "visitor" AND kind IN ("accepted","declined") AND created_at >= :since',
            ['id' => (int) $appointment['id'], 'since' => $since]
        ) > 0;
    }

    public static function unreadCount(): int
    {
        if (!self::available()) {
            return 0;
        }

        try {
            return (int) Database::value('SELECT COUNT(*) FROM visitor_messages WHERE sender = "visitor" AND is_read = 0');
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Record a message from the visitor, tell the office in the app and by email.
     *
     * @param 'message'|'accepted'|'declined' $kind
     */
    public static function fromVisitor(array $appointment, string $kind, string $body, string $ip): int
    {
        $id = Database::insert('visitor_messages', [
            'appointment_id' => (int) $appointment['id'],
            'sender'         => 'visitor',
            'user_id'        => null,
            'author_name'    => Str::limit((string) ($appointment['visitor_name'] ?? 'Visitor'), 155, ''),
            'kind'           => $kind,
            'body'           => $body,
            'is_read'        => 0,
            'ip_address'     => Str::limit($ip, 45, ''),
            'created_at'     => Dates::utcStamp(),
        ]);

        $headline = match ($kind) {
            'accepted' => 'A visitor has accepted the suggested time',
            'declined' => 'A visitor cannot make the suggested time',
            default    => 'New message from a visitor',
        };

        NotificationService::notifyOffice(
            'visitor_message',
            $headline,
            sprintf('%s (%s): %s', $appointment['visitor_name'] ?? 'Visitor', $appointment['reference'], Str::limit($body, 200, '…')),
            '/appointments/' . (int) $appointment['id'] . '#messages',
            $kind === 'declined' ? 'calendar-x' : ($kind === 'accepted' ? 'check-circle' : 'mail'),
            $kind === 'declined' ? 'warning' : 'info',
            (int) $appointment['id']
        );

        self::emailOffice($appointment, $headline, $body);

        AuditService::system(
            'visitor_message',
            'Appointments',
            sprintf('The visitor for %s sent a message to the office (%s).', $appointment['reference'], $kind)
        );

        return $id;
    }

    /** Record the office's answer and send it to the visitor by email. */
    public static function fromOffice(array $appointment, string $body): array
    {
        Database::insert('visitor_messages', [
            'appointment_id' => (int) $appointment['id'],
            'sender'         => 'office',
            'user_id'        => Auth::id(),
            'author_name'    => Str::limit(Auth::name(), 155, ''),
            'kind'           => 'message',
            'body'           => $body,
            'is_read'        => 1,
            'read_by'        => Auth::id(),
            'read_at'        => Dates::utcStamp(),
            'created_at'     => Dates::utcStamp(),
        ]);

        self::markRead((int) $appointment['id']);

        $email = (string) ($appointment['visitor_email'] ?? '');

        if ($email === '') {
            return ['ok' => false, 'message' => 'The reply is saved on their tracking page, but there is no email address on file to send it to.'];
        }

        $subject = 'Re: your appointment ' . $appointment['reference'];
        $inner   = '<p>Dear ' . Str::e((string) $appointment['visitor_name']) . ',</p>'
            . '<p>' . nl2br(Str::e($body)) . '</p>'
            . '<p class="action"><a class="button" href="' . Str::e(NotificationService::trackingUrl($appointment))
            . '">View or reply on your appointment page</a></p>'
            . '<p>Yours sincerely,<br>' . Str::e(Auth::name()) . '<br>' . Str::e(Settings::officeName()) . '</p>';

        $result = Mailer::send(
            $email,
            (string) $appointment['visitor_name'],
            $subject,
            Mailer::wrap($subject, $inner),
            $body . "\n\nView or reply: " . NotificationService::trackingUrl($appointment),
            'visitor_reply',
            (int) $appointment['id']
        );

        return $result['ok']
            ? ['ok' => true, 'message' => 'Reply sent. The visitor has been emailed and can also see it on their tracking page.']
            : ['ok' => false, 'message' => 'The reply is saved on their tracking page, but the email could not be sent: ' . $result['message']];
    }

    public static function markRead(int $appointmentId): void
    {
        if (!self::available()) {
            return;
        }

        Database::run(
            'UPDATE visitor_messages SET is_read = 1, read_by = :uid, read_at = :at
              WHERE appointment_id = :id AND sender = "visitor" AND is_read = 0',
            ['uid' => Auth::id(), 'at' => Dates::utcStamp(), 'id' => $appointmentId]
        );
    }

    /**
     * One page of the inbox: the latest visitor message per appointment.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public static function inbox(string $filter, int $limit, int $offset): array
    {
        if (!self::available()) {
            return ['rows' => [], 'total' => 0];
        }

        $where = $filter === 'unread' ? 'AND m.is_read = 0' : '';

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM visitor_messages m WHERE m.sender = 'visitor' $where"
        );

        $rows = Database::all(
            "SELECT m.*, a.reference, a.appointment_date, a.start_time, a.status,
                    u.first_name AS reader_first, u.last_name AS reader_last
               FROM visitor_messages m
               JOIN appointments a ON a.id = m.appointment_id
               LEFT JOIN users u ON u.id = m.read_by
              WHERE m.sender = 'visitor' $where
              ORDER BY m.created_at DESC, m.id DESC
              LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<int, array{email:string, name:string}> */
    public static function officeRecipients(): array
    {
        return Database::all(
            'SELECT u.email, CONCAT(u.first_name, " ", u.last_name) AS name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE r.slug IN ("secretary","super-admin") AND u.status = "active" AND u.deleted_at IS NULL
                AND u.email IS NOT NULL AND u.email <> ""'
        );
    }

    private static function emailOffice(array $appointment, string $headline, string $body): void
    {
        $subject = $headline . ' — ' . $appointment['reference'];
        $link    = \App\Core\Url::absolute('/appointments/' . (int) $appointment['id'] . '#messages');

        $inner = '<p>' . Str::e($headline) . '.</p>'
            . '<table class="detail">'
            . '<tr><th>Visitor</th><td>' . Str::e((string) ($appointment['visitor_name'] ?? '')) . '</td></tr>'
            . '<tr><th>Reference</th><td>' . Str::e((string) $appointment['reference']) . '</td></tr>'
            . '<tr><th>Appointment</th><td>' . Str::e(Dates::humanDate((string) $appointment['appointment_date']))
            . ' at ' . Str::e(Dates::humanTime((string) $appointment['start_time'])) . '</td></tr>'
            . '</table>'
            . '<p><strong>Their message:</strong><br>' . nl2br(Str::e($body)) . '</p>'
            . '<p class="action"><a class="button" href="' . Str::e($link) . '">Open the appointment</a></p>';

        $html = Mailer::wrap($subject, $inner);
        $text = $headline . "\n\n" . $body . "\n\nOpen: " . $link;
        $seen = [];

        foreach (self::officeRecipients() as $person) {
            $address = strtolower(trim((string) $person['email']));

            if ($address === '' || isset($seen[$address])) {
                continue;
            }

            $seen[$address] = true;

            try {
                Mailer::send($address, (string) $person['name'], $subject, $html, $text, 'visitor_message_office', (int) $appointment['id']);
            } catch (\Throwable $e) {
                Logger::error('Could not email the office about a visitor message: ' . $e->getMessage());
            }
        }
    }
}
