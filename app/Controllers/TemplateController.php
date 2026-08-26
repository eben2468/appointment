<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Services\AuditService;
use App\Support\Mailer;

/**
 * Message templates.
 *
 * Administrators edit the wording; the branded shell around it is applied at
 * send time, so nobody can break the layout of an email by editing its text.
 */
final class TemplateController extends Controller
{
    public function index(): void
    {
        $rows = Database::all(
            'SELECT t.*,
                    (SELECT COUNT(*) FROM email_logs e WHERE e.template_slug = t.slug) AS sent_count
             FROM notification_templates t
             ORDER BY t.channel, t.slug'
        );

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(string) $row['channel']][] = $row;
        }

        $this->view('admin/templates/index', [
            'title'   => 'Message templates',
            'grouped' => $grouped,
        ]);
    }

    public function edit(int $id): void
    {
        $template = Database::first('SELECT * FROM notification_templates WHERE id = ?', [$id]);

        if ($template === null) {
            $this->notFound('That template could not be found.');
        }

        $this->view('admin/templates/edit', [
            'title'     => 'Edit: ' . $template['name'],
            'template'  => $template,
            'variables' => $this->variableList($template),
            'recent'    => Database::all(
                'SELECT * FROM email_logs WHERE template_slug = ? ORDER BY created_at DESC LIMIT 5',
                [(string) $template['slug']]
            ),
        ]);
    }

    public function update(int $id): void
    {
        $template = Database::first('SELECT * FROM notification_templates WHERE id = ?', [$id]);

        if ($template === null) {
            $this->notFound('That template could not be found.');
        }

        $isEmail = (string) $template['channel'] === 'email';

        $data = $this->validate(array_filter([
            'name'      => 'required|string|min:3|max:150',
            'subject'   => $isEmail ? 'required|string|min:3|max:250' : 'nullable|string|max:250',
            'body_html' => $isEmail ? 'required|string|max:60000' : 'nullable|string|max:60000',
            'body_text' => 'required|string|min:10|max:20000',
            'is_active' => 'nullable',
        ]), [
            'name'      => 'Template name',
            'subject'   => 'Subject line',
            'body_html' => 'Message body',
            'body_text' => 'Plain-text version',
        ]);

        Database::update('notification_templates', [
            'name'       => $data['name'],
            'subject'    => $data['subject'] ?? null,
            'body_html'  => $isEmail ? ($data['body_html'] ?? null) : null,
            'body_text'  => $data['body_text'],
            'is_active'  => !empty($data['is_active']) ? 1 : 0,
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        AuditService::log(
            'update',
            'Templates',
            sprintf('Edited the %s template "%s".', $template['channel'], $data['name']),
            'template',
            $id,
            ['subject' => $template['subject'], 'is_active' => $template['is_active']],
            ['subject' => $data['subject'] ?? null, 'is_active' => !empty($data['is_active']) ? 1 : 0]
        );

        $this->redirect('/admin/templates/' . $id, 'Template saved.');
    }

    /** Render the template with sample values, exactly as a recipient would see it. */
    public function preview(int $id): void
    {
        $template = Database::first('SELECT * FROM notification_templates WHERE id = ?', [$id]);

        if ($template === null) {
            $this->notFound('That template could not be found.');
        }

        $sample = $this->sampleVariables();

        if ((string) $template['channel'] !== 'email') {
            $text = Mailer::substitute((string) $template['body_text'], $sample, false);

            Response::html(
                '<!doctype html><meta charset="utf-8"><title>Preview</title>'
                . '<body style="font:15px/1.6 system-ui;padding:2rem;background:#f5f7f9">'
                . '<div style="max-width:420px;margin:auto;background:#fff;border:1px solid #e3e8ef;'
                . 'border-radius:12px;padding:1.2rem;white-space:pre-wrap">'
                . htmlspecialchars($text, ENT_QUOTES)
                . '</div>'
                . '<p style="max-width:420px;margin:1rem auto;color:#7c8798;font-size:.85rem">'
                . 'Sample ' . htmlspecialchars((string) $template['channel'], ENT_QUOTES) . ' message. '
                . strlen($text) . ' characters — messages over 160 characters are billed as several parts.</p>'
                . '</body>'
            );

            return;
        }

        $subject = Mailer::substitute((string) $template['subject'], $sample, false);
        $inner   = Mailer::substitute((string) $template['body_html'], $sample, true);

        Response::html(Mailer::wrap($subject, $inner));
    }

    /** @return array<int, array{name:string, description:string}> */
    private function variableList(array $template): array
    {
        $declared = array_filter(array_map('trim', explode(',', (string) ($template['variables'] ?? ''))));

        $descriptions = [
            'visitor_name'          => 'The visitor’s full name',
            'visitor_email'         => 'Their email address',
            'visitor_phone'         => 'Their telephone number',
            'visitor_organization'  => 'Their organisation, prefixed with a dash if present',
            'appointment_reference' => 'The reference, for example APT-2026-000123',
            'appointment_date'      => 'The date, written out in full',
            'appointment_time'      => 'The start time',
            'appointment_end_time'  => 'The finish time',
            'appointment_duration'  => 'How long the meeting is, in words',
            'appointment_location'  => 'The venue, or the meeting link for an online meeting',
            'appointment_purpose'   => 'What the meeting is about',
            'appointment_category'  => 'The category chosen on the request',
            'appointment_mode'      => 'In person, online or telephone',
            'appointment_status'    => 'The current status',
            'tracking_link'         => 'The visitor’s private link for checking and changing the appointment',
            'admin_link'            => 'The internal link to the appointment (office notices only)',
            'qr_image'              => 'The QR code image for reception',
            'reason'                => 'The reason given for declining, cancelling or moving',
            'message'               => 'Any extra message typed by the Secretary',
            'original_date'         => 'The date before it was moved',
            'original_time'         => 'The time before it was moved',
            'reminder_window'       => 'How far away the appointment is, for example “tomorrow”',
            'university_name'       => 'Valley View University, from Settings',
            'office_name'           => 'Office of the Vice-Chancellor, from Settings',
            'contact_email'         => 'The office email address',
            'contact_phone'         => 'The office telephone number',
            'user_name'             => 'The staff member’s first name',
            'reset_link'            => 'The password reset link',
            'code'                  => 'The one-time verification code',
            'expires_minutes'       => 'How long the link or code lasts',
            'ip_address'            => 'Where the request came from',
            'temporary_password'    => 'The temporary password for a new account',
            'login_link'            => 'The sign-in page',
            'role_name'             => 'The role given to a new account',
            'followup_task'         => 'The follow-up task',
            'followup_due'          => 'When the follow-up is due',
            'cancelled_by'          => 'Who cancelled it',
            'approved_by'           => 'Who approved it',
            'brief_date'            => 'The date of the daily brief',
            'appointment_count'     => 'How many engagements that day',
            'followup_count'        => 'How many follow-ups are due',
            'schedule_table'        => 'The day’s schedule, as a table',
            'system_name'           => 'The system name from Settings',
        ];

        $out = [];

        foreach ($declared as $name) {
            $out[] = [
                'name'        => $name,
                'description' => $descriptions[$name] ?? 'Supplied by the system when this message is sent.',
            ];
        }

        return $out;
    }

    /** Believable sample values, so a preview looks like a real message. */
    private function sampleVariables(): array
    {
        $date = Dates::addDays(Dates::today(), 5);

        return array_merge(Mailer::globalVariables(), [
            'visitor_name'          => 'Dr John Mensah',
            'visitor_email'         => 'j.mensah@example.edu.gh',
            'visitor_phone'         => '+233 24 550 1101',
            'visitor_organization'  => ' — XYZ University, Kumasi',
            'appointment_reference' => 'APT-' . Dates::now()->format('Y') . '-000123',
            'appointment_date'      => Dates::humanDate($date),
            'appointment_time'      => Dates::humanTime('10:00:00'),
            'appointment_end_time'  => Dates::humanTime('10:45:00'),
            'appointment_duration'  => '45 min',
            'appointment_location'  => 'VC Boardroom, Administration Block, 2nd Floor',
            'appointment_purpose'   => 'Memorandum of understanding on staff exchange',
            'appointment_category'  => 'Academic Matters',
            'appointment_mode'      => 'In person',
            'appointment_status'    => 'Confirmed',
            'tracking_link'         => \App\Core\Url::absolute('/appointment/status'),
            'admin_link'            => \App\Core\Url::absolute('/appointments'),
            'qr_image'              => '<span style="display:inline-block;width:132px;height:132px;border:1px dashed '
                . '#c9d3e0;line-height:132px;text-align:center;color:#7c8798;font-size:12px">QR code</span>',
            'reason'                => 'The Vice-Chancellor has been called to an urgent Council matter.',
            'message'               => 'Please report to the reception desk in the Administration Block.',
            'original_date'         => Dates::humanDate(Dates::addDays($date, -2)),
            'original_time'         => Dates::humanTime('14:00:00'),
            'reminder_window'       => 'tomorrow',
            'user_name'             => 'Ama',
            'reset_link'            => \App\Core\Url::absolute('/reset-password/sample/token'),
            'code'                  => 'K7P2M9',
            'expires_minutes'       => '45',
            'ip_address'            => '196.61.32.14',
            'temporary_password'    => 'Valley-K7P2-48',
            'login_link'            => \App\Core\Url::absolute('/login'),
            'role_name'             => 'Secretary to the Vice-Chancellor',
            'followup_task'         => 'Send the revised memorandum to the Registrar',
            'followup_due'          => Dates::humanDate(Dates::addDays(Dates::today(), 7)),
            'cancelled_by'          => 'the Office of the Vice-Chancellor',
            'approved_by'           => 'Ama Boateng',
            'brief_date'            => Dates::humanDate(Dates::today()),
            'appointment_count'     => '4',
            'followup_count'        => '2',
            'schedule_table'        => '<table class="detail">'
                . '<tr><th>09:30</th><td>Dr John Mensah — staff exchange memorandum</td></tr>'
                . '<tr><th>11:00</th><td>SRC President — hostel accommodation</td></tr>'
                . '<tr><th>14:30</th><td>Asia-Pacific Education Foundation — scholarships</td></tr>'
                . '</table>',
        ]);
    }
}
