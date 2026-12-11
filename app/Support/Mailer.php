<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;

/**
 * Composes and delivers branded HTML email.
 *
 * Drivers:
 *   log   — records the message in email_logs and writes an .html file to
 *           storage/logs/mail so the whole notification flow can be exercised
 *           without an SMTP account. This is the default.
 *   smtp  — App\Support\Smtp
 *   mail  — PHP's mail()
 *
 * Every attempt is written to email_logs whether it succeeds or fails, which is
 * what the Notifications → Delivery log screen reads.
 */
final class Mailer
{
    /**
     * The Content-ID the masthead's <img> points at.
     *
     * The crest travels inside the message rather than being linked to. A
     * linked image has to be fetched by the reader's mail client — and Gmail
     * fetches through Google's own servers, which can no more reach this
     * installation's host than any other machine on the internet can. Embedded,
     * it displays wherever the message is opened.
     */
    private const LOGO_CID = 'vvu-crest';

    /**
     * Render a stored template and send it.
     *
     * @return array{ok:bool,message:string,log_id:int|null}
     */
    public static function sendTemplate(
        string $slug,
        string $toEmail,
        ?string $toName,
        array $variables,
        ?int $appointmentId = null,
        ?string $subjectOverride = null
    ): array {
        $template = Database::first(
            'SELECT * FROM notification_templates WHERE slug = ? AND channel = "email" AND is_active = 1',
            [$slug]
        );

        if ($template === null) {
            Logger::warning('Email template missing or inactive', ['slug' => $slug]);

            return ['ok' => false, 'message' => 'The email template "' . $slug . '" is not available.', 'log_id' => null];
        }

        $variables = array_merge(self::globalVariables(), $variables);

        $subject = self::substitute($subjectOverride ?? (string) $template['subject'], $variables, false);
        $inner   = self::substitute((string) $template['body_html'], $variables, true);
        $text    = self::substitute((string) ($template['body_text'] ?? ''), $variables, false);

        // Drop rows whose only content was an unfilled placeholder.
        $inner = self::pruneEmptyRows($inner);

        return self::send(
            $toEmail,
            $toName,
            $subject,
            self::wrap($subject, $inner),
            $text !== '' ? $text : strip_tags($inner),
            $slug,
            $appointmentId
        );
    }

