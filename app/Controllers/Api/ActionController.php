<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Dates;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\FollowUpService;
use App\Services\NotificationService;
use App\Services\ReminderService;

/**
 * State-changing JSON endpoints for the workflow buttons.
 *
 * Each one is a thin wrapper: check that this user may act on this record, hand
 * over to the service (which owns the rules, the audit entry and the
 * notifications), and return the service's own message so the toast tells the
 * user exactly what happened.
 */
final class ActionController extends Controller
{
    /** Load an appointment or fail with a JSON 404. */
    private function appointment(int $id): array
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->fail('That appointment could not be found. It may have been deleted.', 404);
            exit;
        }

        // A confidential appointment can only be acted on by someone entitled to see it.
        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $this->fail('This is a confidential appointment. You do not have permission to act on it.', 403);
            exit;
        }

        return $appointment;
    }

    private function reason(int $minimum = 3, string $field = 'reason'): ?string
    {
        $reason = trim((string) $this->request->input($field, ''));

        return mb_strlen($reason) >= $minimum ? $reason : null;
    }

    // ------------------------------------------------------------- decisions

    public function approve(int $id): void
    {
        $this->appointment($id);

        $options = [];

        foreach (['appointment_date', 'start_time', 'duration_minutes', 'room_id', 'location_text', 'virtual_link', 'meeting_mode', 'message'] as $key) {
            if ($this->request->has($key)) {
                $options[$key] = $this->request->input($key);
            }
        }

        $result = AppointmentService::approve($id, $options);

        $result['ok']
            ? $this->ok($result['message'])
            : $this->fail($result['message']);
    }

    public function decline(int $id): void
    {
        $this->appointment($id);

        $reason = $this->reason(5);

        if ($reason === null) {
            $this->fail('Please give a reason — it is sent to the requester and recorded in the activity log.');

            return;
        }

        $result = AppointmentService::decline($id, $reason);

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function requestInformation(int $id): void
    {
        $this->appointment($id);

        $message = trim((string) $this->request->input('message', $this->request->input('reason', '')));

        if (mb_strlen($message) < 10) {
            $this->fail('Please say what further information is needed — this wording is emailed to the requester.');

            return;
        }

        $result = AppointmentService::requestInformation($id, $message);

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function suggestAlternative(int $id): void
    {
        $appointment = $this->appointment($id);

        $data = $this->validate([
            'appointment_date' => 'required|date',
            'start_time'       => 'required|time',
            'duration_minutes' => 'nullable|integer|between:10,480',
            'message'          => 'nullable|string|max:800',
        ], [
            'appointment_date' => 'Proposed date',
            'start_time'       => 'Proposed time',
        ]);

        $result = AppointmentService::suggestAlternative(
            $id,
            $data['appointment_date'],
            $data['start_time'],
            isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            (string) ($data['message'] ?? 'The Vice-Chancellor is not available at the time you asked for.')
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    // ---------------------------------------------------------- rescheduling

    public function reschedule(int $id): void
    {
        $this->appointment($id);

        $data = $this->validate([
            'appointment_date' => 'required|date',
            'start_time'       => 'required|time',
            'duration_minutes' => 'nullable|integer|between:10,480',
            'room_id'          => 'nullable|integer',
            'reason'           => 'required|string|min:3|max:400',
            'message'          => 'nullable|string|max:800',
        ], [
            'appointment_date' => 'New date',
            'start_time'       => 'New time',
            'reason'           => 'Reason for the change',
        ]);

        $result = AppointmentService::reschedule(
            $id,
            $data['appointment_date'],
            $data['start_time'],
            isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            $data['reason'],
            $data['message'] ?? null,
            !empty($data['room_id']) ? (int) $data['room_id'] : null,
            !$this->request->boolean('silent')
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function cancel(int $id): void
    {
        $this->appointment($id);

        $reason = $this->reason(3);

        if ($reason === null) {
            $this->fail('Please give a reason for the cancellation.');

            return;
        }

        $result = AppointmentService::cancel($id, $reason, false, !$this->request->boolean('silent'));

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    // ------------------------------------------------------------- outcomes

    public function complete(int $id): void
    {
        $this->appointment($id);

        $result = AppointmentService::complete(
            $id,
            (string) $this->request->input('outcome', 'completed'),
            (string) $this->request->input('note', '') !== '' ? (string) $this->request->input('note') : null
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function noShow(int $id): void
    {
        $this->appointment($id);

        $note = trim((string) $this->request->input('reason', $this->request->input('note', '')));

        $result = AppointmentService::markNoShow($id, $note !== '' ? $note : null);

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    // ------------------------------------------------------------- check-in

    public function checkIn(int $id): void
    {
        $this->appointment($id);

        $result = AppointmentService::checkIn(
            $id,
            $this->request->integer('party_size', 0) ?: null,
            (string) $this->request->input('note', '') !== '' ? (string) $this->request->input('note') : null,
            (string) $this->request->input('badge_no', '') !== '' ? (string) $this->request->input('badge_no') : null
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function checkOut(int $id): void
    {
        $this->appointment($id);

        $result = AppointmentService::checkOut(
            $id,
            (string) $this->request->input('note', '') !== '' ? (string) $this->request->input('note') : null
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    // ----------------------------------------------------------------- notes

    public function addNote(int $id): void
    {
        $this->appointment($id);

        $data = $this->validate([
            'note'      => 'required|string|min:3|max:5000',
            'note_type' => 'nullable|in:general,briefing,outcome,internal',
        ], ['note' => 'Note']);

        AppointmentService::addNote(
            $id,
            $data['note'],
            (string) ($data['note_type'] ?? 'general'),
            !$this->request->boolean('share_with_visitor')
        );

        $this->ok('Note saved.');
    }

    // -------------------------------------------------------------- messages

    public function sendMessage(int $id): void
    {
        $appointment = $this->appointment($id);

        $data = $this->validate([
            'subject' => 'required|string|min:3|max:180',
            'body'    => 'required|string|min:10|max:5000',
            'channel' => 'nullable|in:email,sms,both',
        ], [
            'subject' => 'Subject',
            'body'    => 'Message',
        ]);

        $channel = (string) ($data['channel'] ?? 'email');
        $sent    = [];
        $failed  = [];

        if (in_array($channel, ['email', 'both'], true)) {
            $email = (string) ($appointment['visitor_email'] ?? '');

            if ($email === '') {
                $failed[] = 'no email address on file';
            } else {
                $inner = '<p>Dear ' . htmlspecialchars((string) $appointment['visitor_name'], ENT_QUOTES) . ',</p>'
                    . '<p>' . nl2br(htmlspecialchars($data['body'], ENT_QUOTES)) . '</p>'
                    . '<table class="detail"><tr><th>Your reference</th><td>'
                    . htmlspecialchars((string) $appointment['reference'], ENT_QUOTES) . '</td></tr>'
                    . '<tr><th>Appointment</th><td>' . htmlspecialchars(Dates::humanDate((string) $appointment['appointment_date']), ENT_QUOTES)
                    . ' at ' . htmlspecialchars(Dates::humanTime((string) $appointment['start_time']), ENT_QUOTES) . '</td></tr></table>'
                    . '<p class="action"><a class="button" href="' . htmlspecialchars(NotificationService::trackingUrl($appointment), ENT_QUOTES)
                    . '">View this appointment</a></p>'
                    . '<p>Yours sincerely,<br>' . htmlspecialchars(Auth::name(), ENT_QUOTES)
                    . '<br>' . htmlspecialchars(\App\Core\Settings::officeName(), ENT_QUOTES) . '</p>';

                $result = \App\Support\Mailer::send(
                    $email,
                    (string) $appointment['visitor_name'],
                    $data['subject'],
                    \App\Support\Mailer::wrap($data['subject'], $inner),
                    $data['body'],
                    'manual',
                    $id
                );

                $result['ok'] ? $sent[] = 'email' : $failed[] = $result['message'];
            }
        }

        if (in_array($channel, ['sms', 'both'], true)) {
            $phone = (string) ($appointment['visitor_phone'] ?? '');

            if ($phone === '') {
                $failed[] = 'no telephone number on file';
            } else {
                $result = NotificationService::sendCustomSms(
                    $phone,
                    \App\Core\Settings::officeName() . ': ' . $data['body'] . ' (Ref ' . $appointment['reference'] . ')',
                    $id
                );

                $result['ok'] ? $sent[] = 'SMS' : $failed[] = $result['message'];
            }
        }

        AppointmentService::addNote(
            $id,
            "Message sent to the visitor.\n\nSubject: " . $data['subject'] . "\n\n" . $data['body'],
            'internal',
            true
        );

        \App\Services\AuditService::log(
            'send_message',
            'Notifications',
            sprintf('Sent a message to the visitor for %s ("%s").', $appointment['reference'], $data['subject']),
            'appointment',
            $id
        );

        if ($sent === []) {
            $this->fail('The message could not be sent: ' . implode('; ', $failed));

            return;
        }

        $this->ok(
            'Message sent by ' . implode(' and ', $sent) . '.'
            . ($failed !== [] ? ' Note: ' . implode('; ', $failed) . '.' : '')
        );
    }

    public function sendReminder(int $id): void
    {
        $this->appointment($id);

        $result = ReminderService::sendNow($id);

        $result['ok']
            ? $this->ok('Reminder sent to the visitor.')
            : $this->fail($result['message']);
    }

    // ------------------------------------------------------------ follow-ups

    public function addFollowUp(int $id): void
    {
        $appointment = $this->appointment($id);

        $data = $this->validate([
            'task'        => 'required|string|min:4|max:250',
            'description' => 'nullable|string|max:4000',
            'assigned_to' => 'nullable|integer|exists:users,id',
            'due_date'    => 'required|date',
            'priority'    => 'nullable|in:low,normal,high,urgent',
        ], [
            'task'     => 'Task',
            'due_date' => 'Due date',
        ]);

        $result = FollowUpService::create([
            'appointment_id' => $id,
            'visitor_id'     => $appointment['visitor_id'],
            'task'           => $data['task'],
            'description'    => $data['description'] ?? null,
            'assigned_to'    => $data['assigned_to'] ?? null,
            'due_date'       => $data['due_date'],
            'priority'       => $data['priority'] ?? 'normal',
        ]);

        $this->ok($result['message']);
    }

    public function followUpStatus(int $id): void
    {
        $status = (string) $this->request->input('status', '');

        $result = FollowUpService::setStatus(
            $id,
            $status,
            (string) $this->request->input('note', '') !== '' ? (string) $this->request->input('note') : null
        );

        $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);
    }

    public function deleteFollowUp(int $id): void
    {
        $result = FollowUpService::delete($id);

        $result['ok']
            ? $this->ok($result['message'], ['redirect' => Url::to('/follow-ups')])
            : $this->fail($result['message']);
    }

    // ------------------------------------------------------------- deletion

    public function deleteAppointment(int $id): void
    {
        $this->appointment($id);

        $result = AppointmentService::delete($id);

        $result['ok']
            ? $this->ok($result['message'], ['redirect' => Url::to('/appointments')])
            : $this->fail($result['message']);
    }

    // --------------------------------------------------------- notifications

    public function readNotification(int $id): void
    {
        $userId = Auth::id();

        if ($userId === null) {
            $this->fail('Please sign in again.', 401);

            return;
        }

        NotificationService::markRead($id, $userId);
        $this->ok('Marked as read.');
    }

    public function readAllNotifications(): void
    {
        $userId = Auth::id();

        if ($userId === null) {
            $this->fail('Please sign in again.', 401);

            return;
        }

        $count = NotificationService::markAllRead($userId);

        $this->ok($count === 0 ? 'Nothing was unread.' : $count . ' notification(s) marked as read.');
    }
}
