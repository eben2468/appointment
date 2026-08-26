<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Support\Mailer;
use App\Support\QrCode;

/**
 * Central notification hub.
 *
 * One call from a workflow ("this appointment was confirmed") fans out to every
 * enabled channel: in-app bell, email, SMS and WhatsApp. The SMS and WhatsApp
 * transports are fully wired — they log to sms_logs and post to the configured
 * gateway — and become live as soon as credentials are supplied in .env.
 */
final class NotificationService
{
    // ------------------------------------------------------------ in-app bell

    public static function notify(
        int $userId,
        string $type,
        string $title,
        ?string $message = null,
        ?string $link = null,
        string $icon = 'bell',
        string $severity = 'info',
        ?int $appointmentId = null
    ): void {
        try {
            Database::insert('notifications', [
                'user_id'        => $userId,
                'type'           => $type,
                'title'          => Str::limit($title, 175, ''),
                'message'        => $message === null ? null : Str::limit($message, 480, '…'),
                'link'           => $link,
                'icon'           => $icon,
                'severity'       => $severity,
                'appointment_id' => $appointmentId,
                'is_read'        => 0,
                'created_at'     => Dates::utcStamp(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Could not create notification: ' . $e->getMessage());
        }
    }

    /** Notify everyone who runs the office (secretaries and administrators). */
    public static function notifyOffice(
        string $type,
        string $title,
        ?string $message = null,
        ?string $link = null,
        string $icon = 'bell',
        string $severity = 'info',
        ?int $appointmentId = null
    ): void {
        foreach (self::officeUserIds() as $userId) {
            self::notify($userId, $type, $title, $message, $link, $icon, $severity, $appointmentId);
        }
    }

    public static function notifyExecutive(
        string $type,
        string $title,
        ?string $message = null,
        ?string $link = null,
        string $icon = 'bell',
        string $severity = 'info',
        ?int $appointmentId = null
    ): void {
        foreach (self::executiveUserIds() as $userId) {
            self::notify($userId, $type, $title, $message, $link, $icon, $severity, $appointmentId);
        }
    }

    /** @return int[] */
    public static function officeUserIds(): array
    {
        $rows = Database::all(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.slug IN ("secretary","super-admin") AND u.status = "active" AND u.deleted_at IS NULL'
        );

        return array_map('intval', array_column($rows, 'id'));
    }

    /** @return int[] */
    public static function executiveUserIds(): array
    {
        $rows = Database::all(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.slug = "vice-chancellor" AND u.status = "active" AND u.deleted_at IS NULL'
        );

        return array_map('intval', array_column($rows, 'id'));
    }

    public static function unreadCount(?int $userId = null): int
    {
        $userId ??= Auth::id();

        if ($userId === null) {
            return 0;
        }

        return (int) Database::value(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }

    public static function recent(?int $userId = null, int $limit = 8): array
    {
        $userId ??= Auth::id();

        if ($userId === null) {
            return [];
        }

        return Database::all(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    public static function markRead(int $notificationId, int $userId): bool
    {
        return Database::update(
            'notifications',
            ['is_read' => 1, 'read_at' => Dates::utcStamp()],
            'id = :id AND user_id = :uid AND is_read = 0',
            ['id' => $notificationId, 'uid' => $userId]
        ) > 0;
    }

    public static function markAllRead(int $userId): int
    {
        return Database::update(
            'notifications',
            ['is_read' => 1, 'read_at' => Dates::utcStamp()],
            'user_id = :uid AND is_read = 0',
            ['uid' => $userId]
        );
    }

    // ------------------------------------------------------- visitor messages

    /**
     * Send a templated message to a visitor across every enabled channel.
     *
     * @return array{email:?array,sms:?array,whatsapp:?array}
     */
    public static function sendToVisitor(
        string $templateSlug,
        array $appointment,
        array $extraVariables = [],
        bool $includeQr = false
    ): array {
        $variables = array_merge(self::appointmentVariables($appointment, $includeQr), $extraVariables);

        $result = ['email' => null, 'sms' => null, 'whatsapp' => null];

        $email = $appointment['visitor_email'] ?? null;
        $phone = $appointment['visitor_phone'] ?? null;
        $name  = (string) ($appointment['visitor_name'] ?? 'Sir/Madam');

        if (is_string($email) && $email !== '') {
            $result['email'] = Mailer::sendTemplate(
                $templateSlug,
                $email,
                $name,
                $variables,
                (int) $appointment['id']
            );
        }

        if (is_string($phone) && $phone !== '' && Settings::bool('sms_enabled', false)) {
            $result['sms'] = self::sendSms($templateSlug, $phone, $variables, (int) $appointment['id']);
        }

        if (is_string($phone) && $phone !== '' && Settings::bool('whatsapp_enabled', false)) {
            $result['whatsapp'] = self::sendWhatsApp($templateSlug, $phone, $variables, (int) $appointment['id']);
        }

        return $result;
    }

    /**
     * Template variables derived from a joined appointment row.
     * Expects the row shape returned by AppointmentService::find().
     */
    public static function appointmentVariables(array $appointment, bool $includeQr = false): array
    {
        $qr = '';

        if ($includeQr) {
            try {
                $qr = '<img src="' . QrCode::dataUri(self::verifyUrl($appointment), 4, 3)
                    . '" alt="Appointment QR code" width="132" height="132" style="border:1px solid #dde3ea;padding:6px;background:#fff">';
            } catch (\Throwable $e) {
                Logger::warning('QR generation failed: ' . $e->getMessage());
            }
        }

        $organization = (string) ($appointment['visitor_organization'] ?? '');

        return [
            'visitor_name'         => (string) ($appointment['visitor_name'] ?? 'Sir/Madam'),
            'visitor_email'        => (string) ($appointment['visitor_email'] ?? ''),
            'visitor_phone'        => (string) ($appointment['visitor_phone'] ?? ''),
            'visitor_organization' => $organization !== '' ? ' — ' . htmlspecialchars($organization, ENT_QUOTES) : '',
            'appointment_reference'=> (string) $appointment['reference'],
            'appointment_date'     => Dates::humanDate((string) $appointment['appointment_date']),
            'appointment_time'     => Dates::humanTime((string) $appointment['start_time']),
            'appointment_end_time' => Dates::humanTime((string) $appointment['end_time']),
            'appointment_duration' => Dates::humanDuration((int) $appointment['duration_minutes']),
            'appointment_location' => self::locationText($appointment),
            'appointment_purpose'  => (string) ($appointment['purpose'] ?? $appointment['title'] ?? ''),
            'appointment_category' => (string) ($appointment['category_name'] ?? 'General'),
            'appointment_mode'     => self::modeLabel((string) $appointment['meeting_mode']),
            'appointment_status'   => Str::title((string) $appointment['status']),
            'tracking_link'        => self::trackingUrl($appointment),
            'admin_link'           => Url::absolute('/appointments/' . (int) $appointment['id']),
            'qr_image'             => $qr,
        ];
    }

    public static function locationText(array $appointment): string
    {
        if (($appointment['meeting_mode'] ?? '') === 'virtual') {
            $link = (string) ($appointment['virtual_link'] ?? '');

            return $link !== '' ? 'Online — ' . $link : 'Online meeting (link to follow)';
        }

        if (($appointment['meeting_mode'] ?? '') === 'telephone') {
            return 'Telephone call';
        }

        $room = (string) ($appointment['room_name'] ?? '');
        $text = (string) ($appointment['location_text'] ?? '');

        if ($room !== '' && $text !== '') {
            return $room . ', ' . $text;
        }

        return $room !== '' ? $room : ($text !== '' ? $text : (string) Settings::get('office_address', 'Office of the Vice-Chancellor'));
    }

    public static function modeLabel(string $mode): string
    {
        return match ($mode) {
            'virtual'   => 'Online meeting',
            'telephone' => 'Telephone call',
            default     => 'In person',
        };
    }

    public static function trackingUrl(array $appointment): string
    {
        return Url::absolute('/appointment/track/' . (string) $appointment['public_token']);
    }

    public static function verifyUrl(array $appointment): string
    {
        return Url::absolute('/checkin/scan/' . (string) $appointment['public_token']);
    }

    // ------------------------------------------------------------------- SMS

    /** @return array{ok:bool,message:string} */
    public static function sendSms(string $templateSlug, string $phone, array $variables, ?int $appointmentId = null): array
    {
        $template = Database::first(
            'SELECT * FROM notification_templates WHERE slug = ? AND channel = "sms" AND is_active = 1',
            [$templateSlug]
        );

        if ($template === null) {
            return ['ok' => false, 'message' => 'No SMS template for "' . $templateSlug . '".'];
        }

        $message = Mailer::substitute(
            (string) $template['body_text'],
            array_merge(Mailer::globalVariables(), $variables),
            false
        );

        return self::dispatchText('sms', $phone, $message, $templateSlug, $appointmentId);
    }

    /** @return array{ok:bool,message:string} */
    public static function sendWhatsApp(string $templateSlug, string $phone, array $variables, ?int $appointmentId = null): array
    {
        $template = Database::first(
            'SELECT * FROM notification_templates WHERE slug = ? AND channel = "whatsapp" AND is_active = 1',
            [$templateSlug]
        );

        if ($template === null) {
            return ['ok' => false, 'message' => 'No WhatsApp template for "' . $templateSlug . '".'];
        }

        $message = Mailer::substitute(
            (string) $template['body_text'],
            array_merge(Mailer::globalVariables(), $variables),
            false
        );

        return self::dispatchText('whatsapp', $phone, $message, $templateSlug, $appointmentId);
    }

    /** Free-text message typed by the Secretary in the "Send message" dialog. */
    public static function sendCustomSms(string $phone, string $message, ?int $appointmentId = null): array
    {
        return self::dispatchText('sms', $phone, $message, 'manual', $appointmentId);
    }

    /**
     * Deliver an SMS or WhatsApp message through the configured gateway.
     *
     * The driver defaults to "log", which records the exact payload in sms_logs
     * so the whole flow is testable without a paid gateway. Set SMS_DRIVER=http
     * (or WHATSAPP_DRIVER=cloud_api) plus credentials to go live.
     *
     * @return array{ok:bool,message:string}
     */
    private static function dispatchText(string $channel, string $phone, string $message, string $slug, ?int $appointmentId): array
    {
        $phone  = self::normalisePhone($phone);
        $driver = $channel === 'sms'
            ? strtolower((string) Env::get('SMS_DRIVER', 'log'))
            : strtolower((string) Env::get('WHATSAPP_DRIVER', 'log'));

        if ($phone === '') {
            return ['ok' => false, 'message' => 'No usable telephone number was supplied.'];
        }

        $status   = 'logged';
        $error    = null;
        $provider = null;

        try {
            if ($channel === 'sms' && $driver === 'http') {
                $provider = self::postSmsGateway($phone, $message);
                $status   = 'sent';
            } elseif ($channel === 'whatsapp' && $driver === 'cloud_api') {
                $provider = self::postWhatsAppCloudApi($phone, $message);
                $status   = 'sent';
            }
        } catch (\Throwable $e) {
            $status = 'failed';
            $error  = $e->getMessage();
            Logger::error(strtoupper($channel) . ' delivery failed', ['to' => $phone, 'error' => $error]);
        }

        try {
            Database::insert('sms_logs', [
                'to_phone'       => $phone,
                'message'        => Str::limit($message, 980, ''),
                'channel'        => $channel,
                'template_slug'  => $slug,
                'appointment_id' => $appointmentId,
                'status'         => $status,
                'driver'         => $driver,
                'provider_ref'   => $provider,
                'error'          => $error === null ? null : Str::limit($error, 480, ''),
                'sent_at'        => $status === 'failed' ? null : Dates::utcStamp(),
                'created_at'     => Dates::utcStamp(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Could not write SMS log: ' . $e->getMessage());
        }

        return match ($status) {
            'sent'   => ['ok' => true, 'message' => ucfirst($channel) . ' sent.'],
            'logged' => ['ok' => true, 'message' => ucfirst($channel) . ' recorded in the delivery log (driver is "log").'],
            default  => ['ok' => false, 'message' => ucfirst($channel) . ' failed: ' . $error],
        };
    }

    /**
     * Generic HTTP SMS gateway. Most Ghanaian providers (Hubtel, mNotify,
     * Arkesel, Wigal) accept this shape; adjust SMS_ENDPOINT to match yours.
     */
    private static function postSmsGateway(string $phone, string $message): string
    {
        $endpoint = (string) Env::get('SMS_ENDPOINT', '');
        $apiKey   = (string) Env::get('SMS_API_KEY', '');

        if ($endpoint === '' || $apiKey === '') {
            throw new \RuntimeException('SMS_ENDPOINT and SMS_API_KEY must be set in .env before SMS can be sent.');
        }

        $response = self::httpPostJson($endpoint, [
            'sender'    => (string) Env::get('SMS_SENDER_ID', 'VVU-VC'),
            'recipient' => $phone,
            'message'   => $message,
        ], ['Authorization: Bearer ' . $apiKey]);

        return substr((string) ($response['id'] ?? $response['messageId'] ?? 'accepted'), 0, 100);
    }

    /** WhatsApp Cloud API text message. */
    private static function postWhatsAppCloudApi(string $phone, string $message): string
    {
        $phoneId = (string) Env::get('WHATSAPP_PHONE_ID', '');
        $token   = (string) Env::get('WHATSAPP_TOKEN', '');

        if ($phoneId === '' || $token === '') {
            throw new \RuntimeException('WHATSAPP_PHONE_ID and WHATSAPP_TOKEN must be set in .env before WhatsApp can be used.');
        }

        $response = self::httpPostJson(
            'https://graph.facebook.com/v19.0/' . $phoneId . '/messages',
            [
                'messaging_product' => 'whatsapp',
                'to'                => $phone,
                'type'              => 'text',
                'text'              => ['preview_url' => false, 'body' => $message],
            ],
            ['Authorization: Bearer ' . $token]
        );

        return substr((string) ($response['messages'][0]['id'] ?? 'accepted'), 0, 100);
    }

    private static function httpPostJson(string $url, array $payload, array $headers): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('The cURL extension is required to reach the messaging gateway.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new \RuntimeException('Could not open a connection to the gateway.');
        }

        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body   = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error  = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new \RuntimeException('Gateway unreachable: ' . ($error !== '' ? $error : 'no response'));
        }

        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException('Gateway returned HTTP ' . $status . ': ' . Str::limit((string) $body, 200));
        }

        $decoded = json_decode((string) $body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** Convert a local Ghanaian number to E.164 where possible. */
    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9+]/', '', $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '+')) {
            return $digits;
        }

        if (str_starts_with($digits, '00')) {
            return '+' . substr($digits, 2);
        }

        // 0244123456 → +233244123456
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+233' . substr($digits, 1);
        }

        if (str_starts_with($digits, '233')) {
            return '+' . $digits;
        }

        return $digits;
    }
}