    /** @return array{ok:bool,message:string,log_id:int|null} */
    public static function send(
        string $toEmail,
        ?string $toName,
        string $subject,
        string $html,
        string $text,
        ?string $templateSlug = null,
        ?int $appointmentId = null
    ): array {
        $driver = strtolower((string) Env::get('MAIL_DRIVER', 'log'));

        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'That email address is not valid.', 'log_id' => null];
        }

        if (!Settings::bool('email_enabled', true)) {
            $logId = self::log($toEmail, $toName, $subject, $html, $templateSlug, $appointmentId, 'logged', $driver, 'Email notifications are switched off in Settings.');

            return ['ok' => false, 'message' => 'Email notifications are switched off in Settings.', 'log_id' => $logId];
        }

        $from = [
            'email' => (string) Env::get('MAIL_FROM_ADDRESS', 'no-reply@localhost'),
            'name'  => (string) Env::get('MAIL_FROM_NAME', Settings::officeName()),
        ];

        $logo   = Settings::emailLogo();
        $inline = $logo === null
            ? []
            : [['cid' => self::LOGO_CID, 'path' => $logo['path'], 'mime' => $logo['mime']]];

        // A "cid:" address only means something inside an assembled message.
        // The copy kept for the delivery log is read in a browser, and PHP's
        // mail() path here sends no attachments, so those point at the hosted
        // file instead.
        $linked = $logo === null ? $html : str_replace('cid:' . self::LOGO_CID, $logo['url'], $html);

        try {
            switch ($driver) {
                case 'smtp':
                    $smtp = new Smtp(
                        (string) Env::get('MAIL_HOST', 'localhost'),
                        Env::int('MAIL_PORT', 587),
                        (string) Env::get('MAIL_ENCRYPTION', 'tls'),
                        (string) Env::get('MAIL_USERNAME', '') ?: null,
                        (string) Env::get('MAIL_PASSWORD', '') ?: null
                    );

                    $smtp->send(
                        $from,
                        [['email' => $toEmail, 'name' => (string) $toName]],
                        $subject,
                        $html,
                        $text,
                        ['Reply-To' => self::replyTo($from['email'])],
                        $inline
                    );
                    break;

                case 'mail':
                    $boundary = 'vvu-' . bin2hex(random_bytes(10));
                    $headers  = implode("\r\n", [
                        'From: ' . Smtp::encodeHeader($from['name']) . ' <' . $from['email'] . '>',
                        'Reply-To: ' . self::replyTo($from['email']),
                        'MIME-Version: 1.0',
                        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                    ]);

                    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$text\r\n"
                        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n$linked\r\n"
                        . "--$boundary--";

                    if (!@mail($toEmail, Smtp::encodeHeader($subject), $body, $headers)) {
                        throw new \RuntimeException('PHP mail() returned false. Check the server MTA configuration.');
                    }
                    break;

                case 'log':
                default:
                    self::writeToDisk($toEmail, $subject, $linked);
                    $logId = self::log($toEmail, $toName, $subject, $linked, $templateSlug, $appointmentId, 'logged', 'log');

                    return [
                        'ok'      => true,
                        'message' => 'Message recorded in the delivery log (mail driver is set to "log").',
                        'log_id'  => $logId,
                    ];
            }

            $logId = self::log($toEmail, $toName, $subject, $linked, $templateSlug, $appointmentId, 'sent', $driver);

            return ['ok' => true, 'message' => 'Email sent.', 'log_id' => $logId];
        } catch (\Throwable $e) {
            Logger::error('Email delivery failed', ['to' => $toEmail, 'error' => $e->getMessage()]);
            $logId = self::log($toEmail, $toName, $subject, $linked, $templateSlug, $appointmentId, 'failed', $driver, $e->getMessage());

            return ['ok' => false, 'message' => 'The email could not be delivered: ' . $e->getMessage(), 'log_id' => $logId];
        }
    }

    private static function log(
        string $toEmail,
        ?string $toName,
        string $subject,
        string $html,
        ?string $slug,
        ?int $appointmentId,
        string $status,
        string $driver,
        ?string $error = null
    ): ?int {
        try {
            return Database::insert('email_logs', [
                'to_email'       => $toEmail,
                'to_name'        => $toName,
                'subject'        => Str::limit($subject, 250, ''),
                'body_html'      => $html,
                'template_slug'  => $slug,
                'appointment_id' => $appointmentId,
                'status'         => $status,
                'driver'         => $driver,
                'error'          => $error === null ? null : Str::limit($error, 480, ''),
                'attempts'       => 1,
                'sent_at'        => in_array($status, ['sent', 'logged'], true) ? Dates::utcStamp() : null,
                'created_at'     => Dates::utcStamp(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Could not write email log: ' . $e->getMessage());

            return null;
        }
    }

    private static function writeToDisk(string $toEmail, string $subject, string $html): void
    {
        try {
            $dir  = \App\Core\Path::ensure(\App\Core\Path::storage('logs/mail'));
            $name = gmdate('Ymd-His') . '-' . preg_replace('/[^a-z0-9]+/i', '-', substr($toEmail, 0, 30)) . '.html';

            file_put_contents(
                $dir . '/' . $name,
                "<!-- To: $toEmail\n     Subject: $subject\n     Written: " . gmdate('c') . " -->\n" . $html
            );
        } catch (\Throwable) {
            // non-fatal
        }
    }

    // ------------------------------------------------------------- rendering

    /** Values available to every template. */
    public static function globalVariables(): array
    {
        return [
            'university_name' => Settings::universityName(),
            'office_name'     => Settings::officeName(),
            'system_name'     => Settings::systemName(),
            'contact_email'   => (string) Settings::get('contact_email', ''),
            'contact_phone'   => (string) Settings::get('contact_phone', ''),
            'office_address'  => (string) Settings::get('office_address', ''),
            'portal_link'     => Url::absolute('/appointment'),
            'login_link'      => Url::absolute('/login'),
            'current_year'    => Dates::now()->format('Y'),
        ];
    }

    /**
     * Replace {{placeholders}}. $escape is false for plain-text bodies and for
     * subjects; true for HTML, except for values explicitly marked as raw HTML
     * (the QR image and pre-built tables).
     */
    public static function substitute(string $body, array $variables, bool $escape): string
    {
        $rawKeys = ['qr_image', 'schedule_table', 'visitor_organization'];

        return (string) preg_replace_callback(
            '/\{\{\s*([a-z0-9_]+)\s*\}\}/i',
            static function (array $m) use ($variables, $escape, $rawKeys): string {
                $key   = strtolower($m[1]);
                $value = $variables[$key] ?? '';

                if ($value === null || $value === '') {
                    return '';
                }

                if (!$escape || in_array($key, $rawKeys, true)) {
                    return (string) $value;
                }

                return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            },
            $body
        );
    }

    /** Remove detail rows and note blocks left empty after substitution. */
    private static function pruneEmptyRows(string $html): string
    {
        $html = (string) preg_replace('#<tr>\s*<th>[^<]*</th>\s*<td[^>]*>\s*</td>\s*</tr>#i', '', $html);
        $html = (string) preg_replace('#<div class="note">\s*(<strong>[^<]*</strong>\s*)?(<br\s*/?>)?\s*</div>#i', '', $html);

        return $html;
    }

    /**
     * The branded email shell. Table-based and inline-styled, because that is
     * what mail clients reliably render.
     */
    /**
     * Where replies to our email should go.
     *
     * MAIL_REPLY_TO (one address or several, comma-separated) plus every active
     * secretary and administrator, so a visitor answering an email reaches the
     * whole office rather than whichever single mailbox sends the mail.
     * Set MAIL_REPLY_OFFICE=false in .env to use MAIL_REPLY_TO alone.
     */
    public static function replyTo(string $fallback): string
    {
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        $addresses = [];

        foreach (explode(',', (string) Env::get('MAIL_REPLY_TO', $fallback)) as $address) {
            $address = strtolower(trim($address));
            if (filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $addresses[$address] = true;
            }
        }

        if (Env::bool('MAIL_REPLY_OFFICE', true)) {
            try {
                foreach (\App\Services\VisitorMessageService::officeRecipients() as $person) {
                    $address = strtolower(trim((string) $person['email']));
                    if (filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $addresses[$address] = true;
                    }
                }
            } catch (\Throwable) {
                // The database being unavailable must never stop an email.
            }
        }

        if ($addresses === []) {
            $addresses[strtolower($fallback)] = true;
        }

        return $cached = implode(', ', array_keys($addresses));
    }

    public static function wrap(string $title, string $inner): string
    {
        $university = Str::e(Settings::universityName());
        $office     = Str::e(Settings::officeName());
        $crest      = self::crestCell();
        $year       = Dates::now()->format('Y');
        $address    = Str::e((string) Settings::get('office_address', ''));
        $email      = Str::e((string) Settings::get('contact_email', ''));
        $phone      = Str::e((string) Settings::get('contact_phone', ''));
        $safeTitle  = Str::e($title);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$safeTitle</title>
<style>
  body { margin:0; padding:0; background:#eef1f5; -webkit-font-smoothing:antialiased; }
  table { border-collapse:collapse; }
  .wrapper { width:100%; background:#eef1f5; padding:28px 12px; }
  .shell { width:100%; max-width:600px; margin:0 auto; background:#ffffff;
           border:1px solid #dde3ea; border-radius:8px; overflow:hidden; }
  .masthead { background-color:#1557B0;
              background-image:linear-gradient(135deg,#2E6FD0 0%,#1557B0 54%,#0E4088 100%);
              padding:24px 32px; }
  .masthead h1 { margin:0; font:700 16px/1.25 Helvetica,Arial,sans-serif;
                 color:#ffffff; letter-spacing:.07em; text-transform:uppercase; }
  .masthead p { margin:5px 0 0; font:400 13px/1.4 Helvetica,Arial,sans-serif; color:#CFE0F7; }
  .crest { background:#ffffff; border-radius:10px; }
  .rule { height:4px; line-height:4px; font-size:0; background:#C9A227;
          background-image:linear-gradient(90deg,#A67F14 0%,#C9A227 22%,#F0D77A 50%,#C9A227 78%,#A67F14 100%); }
  .body { padding:32px; font:400 15px/1.65 Helvetica,Arial,sans-serif; color:#293445; }
  .body p { margin:0 0 15px; }
  .body h2 { font:600 17px/1.4 Helvetica,Arial,sans-serif; color:#1E3A8A; margin:24px 0 10px; }
  table.detail { width:100%; margin:20px 0; border:1px solid #e2e7ee; }
  table.detail th { width:38%; text-align:left; padding:10px 14px; background:#f6f8fb;
                    border-bottom:1px solid #e2e7ee; font:600 13px/1.4 Helvetica,Arial,sans-serif;
                    color:#5a6b82; vertical-align:top; }
  table.detail td { padding:10px 14px; border-bottom:1px solid #e2e7ee;
                    font:400 14px/1.5 Helvetica,Arial,sans-serif; color:#1f2937; }
  .struck { text-decoration:line-through; color:#8a94a4; }
  .note { margin:18px 0; padding:14px 16px; background:#fbf8f1; border-left:3px solid #c9a227;
          font:400 14px/1.6 Helvetica,Arial,sans-serif; color:#41372a; }
  .action { margin:26px 0; text-align:center; }
  a.button { display:inline-block; padding:12px 26px; background:#1557B0; color:#ffffff !important;
             text-decoration:none; font:600 14px/1 Helvetica,Arial,sans-serif; border-radius:8px; }
  .centre { text-align:center; }
  .caption { font:400 12px/1.6 Helvetica,Arial,sans-serif; color:#7b8798; }
  .code { display:inline-block; padding:12px 22px; background:#f2f5f9; border:1px solid #d8e0ea;
          font:700 26px/1 'Courier New',monospace; letter-spacing:.22em; color:#1E3A8A; }
  .code-inline { font:600 14px/1 'Courier New',monospace; background:#f2f5f9; padding:3px 7px;
                 border:1px solid #d8e0ea; }
  .footer { padding:22px 32px; background:#f6f8fb; border-top:1px solid #e2e7ee;
            font:400 12px/1.7 Helvetica,Arial,sans-serif; color:#7b8798; }
  .footer strong { color:#5a6b82; }
  @media only screen and (max-width:520px) {
    .body, .masthead, .footer { padding-left:20px !important; padding-right:20px !important; }
    table.detail th, table.detail td { display:block; width:100% !important; box-sizing:border-box; }
    table.detail th { border-bottom:0; padding-bottom:2px; }
  }
</style>
</head>
<body>
<div class="wrapper">
  <table role="presentation" class="shell" cellpadding="0" cellspacing="0">
    <tr><td class="masthead" bgcolor="#1557B0" style="background-color:#1557B0;padding:24px 32px;">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
$crest        <td style="vertical-align:middle;">
          <h1 style="margin:0;font:700 16px/1.25 Helvetica,Arial,sans-serif;color:#ffffff;letter-spacing:.07em;text-transform:uppercase;">$university</h1>
          <p style="margin:5px 0 0;font:400 13px/1.4 Helvetica,Arial,sans-serif;color:#CFE0F7;">$office</p>
        </td>
      </tr></table>
    </td></tr>
    <tr><td class="rule" bgcolor="#C9A227" style="height:4px;line-height:4px;font-size:0;">&nbsp;</td></tr>
    <tr><td class="body">$inner</td></tr>
    <tr><td class="footer">
      <p style="margin:0 0 6px"><strong>$office</strong>, $university</p>
      <p style="margin:0 0 6px">$address</p>
      <p style="margin:0 0 10px">$phone &nbsp;&middot;&nbsp; $email</p>
      <p style="margin:0">This message was sent by the appointment system of the $office.
      Please do not reply to it with confidential information.</p>
      <p style="margin:8px 0 0">&copy; $year $university</p>
    </td></tr>
  </table>
</div>
</body>
</html>
HTML;
    }

    /**
     * The University's mark, on a white tile, as the first cell of the masthead.
     *
     * Returns an empty string when no logo has been uploaded, in which case the
     * masthead is simply the name and the office — which is also what a reader
     * sees whenever their mail client blocks remote images, so the header is
     * built to read properly either way.
     */
    private static function crestCell(): string
    {
        if (Settings::emailLogo() === null) {
            return '';
        }

        return '        <td width="62" style="padding-right:16px;vertical-align:middle;">'
            . '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td class="crest" bgcolor="#ffffff" style="background:#ffffff;border-radius:10px;padding:5px;">'
            . '<img src="cid:' . self::LOGO_CID . '" alt="" width="46" height="46" '
            . 'style="display:block;width:46px;height:46px;border:0;outline:none;text-decoration:none;">'
            . '</td></tr></table></td>' . "\n";
    }

    /** Used by Settings → send a test message. */
    public static function sendTest(string $toEmail): array
    {
        $inner = '<p>This is a test message from the ' . Str::e(Settings::systemName()) . '.</p>'
            . '<p>If you can read this, outgoing mail is configured correctly.</p>'
            . '<table class="detail">'
            . '<tr><th>Driver</th><td>' . Str::e((string) Env::get('MAIL_DRIVER', 'log')) . '</td></tr>'
            . '<tr><th>Host</th><td>' . Str::e((string) Env::get('MAIL_HOST', '—')) . ':' . Env::int('MAIL_PORT', 0) . '</td></tr>'
            . '<tr><th>Sent at</th><td>' . Str::e(Dates::now()->format('j M Y, H:i')) . '</td></tr>'
            . '</table>';

        return self::send(
            $toEmail,
            null,
            'Test message from ' . Settings::systemName(),
            self::wrap('Test message', $inner),
            'This is a test message from the ' . Settings::systemName() . '.',
            'test'
        );
    }
}
