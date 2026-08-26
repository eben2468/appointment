<?php
declare(strict_types=1);

namespace Database;

/**
 * The message templates shipped with the system.
 *
 * Only the *body* of each message lives here — the branded header, footer and
 * typography are applied by App\Support\Mailer, so an administrator can edit the
 * wording in Settings → Notification templates without breaking the layout.
 *
 * Placeholders use {{double_braces}} and are listed per template so the editor
 * can show the author which ones are available.
 */
final class TemplateLibrary
{
    private const COMMON_VARS = 'visitor_name,appointment_reference,appointment_date,appointment_time,'
        . 'appointment_end_time,appointment_duration,appointment_location,appointment_purpose,'
        . 'appointment_category,appointment_mode,university_name,office_name,contact_email,'
        . 'contact_phone,tracking_link';

    /** @return array<int, array<string, string>> */
    public static function all(): array
    {
        return array_merge(self::emails(), self::smsMessages());
    }

    private static function emails(): array
    {
        return [
            [
                'slug'        => 'appointment_received',
                'name'        => 'Appointment request received',
                'channel'     => 'email',
                'subject'     => 'We have received your appointment request — {{appointment_reference}}',
                'description' => 'Sent immediately after someone submits a request through the public portal.',
                'variables'   => self::COMMON_VARS,
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Thank you for writing to the {{office_name}}. We have received your request for an
appointment with the Vice-Chancellor and it is now with the office for review.</p>

<table class="detail">
  <tr><th>Reference</th><td><strong>{{appointment_reference}}</strong></td></tr>
  <tr><th>Requested date</th><td>{{appointment_date}}</td></tr>
  <tr><th>Requested time</th><td>{{appointment_time}}</td></tr>
  <tr><th>Purpose</th><td>{{appointment_purpose}}</td></tr>
  <tr><th>Category</th><td>{{appointment_category}}</td></tr>
</table>

<p>Please keep your reference number safe. You can check the progress of your request at
any time using the link below.</p>

<p class="action"><a href="{{tracking_link}}" class="button">Check the status of my request</a></p>

<p>We aim to respond within two working days. If your matter is urgent, please telephone
the office on {{contact_phone}}.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nWe have received your appointment request.\n\n"
                    . "Reference: {{appointment_reference}}\nRequested date: {{appointment_date}}\n"
                    . "Requested time: {{appointment_time}}\nPurpose: {{appointment_purpose}}\n\n"
                    . "Track your request: {{tracking_link}}\n\n{{office_name}}\n{{university_name}}",
            ],

            [
                'slug'        => 'appointment_confirmed',
                'name'        => 'Appointment confirmed',
                'channel'     => 'email',
                'subject'     => 'Your appointment is confirmed for {{appointment_date}} — {{appointment_reference}}',
                'description' => 'Sent when the office approves a request.',
                'variables'   => self::COMMON_VARS . ',message,qr_image,approved_by',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Your appointment with the Vice-Chancellor of {{university_name}} has been
<strong>confirmed</strong>. The details are set out below.</p>

<table class="detail">
  <tr><th>Reference</th><td><strong>{{appointment_reference}}</strong></td></tr>
  <tr><th>Date</th><td>{{appointment_date}}</td></tr>
  <tr><th>Time</th><td>{{appointment_time}} – {{appointment_end_time}}</td></tr>
  <tr><th>Duration</th><td>{{appointment_duration}}</td></tr>
  <tr><th>Venue</th><td>{{appointment_location}}</td></tr>
  <tr><th>Format</th><td>{{appointment_mode}}</td></tr>
  <tr><th>Purpose</th><td>{{appointment_purpose}}</td></tr>
</table>

<div class="note">{{message}}</div>

<p class="centre">{{qr_image}}<br>
<span class="caption">Please present this code at reception on arrival.</span></p>

<p><strong>Before you come:</strong> kindly arrive ten minutes early and report to the
reception desk in the Administration Block.</p>

<p class="action"><a href="{{tracking_link}}" class="button">View or change this appointment</a></p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nYour appointment is CONFIRMED.\n\n"
                    . "Reference: {{appointment_reference}}\nDate: {{appointment_date}}\n"
                    . "Time: {{appointment_time}} - {{appointment_end_time}}\nVenue: {{appointment_location}}\n\n"
                    . "{{message}}\n\nManage this appointment: {{tracking_link}}\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_declined',
                'name'        => 'Appointment declined',
                'channel'     => 'email',
                'subject'     => 'Regarding your appointment request — {{appointment_reference}}',
                'description' => 'Sent when the office is unable to grant a request.',
                'variables'   => self::COMMON_VARS . ',reason',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Thank you for your request to meet the Vice-Chancellor of {{university_name}}.</p>

<p>Regrettably the office is unable to grant this appointment.</p>

<div class="note"><strong>Reason:</strong> {{reason}}</div>

<table class="detail">
  <tr><th>Reference</th><td>{{appointment_reference}}</td></tr>
  <tr><th>Date requested</th><td>{{appointment_date}}</td></tr>
</table>

<p>If you believe your matter can be handled by another office, or if circumstances
change, you are welcome to submit a fresh request. You may also write to us at
{{contact_email}}.</p>

<p>We appreciate your interest in {{university_name}}.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nYour appointment request {{appointment_reference}} "
                    . "could not be granted.\n\nReason: {{reason}}\n\nYou may submit a new request or write to "
                    . "{{contact_email}}.\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_rescheduled',
                'name'        => 'Appointment rescheduled',
                'channel'     => 'email',
                'subject'     => 'Your appointment has moved to {{appointment_date}} — {{appointment_reference}}',
                'description' => 'Sent when the office moves an appointment to a new date or time.',
                'variables'   => self::COMMON_VARS . ',original_date,original_time,reason,message',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Your appointment with the Vice-Chancellor has been moved. We are sorry for any
inconvenience this causes.</p>

<table class="detail">
  <tr><th>Reference</th><td><strong>{{appointment_reference}}</strong></td></tr>
  <tr><th>Previously</th><td class="struck">{{original_date}} at {{original_time}}</td></tr>
  <tr><th>Now</th><td><strong>{{appointment_date}} at {{appointment_time}}</strong></td></tr>
  <tr><th>Venue</th><td>{{appointment_location}}</td></tr>
</table>

<div class="note"><strong>Reason:</strong> {{reason}}<br>{{message}}</div>

<p class="action"><a href="{{tracking_link}}" class="button">Confirm or change this appointment</a></p>

<p>If the new time does not suit you, please let us know as soon as possible on
{{contact_phone}} and we will look for an alternative.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nYour appointment {{appointment_reference}} has moved.\n\n"
                    . "Was: {{original_date}} at {{original_time}}\nNow: {{appointment_date}} at {{appointment_time}}\n"
                    . "Venue: {{appointment_location}}\n\nReason: {{reason}}\n\n{{tracking_link}}\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_cancelled',
                'name'        => 'Appointment cancelled',
                'channel'     => 'email',
                'subject'     => 'Your appointment on {{appointment_date}} has been cancelled — {{appointment_reference}}',
                'description' => 'Sent when an appointment is called off.',
                'variables'   => self::COMMON_VARS . ',reason,cancelled_by',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Your appointment with the Vice-Chancellor has been cancelled.</p>

<table class="detail">
  <tr><th>Reference</th><td>{{appointment_reference}}</td></tr>
  <tr><th>Date</th><td class="struck">{{appointment_date}} at {{appointment_time}}</td></tr>
  <tr><th>Cancelled by</th><td>{{cancelled_by}}</td></tr>
</table>

<div class="note"><strong>Reason:</strong> {{reason}}</div>

<p>You are welcome to request a new appointment whenever you are ready.</p>

<p class="action"><a href="{{tracking_link}}" class="button">Request a new appointment</a></p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nYour appointment {{appointment_reference}} on "
                    . "{{appointment_date}} at {{appointment_time}} has been cancelled.\n\nReason: {{reason}}\n\n"
                    . "{{office_name}}",
            ],

            [
                'slug'        => 'appointment_reminder',
                'name'        => 'Appointment reminder',
                'channel'     => 'email',
                'subject'     => 'Reminder: your appointment {{reminder_window}} — {{appointment_reference}}',
                'description' => 'Sent automatically before the appointment, at the intervals set in Settings.',
                'variables'   => self::COMMON_VARS . ',reminder_window,qr_image',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>This is a courtesy reminder of your appointment with the Vice-Chancellor of
{{university_name}} {{reminder_window}}.</p>

<table class="detail">
  <tr><th>Reference</th><td><strong>{{appointment_reference}}</strong></td></tr>
  <tr><th>Date</th><td>{{appointment_date}}</td></tr>
  <tr><th>Time</th><td>{{appointment_time}} – {{appointment_end_time}}</td></tr>
  <tr><th>Venue</th><td>{{appointment_location}}</td></tr>
</table>

<p class="centre">{{qr_image}}</p>

<p>Kindly arrive ten minutes early and report to reception. If you are no longer able to
attend, please tell us on {{contact_phone}} so the time can be offered to someone else.</p>

<p class="action"><a href="{{tracking_link}}" class="button">View this appointment</a></p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nReminder: your appointment {{reminder_window}}.\n\n"
                    . "Reference: {{appointment_reference}}\n{{appointment_date}} at {{appointment_time}}\n"
                    . "Venue: {{appointment_location}}\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_info_requested',
                'name'        => 'More information requested',
                'channel'     => 'email',
                'subject'     => 'We need a little more information — {{appointment_reference}}',
                'description' => 'Sent when the office needs further details before deciding.',
                'variables'   => self::COMMON_VARS . ',message',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Thank you for your appointment request. Before the office can proceed we would be
grateful for some further information.</p>

<div class="note">{{message}}</div>

<table class="detail">
  <tr><th>Reference</th><td>{{appointment_reference}}</td></tr>
  <tr><th>Requested date</th><td>{{appointment_date}}</td></tr>
</table>

<p>Please reply to this email, or telephone the office on {{contact_phone}}, and we will
continue with your request.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nWe need more information about request "
                    . "{{appointment_reference}}:\n\n{{message}}\n\nPlease reply to this email.\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_alternative',
                'name'        => 'Alternative time suggested',
                'channel'     => 'email',
                'subject'     => 'An alternative time for your appointment — {{appointment_reference}}',
                'description' => 'Sent when the requested time is unavailable and the office proposes another.',
                'variables'   => self::COMMON_VARS . ',original_date,original_time,message',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>The Vice-Chancellor is not available at the time you requested. The office would like
to propose the following alternative.</p>

<table class="detail">
  <tr><th>You asked for</th><td class="struck">{{original_date}} at {{original_time}}</td></tr>
  <tr><th>We can offer</th><td><strong>{{appointment_date}} at {{appointment_time}}</strong></td></tr>
  <tr><th>Reference</th><td>{{appointment_reference}}</td></tr>
</table>

<div class="note">{{message}}</div>

<p class="action"><a href="{{tracking_link}}" class="button">Accept or decline this time</a></p>

<p>If neither suits you, telephone the office on {{contact_phone}} and we will keep
looking.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nWe propose {{appointment_date}} at {{appointment_time}} "
                    . "instead of {{original_date}} at {{original_time}}.\n\nReference: {{appointment_reference}}\n"
                    . "Respond here: {{tracking_link}}\n\n{{office_name}}",
            ],

            [
                'slug'        => 'appointment_followup',
                'name'        => 'Appointment follow-up',
                'channel'     => 'email',
                'subject'     => 'Following up on your meeting of {{appointment_date}}',
                'description' => 'Sent after a meeting when there is something to follow up.',
                'variables'   => self::COMMON_VARS . ',message,followup_task,followup_due',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>Thank you for meeting the Vice-Chancellor on {{appointment_date}}.</p>

<div class="note">{{message}}</div>

<table class="detail">
  <tr><th>Follow-up</th><td>{{followup_task}}</td></tr>
  <tr><th>Expected by</th><td>{{followup_due}}</td></tr>
  <tr><th>Reference</th><td>{{appointment_reference}}</td></tr>
</table>

<p>If you have any questions in the meantime, please write to {{contact_email}}.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nFollowing up on your meeting of {{appointment_date}}.\n\n"
                    . "{{message}}\n\nFollow-up: {{followup_task}} (by {{followup_due}})\n\n{{office_name}}",
            ],

            [
                'slug'        => 'waiting_list_available',
                'name'        => 'A slot has become available',
                'channel'     => 'email',
                'subject'     => 'A time has opened up on {{appointment_date}}',
                'description' => 'Sent to people on the waiting list when a suitable slot is freed.',
                'variables'   => 'visitor_name,appointment_date,appointment_time,office_name,university_name,tracking_link,contact_phone',
                'body_html'   => <<<'HTML'
<p>Dear {{visitor_name}},</p>

<p>You asked to be told if a time became available with the Vice-Chancellor. One has just
opened up.</p>

<table class="detail">
  <tr><th>Date</th><td><strong>{{appointment_date}}</strong></td></tr>
  <tr><th>Time</th><td><strong>{{appointment_time}}</strong></td></tr>
</table>

<p class="action"><a href="{{tracking_link}}" class="button">Request this time</a></p>

<p>Slots are offered in the order people joined the list, so please respond promptly. You
may also call the office on {{contact_phone}}.</p>
HTML,
                'body_text'   => "Dear {{visitor_name}},\n\nA slot has opened on {{appointment_date}} at "
                    . "{{appointment_time}}.\n\nRequest it here: {{tracking_link}}\n\n{{office_name}}",
            ],

            [
                'slug'        => 'office_new_request',
                'name'        => 'New request — notice to the office',
                'channel'     => 'email',
                'subject'     => 'New appointment request from {{visitor_name}} — {{appointment_reference}}',
                'description' => 'Internal notice sent to the Secretary when a request arrives.',
                'variables'   => self::COMMON_VARS . ',visitor_organization,visitor_email,visitor_phone,admin_link',
                'body_html'   => <<<'HTML'
<p>A new appointment request has arrived through the public portal.</p>

<table class="detail">
  <tr><th>Reference</th><td><strong>{{appointment_reference}}</strong></td></tr>
  <tr><th>From</th><td>{{visitor_name}}{{visitor_organization}}</td></tr>
  <tr><th>Contact</th><td>{{visitor_email}} &middot; {{visitor_phone}}</td></tr>
  <tr><th>Requested</th><td>{{appointment_date}} at {{appointment_time}}</td></tr>
  <tr><th>Category</th><td>{{appointment_category}}</td></tr>
  <tr><th>Purpose</th><td>{{appointment_purpose}}</td></tr>
</table>

<p class="action"><a href="{{admin_link}}" class="button">Review this request</a></p>
HTML,
                'body_text'   => "New appointment request {{appointment_reference}} from {{visitor_name}} "
                    . "for {{appointment_date}} at {{appointment_time}}.\n\nReview: {{admin_link}}",
            ],

            [
                'slug'        => 'password_reset',
                'name'        => 'Password reset link',
                'channel'     => 'email',
                'subject'     => 'Reset your {{system_name}} password',
                'description' => 'Sent when a staff user asks to reset their password.',
                'variables'   => 'user_name,reset_link,expires_minutes,university_name,office_name,system_name,ip_address',
                'body_html'   => <<<'HTML'
<p>Dear {{user_name}},</p>

<p>We received a request to reset the password for your {{system_name}} account. If this
was you, use the button below. The link expires in {{expires_minutes}} minutes and can be
used once.</p>

<p class="action"><a href="{{reset_link}}" class="button">Choose a new password</a></p>

<p class="caption">Requested from IP address {{ip_address}}. If you did not ask for this,
you can safely ignore this email — your password has not changed. If you receive several
of these messages, please tell the IT Directorate.</p>
HTML,
                'body_text'   => "Dear {{user_name}},\n\nReset your password:\n{{reset_link}}\n\n"
                    . "This link expires in {{expires_minutes}} minutes.\n\nIf you did not request it, ignore this email.",
            ],

            [
                'slug'        => 'two_factor_code',
                'name'        => 'Two-step verification code',
                'channel'     => 'email',
                'subject'     => 'Your sign-in code: {{code}}',
                'description' => 'One-time code sent when two-step verification is required.',
                'variables'   => 'user_name,code,expires_minutes,ip_address,system_name',
                'body_html'   => <<<'HTML'
<p>Dear {{user_name}},</p>

<p>Your one-time sign-in code is:</p>

<p class="centre"><span class="code">{{code}}</span></p>

<p>The code expires in {{expires_minutes}} minutes. Enter it on the verification screen to
finish signing in.</p>

<p class="caption">Sign-in attempted from IP address {{ip_address}}. If this was not you,
change your password immediately and inform the IT Directorate.</p>
HTML,
                'body_text'   => "Dear {{user_name}},\n\nYour sign-in code is {{code}}. It expires in "
                    . "{{expires_minutes}} minutes.",
            ],

            [
                'slug'        => 'daily_brief',
                'name'        => 'Daily schedule brief',
                'channel'     => 'email',
                'subject'     => 'Your schedule for {{brief_date}}',
                'description' => 'Morning summary of the day ahead, sent to the Vice-Chancellor.',
                'variables'   => 'user_name,brief_date,appointment_count,schedule_table,followup_count,office_name',
                'body_html'   => <<<'HTML'
<p>Good morning {{user_name}},</p>

<p>You have <strong>{{appointment_count}}</strong> engagement(s) today and
<strong>{{followup_count}}</strong> follow-up(s) due.</p>

{{schedule_table}}

<p class="caption">Prepared automatically by the {{office_name}} appointment system.</p>
HTML,
                'body_text'   => "Good morning {{user_name}},\n\nYou have {{appointment_count}} engagement(s) "
                    . "today and {{followup_count}} follow-up(s) due.",
            ],

            [
                'slug'        => 'account_invited',
                'name'        => 'New account created',
                'channel'     => 'email',
                'subject'     => 'Your {{system_name}} account is ready',
                'description' => 'Sent when an administrator creates a user account.',
                'variables'   => 'user_name,email,temporary_password,login_link,system_name,office_name,role_name',
                'body_html'   => <<<'HTML'
<p>Dear {{user_name}},</p>

<p>An account has been created for you on the {{system_name}} of the {{office_name}}.</p>

<table class="detail">
  <tr><th>Sign in with</th><td>{{email}}</td></tr>
  <tr><th>Temporary password</th><td><span class="code-inline">{{temporary_password}}</span></td></tr>
  <tr><th>Your role</th><td>{{role_name}}</td></tr>
</table>

<p class="action"><a href="{{login_link}}" class="button">Sign in</a></p>

<p>You will be asked to choose your own password the first time you sign in. Please do not
share this message.</p>
HTML,
                'body_text'   => "Dear {{user_name}},\n\nYour account is ready.\nEmail: {{email}}\n"
                    . "Temporary password: {{temporary_password}}\n\nSign in: {{login_link}}",
            ],
        ];
    }

    private static function smsMessages(): array
    {
        return [
            [
                'slug'        => 'appointment_confirmed',
                'name'        => 'Appointment confirmed (SMS)',
                'channel'     => 'sms',
                'subject'     => null,
                'description' => 'Short confirmation for mobile phones.',
                'variables'   => self::COMMON_VARS,
                'body_html'   => null,
                'body_text'   => '{{office_name}}: Your appointment {{appointment_reference}} is CONFIRMED for '
                    . '{{appointment_date}} at {{appointment_time}}, {{appointment_location}}. Please arrive 10 min early.',
            ],
            [
                'slug'        => 'appointment_reminder',
                'name'        => 'Appointment reminder (SMS)',
                'channel'     => 'sms',
                'subject'     => null,
                'description' => 'Short reminder for mobile phones.',
                'variables'   => self::COMMON_VARS . ',reminder_window',
                'body_html'   => null,
                'body_text'   => 'Reminder: appointment with the Vice-Chancellor {{reminder_window}} — '
                    . '{{appointment_date}} at {{appointment_time}}, {{appointment_location}}. '
                    . 'Ref {{appointment_reference}}.',
            ],
            [
                'slug'        => 'appointment_rescheduled',
                'name'        => 'Appointment rescheduled (SMS)',
                'channel'     => 'sms',
                'subject'     => null,
                'description' => 'Short reschedule notice for mobile phones.',
                'variables'   => self::COMMON_VARS . ',original_date,original_time',
                'body_html'   => null,
                'body_text'   => '{{office_name}}: Appointment {{appointment_reference}} moved from '
                    . '{{original_date}} {{original_time}} to {{appointment_date}} {{appointment_time}}. '
                    . 'Call {{contact_phone}} if unsuitable.',
            ],
            [
                'slug'        => 'appointment_cancelled',
                'name'        => 'Appointment cancelled (SMS)',
                'channel'     => 'sms',
                'subject'     => null,
                'description' => 'Short cancellation notice for mobile phones.',
                'variables'   => self::COMMON_VARS . ',reason',
                'body_html'   => null,
                'body_text'   => '{{office_name}}: Appointment {{appointment_reference}} on {{appointment_date}} '
                    . 'has been cancelled. {{reason}}',
            ],
            [
                'slug'        => 'appointment_confirmed',
                'name'        => 'Appointment confirmed (WhatsApp)',
                'channel'     => 'whatsapp',
                'subject'     => null,
                'description' => 'WhatsApp confirmation. Requires Cloud API credentials.',
                'variables'   => self::COMMON_VARS,
                'body_html'   => null,
                'body_text'   => "*{{office_name}}*\n\nYour appointment is confirmed.\n\n"
                    . "*Ref:* {{appointment_reference}}\n*Date:* {{appointment_date}}\n"
                    . "*Time:* {{appointment_time}}\n*Venue:* {{appointment_location}}\n\n"
                    . 'Please arrive 10 minutes early with photo identification.',
            ],
        ];
    }
}
