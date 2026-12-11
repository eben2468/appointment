<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\AvailabilityService;
use App\Services\NotificationService;
use App\Services\VisitorMessageService;
use App\Services\VisitorService;
use App\Services\WaitingListService;
use App\Support\Mailer;
use App\Support\QrCode;
use App\Support\Uploads;

/**
 * The public appointment portal.
 *
 * Notes on privacy, which shape several decisions here:
 *   • A visitor is identified by a 40-character token in the tracking link, never
 *     by a guessable id. The status form additionally requires the email or
 *     telephone that was used on the request.
 *   • The form does not pre-fill from an email address, even though the system can
 *     recognise returning visitors — that would let anyone type an address and
 *     read back someone's details. The link to the existing visitor record is made
 *     server-side instead.
 *   • Availability is exposed only as "available" or "unavailable".
 */
final class PortalController extends Controller
{
    public function index(): void
    {
        $this->view('portal/index', [
            'title'      => 'Request an appointment',
            'portalOpen' => Settings::bool('public_portal_open', true),
            'window'     => AvailabilityService::publicDateWindow(),
            'categories' => $this->activeCategories(),
            'images'     => Settings::portalImageUrls(),
            'heroScrim'  => Settings::portalHeroOverlay(),
        ], 'public');
    }

    public function requestForm(): void
    {
        if (!Settings::bool('public_portal_open', true)) {
            $this->view('portal/closed', [
                'title'  => 'Requests are closed',
                'notice' => (string) Settings::get('portal_closed_notice', ''),
            ], 'public');

            return;
        }

        $window = AvailabilityService::publicDateWindow();

        $this->view('portal/request', [
            'title'       => 'Request an appointment',
            'narrow'      => true,
            'categories'  => $this->activeCategories(),
            'window'      => $window,
            'maxVisitors' => Settings::int('max_visitors_per_appointment', 15),
            'maxUploadMb' => \App\Core\Env::int('UPLOAD_MAX_MB', 8),
            'allowedExt'  => Uploads::allowedExtensions(),
            'waitingList' => Settings::bool('waiting_list_enabled', true),
            'prefill'     => [
                'date' => (string) $this->request->query('date', ''),
                'time' => (string) $this->request->query('time', ''),
            ],
        ], 'public');
    }

    public function submit(): void
    {
        if (!Settings::bool('public_portal_open', true)) {
            $this->back(null, 'The office is not accepting new requests at the moment.', '/appointment');

            return;
        }

        $maxVisitors = Settings::int('max_visitors_per_appointment', 15);

        $data = $this->validate([
            'full_name'          => 'required|string|min:3|max:150',
            'email'              => 'required|email|max:190',
            'phone'              => 'required|phone|max:40',
            'organization'       => 'nullable|string|max:180',
            'position'           => 'nullable|string|max:150',
            'country'            => 'nullable|string|max:80',
            'address'            => 'nullable|string|max:250',
            'category_id'        => 'required|integer|exists:appointment_categories,id',
            'purpose'            => 'required|string|min:6|max:200',
            'description'        => 'required|string|min:20|max:4000',
            'appointment_date'   => 'required|date',
            'start_time'         => 'required|time',
            'alternative_date'   => 'nullable|date',
            'alternative_time'   => 'nullable|time',
            'duration_minutes'   => 'required|integer|between:15,240',
            'number_of_visitors' => 'required|integer|between:1,' . $maxVisitors,
            'meeting_mode'       => 'required|in:physical,virtual,telephone',
            'notes'              => 'nullable|string|max:2000',
            'consent'            => 'required',
        ], [
            'full_name'          => 'Full name',
            'category_id'        => 'Appointment category',
            'appointment_date'   => 'Preferred date',
            'start_time'         => 'Preferred time',
            'number_of_visitors' => 'Number of visitors',
            'consent'            => 'Confirmation',
        ]);

        // Re-check availability server-side. The picker only *suggests* times.
        $check = AvailabilityService::check(
            $data['appointment_date'],
            $data['start_time'],
            (int) $data['duration_minutes']
        );

        if (!$check['ok']) {
            Session::flashInput($this->request->all(), ['appointment_date' => $check['reason']]);
            $this->back(null, $check['reason'] . ' Please choose another time.', '/appointment/request');

            return;
        }

        $category = Database::first(
            'SELECT * FROM appointment_categories WHERE id = ? AND is_active = 1',
            [(int) $data['category_id']]
        );

        if ($category === null) {
            $this->back(null, 'That appointment category is no longer available.', '/appointment/request');

            return;
        }

        // Recognise a returning visitor, or create a new record.
        $resolved = VisitorService::resolve([
            'full_name'    => $data['full_name'],
            'email'        => $data['email'],
            'phone'        => $data['phone'],
            'organization' => $data['organization'] ?? null,
            'position'     => $data['position'] ?? null,
            'country'      => $data['country'] ?? 'Ghana',
            'address'      => $data['address'] ?? null,
            'visitor_type' => 'public',
        ]);

        $visitor = $resolved['visitor'];

        if ((int) ($visitor['is_blacklisted'] ?? 0) === 1) {
            // Recorded, but not told to the requester in those terms.
            AuditService::system(
                'blocked_request',
                'Appointments',
                sprintf('A request from a blocked visitor (%s) was refused.', $visitor['full_name'])
            );

            $this->back(
                null,
                'This request could not be submitted online. Please contact the Office of the Vice-Chancellor directly on '
                . Settings::get('contact_phone', 'the office number') . '.',
                '/appointment/request'
            );

            return;
        }

        $result = AppointmentService::create([
            'visitor_id'         => (int) $visitor['id'],
            'category_id'        => (int) $category['id'],
            'title'              => 'Meeting with ' . $visitor['full_name'],
            'purpose'            => $data['purpose'],
            'description'        => $data['description'] . (empty($data['notes']) ? '' : "\n\nAdditional notes: " . $data['notes']),
            'appointment_date'   => $data['appointment_date'],
            'start_time'         => $data['start_time'],
            'duration_minutes'   => (int) $data['duration_minutes'],
            'meeting_mode'       => $data['meeting_mode'],
            'number_of_visitors' => (int) $data['number_of_visitors'],
            'status'             => 'pending',
            'source'             => 'public',
            'is_private'         => (int) $category['is_confidential'] === 1 ? 1 : 0,
            'preferred_date'     => $data['appointment_date'],
            'preferred_time'     => $data['start_time'],
            'alternative_date'   => $data['alternative_date'] ?? null,
            'alternative_time'   => $data['alternative_time'] ?? null,
            'history_reason'     => 'Submitted through the public portal',
        ]);

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/appointment/request');

            return;
        }

        $appointmentId = (int) $result['appointment_id'];

        // Supporting document, if one was attached.
        $file = $this->request->file('document');

        if ($file !== null) {
            $upload = Uploads::storeAttachment($file, $appointmentId, (int) $visitor['id'], null, true);

            if (!$upload['ok']) {
                Session::flashInfo('Your request was received, but the attachment was not accepted: ' . $upload['message']);
            }
        }

        $appointment = AppointmentService::find($appointmentId);

        if ($appointment !== null) {
            // Acknowledge to the requester.
            NotificationService::sendToVisitor('appointment_received', $appointment);

            // Tell the office.
            if (Settings::bool('notify_office_new_request', true)) {
                NotificationService::notifyOffice(
                    'new_request',
                    'New appointment request',
                    sprintf(
                        '%s%s — %s on %s at %s',
                        $visitor['full_name'],
                        ($visitor['organization'] ?? '') !== '' ? ' (' . $visitor['organization'] . ')' : '',
                        $data['purpose'],
                        Dates::shortDate($data['appointment_date']),
                        Dates::humanTime($data['start_time'])
                    ),
                    '/appointments/' . $appointmentId,
                    'inbox',
                    'info',
                    $appointmentId
                );

                foreach (NotificationService::officeUserIds() as $userId) {
                    $officer = Database::first('SELECT email, first_name, last_name, notify_email FROM users WHERE id = ?', [$userId]);

                    if ($officer === null || (int) $officer['notify_email'] !== 1) {
                        continue;
                    }

                    Mailer::sendTemplate(
                        'office_new_request',
                        (string) $officer['email'],
                        trim($officer['first_name'] . ' ' . $officer['last_name']),
                        NotificationService::appointmentVariables($appointment),
                        $appointmentId
                    );
                }
            }

            AuditService::system(
                'create',
                'Appointments',
                sprintf(
                    'Appointment request %s received from %s for %s at %s.',
                    $result['reference'],
                    $visitor['full_name'],
                    Dates::humanDate($data['appointment_date']),
                    Dates::humanTime($data['start_time'])
                )
            );

            $this->redirect('/appointment/submitted/' . $appointment['public_token']);

            return;
        }

        $this->redirect('/appointment', 'Your request has been received.');
    }

    public function confirmation(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That confirmation link is not valid.');
        }

        $this->view('portal/confirmation', [
            'title'       => 'Request received',
            'narrow'      => true,
            'appointment' => $appointment,
            'qrSvg'       => $this->qrSvg($appointment),
        ], 'public');
    }

    // -------------------------------------------------------- status look-up

    public function statusForm(): void
    {
        $this->view('portal/status', [
            'title'  => 'Check an appointment',
            'narrow' => true,
        ], 'public');
    }

    public function statusLookup(): void
    {
        $data = $this->validate([
            'reference' => 'required|string|max:30',
            'contact'   => 'required|string|max:190',
        ], [
            'reference' => 'Appointment reference',
            'contact'   => 'Email address or telephone number',
        ]);

        $appointment = AppointmentService::findByReference($data['reference']);

        $contact = trim($data['contact']);
        $digits  = Str::normalisePhone($contact);

        // The reference alone is not enough: the contact detail must match too.
        $matches = false;

        if ($appointment !== null) {
            $emailMatch = Str::emailsMatch($appointment['visitor_email'], $contact);

            $phoneMatch = $digits !== ''
                && strlen($digits) >= 6
                && str_ends_with(Str::normalisePhone((string) $appointment['visitor_phone']), substr($digits, -6));

            $matches = $emailMatch || $phoneMatch;
        }

        if (!$matches) {
            Session::flashInput(['reference' => $data['reference']]);
            $this->back(
                null,
                'We could not match those details. Please check the reference and the email address or telephone '
                . 'number you used when making the request.',
                '/appointment/status'
            );

            return;
        }

        $this->redirect('/appointment/track/' . $appointment['public_token']);
    }

    public function track(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That appointment link is not valid.');
        }

        $now = Dates::now();

        $cancelDeadlineHours    = Settings::int('cancellation_notice_hours', 12);
        $rescheduleNoticeHours  = Settings::int('reschedule_notice_hours', 24);

        $startsAt = new \DateTimeImmutable(
            $appointment['appointment_date'] . ' ' . $appointment['start_time'],
            Dates::timezone()
        );

        $hoursAway = ($startsAt->getTimestamp() - $now->getTimestamp()) / 3600;

        $canCancel = Settings::bool('allow_visitor_cancel', true)
            && in_array($appointment['status'], ['pending', 'info_requested', 'confirmed', 'rescheduled'], true)
            && $hoursAway >= $cancelDeadlineHours;

        $canReschedule = Settings::bool('allow_visitor_reschedule', true)
            && in_array($appointment['status'], ['confirmed', 'rescheduled'], true)
            && $hoursAway >= $rescheduleNoticeHours;

        $this->view('portal/track', [
            'title'                => 'Appointment ' . $appointment['reference'],
            'narrow'               => true,
            'appointment'          => $appointment,
            'timeline'             => $this->publicTimeline($appointment),
            'canCancel'            => $canCancel,
            'canReschedule'        => $canReschedule,
            'cancelDeadlineHours'  => $cancelDeadlineHours,
            'rescheduleNoticeHours'=> $rescheduleNoticeHours,
            'hoursAway'            => $hoursAway,
            'messages'             => VisitorMessageService::forAppointment((int) $appointment['id']),
            'canMessage'           => VisitorMessageService::available()
                && !in_array($appointment['status'], ['cancelled', 'completed', 'no_show'], true),
            'awaitingAnswer'       => $appointment['status'] === 'rescheduled'
                && $appointment['original_date'] !== null
                && !VisitorMessageService::hasAcceptedCurrentTime($appointment),
            'qrSvg'                => in_array($appointment['status'], ['confirmed', 'rescheduled', 'checked_in'], true)
                ? $this->qrSvg($appointment)
                : null,
        ], 'public');
    }

    public function cancel(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That appointment link is not valid.');
        }

        if (!Settings::bool('allow_visitor_cancel', true)) {
            $this->back(null, 'Appointments can no longer be cancelled online. Please telephone the office.', '/appointment/track/' . $token);

            return;
        }

        $data = $this->validate([
            'reason' => 'required|string|min:5|max:400',
        ], ['reason' => 'Reason for cancelling']);

        $deadline = Settings::int('cancellation_notice_hours', 12);

        $startsAt = new \DateTimeImmutable(
            $appointment['appointment_date'] . ' ' . $appointment['start_time'],
            Dates::timezone()
        );

        if (($startsAt->getTimestamp() - Dates::now()->getTimestamp()) / 3600 < $deadline) {
            $this->back(
                null,
                sprintf('Online cancellation closes %d hours before the appointment. Please telephone the office on %s.',
                    $deadline, Settings::get('contact_phone', 'the office number')),
                '/appointment/track/' . $token
            );

            return;
        }

        $result = AppointmentService::cancel(
            (int) $appointment['id'],
            'Cancelled by the visitor: ' . $data['reason'],
            true
        );

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/appointment/track/' . $token);

            return;
        }

        $this->redirect(
            '/appointment/track/' . $token,
            'Your appointment has been cancelled and the office has been informed. Thank you for letting us know.'
        );
    }

    public function requestReschedule(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That appointment link is not valid.');
        }

        $data = $this->validate([
            'preferred_date' => 'required|date|date_after_or_equal:today',
            'preferred_time' => 'required|time',
            'reason'         => 'required|string|min:5|max:400',
        ], [
            'preferred_date' => 'Preferred new date',
            'preferred_time' => 'Preferred new time',
        ]);

        // The visitor asks; the office decides. Nothing moves automatically.
        AppointmentService::addNote(
            (int) $appointment['id'],
            sprintf(
                "The visitor has asked to move this appointment to %s at %s.\n\nTheir reason: %s",
                Dates::humanDate($data['preferred_date']),
                Dates::humanTime($data['preferred_time']),
                $data['reason']
            ),
            'general',
            false
        );

        Database::update('appointments', [
            'alternative_date' => $data['preferred_date'],
            'alternative_time' => Dates::normaliseTime($data['preferred_time']),
            'updated_at'       => Dates::utcStamp(),
        ], 'id = :id', ['id' => (int) $appointment['id']]);

        NotificationService::notifyOffice(
            'reschedule_request',
            'A visitor has asked to move an appointment',
            sprintf(
                '%s would prefer %s at %s instead of %s. (%s)',
                $appointment['visitor_name'] ?? 'A visitor',
                Dates::shortDate($data['preferred_date']),
                Dates::humanTime($data['preferred_time']),
                Dates::shortDate((string) $appointment['appointment_date']),
                $appointment['reference']
            ),
            '/appointments/' . (int) $appointment['id'],
            'calendar-clock',
            'warning',
            (int) $appointment['id']
        );

        AuditService::system(
            'reschedule_request',
            'Appointments',
            sprintf('The visitor for %s requested a new time of %s at %s.',
                $appointment['reference'],
                Dates::humanDate($data['preferred_date']),
                Dates::humanTime($data['preferred_time'])
            )
        );

        $this->redirect(
            '/appointment/track/' . $token,
            'Your request has been sent to the office. They will confirm a new time with you shortly — '
            . 'the existing appointment stands until then.'
        );
    }

    /**
     * A message from the visitor to the office — including a one-click
     * "yes, the suggested time suits me" — kept on the appointment and copied
     * to every secretary and administrator.
     */
    public function message(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That appointment link is not valid.');
        }

        if (!VisitorMessageService::available()
            || in_array($appointment['status'], ['cancelled', 'completed', 'no_show'], true)) {
            $this->redirect('/appointment/track/' . $token, null, 'Messages can no longer be sent for this appointment. Please telephone the office.');

            return;
        }

        $data = $this->validate([
            'kind'    => 'required|in:message,accepted,declined',
            'message' => 'nullable|string|max:2000',
        ], [
            'message' => 'Your message',
        ]);

        $kind = (string) $data['kind'];
        $body = trim((string) ($data['message'] ?? ''));
        $when = Dates::humanDate((string) $appointment['appointment_date']) . ' at '
            . Dates::humanTime((string) $appointment['start_time']);

        if ($kind === 'accepted') {
            $body = 'I accept the suggested time of ' . $when . '.' . ($body !== '' ? "\n\n" . $body : '');
        } elseif ($kind === 'declined') {
            if (mb_strlen($body) < 5) {
                $this->redirect('/appointment/track/' . $token, null, 'Please tell the office briefly why the suggested time does not suit you, or suggest another.');

                return;
            }
            $body = 'The suggested time of ' . $when . " does not suit me.\n\n" . $body;
        } elseif (mb_strlen($body) < 2) {
            $this->redirect('/appointment/track/' . $token, null, 'Please write a message before sending.');

            return;
        }

        VisitorMessageService::fromVisitor($appointment, $kind, $body, $this->request->ip());

        $this->redirect(
            '/appointment/track/' . $token . '#messages',
            $kind === 'accepted'
                ? 'Thank you — the office has been told that the new time suits you.'
                : 'Your message has been sent to the office. Any reply will appear on this page and by email.'
        );
    }
    // ---------------------------------------------------------- waiting list

    public function joinWaitingList(): void
    {
        if (!Settings::bool('waiting_list_enabled', true)) {
            $this->back(null, 'The waiting list is closed at the moment.', '/appointment/request');

            return;
        }

        $data = $this->validate([
            'full_name'      => 'required|string|min:3|max:150',
            'email'          => 'required|email|max:190',
            'phone'          => 'required|phone|max:40',
            'organization'   => 'nullable|string|max:180',
            'category_id'    => 'nullable|integer|exists:appointment_categories,id',
            'preferred_date' => 'required|date|date_after_or_equal:today',
            'earliest_time'  => 'nullable|time',
            'latest_time'    => 'nullable|time',
            'purpose'        => 'required|string|min:6|max:200',
            'notes'          => 'nullable|string|max:1000',
        ], [
            'preferred_date' => 'Preferred date',
            'purpose'        => 'Purpose',
        ]);

        $resolved = VisitorService::resolve([
            'full_name'    => $data['full_name'],
            'email'        => $data['email'],
            'phone'        => $data['phone'],
            'organization' => $data['organization'] ?? null,
            'visitor_type' => 'public',
        ]);

        $result = WaitingListService::join((int) $resolved['visitor']['id'], [
            'category_id'    => $data['category_id'] ?? null,
            'purpose'        => $data['purpose'],
            'preferred_date' => $data['preferred_date'],
            'earliest_time'  => $data['earliest_time'] ?? null,
            'latest_time'    => $data['latest_time'] ?? null,
            'notes'          => $data['notes'] ?? null,
            'flexible_dates' => true,
        ]);

        $this->redirect('/appointment', $result['ok'] ? $result['message'] : null, $result['ok'] ? null : $result['message']);
    }

    // -------------------------------------------------------------- QR / print

    public function qr(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That link is not valid.');
        }

        try {
            $png = QrCode::png(NotificationService::verifyUrl($appointment), 8, 4);
        } catch (\Throwable) {
            $this->notFound('The QR code could not be generated.');
        }

        header('Content-Type: image/png');
        header('Cache-Control: private, max-age=3600');
        echo $png;
    }

    public function printable(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->notFound('That link is not valid.');
        }

        Response::html(\App\Core\View::render('portal/printable', [
            'appointment'  => $appointment,
            'qrSvg'        => $this->qrSvg($appointment),
            'title'        => 'Appointment pass ' . $appointment['reference'],
            'documentKind' => 'Appointment pass',
        ], 'print'));
    }

    // ----------------------------------------------------------------- helpers

    private function activeCategories(): array
    {
        return Database::all(
            'SELECT id, name, description, colour, default_duration
             FROM appointment_categories WHERE is_active = 1 ORDER BY sort_order, name'
        );
    }

    private function qrSvg(array $appointment): ?string
    {
        try {
            return QrCode::svg(NotificationService::verifyUrl($appointment), 2);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The stages shown to the visitor. Deliberately coarse — it reveals progress
     * without exposing internal notes or who else is in the diary.
     *
     * @return array<int, array{label:string,note:?string,state:string}>
     */
    private function publicTimeline(array $appointment): array
    {
        $status = (string) $appointment['status'];

        $stages = [
            ['key' => 'received', 'label' => 'Request received',
             'note' => Dates::humanStamp((string) $appointment['created_at'])],
            ['key' => 'review',   'label' => 'Under review by the office', 'note' => null],
            ['key' => 'decision', 'label' => 'Decision', 'note' => null],
            ['key' => 'meeting',  'label' => 'Meeting', 'note' => null],
        ];

        // Which stage the request is standing at, numbered from 1. Everything
        // before it is done; everything after it is still to come. The stages
        // above are, in order: 1 received, 2 review, 3 decision, 4 meeting.
        //
        // A confirmed appointment has been received, reviewed AND decided, so
        // it stands at the meeting. Marking it as still "under review" — which
        // is what this did — tells the visitor their approved appointment has
        // not been looked at yet.
        $reached = match ($status) {
            'pending', 'info_requested' => 2,   // waiting on the office
            'declined'                  => 3,   // the decision went against them
            'cancelled'                 => 3,   // called off; the meeting is not reached
            'confirmed', 'rescheduled'  => 4,   // decided — the meeting is what remains
            'checked_in'                => 4,   // arrived, meeting in progress
            'no_show'                   => 4,   // reached the day, but not attended
            'completed'                 => 5,   // past the last stage: all four done
            default                     => 2,
        };

        $out = [];

        foreach ($stages as $index => $stage) {
            $state = 'pending';

            if ($index + 1 < $reached) {
                $state = 'done';
            } elseif ($index + 1 === $reached) {
                $state = in_array($status, ['declined', 'cancelled', 'no_show'], true) ? 'failed' : 'current';
            }

            $note = $stage['note'];

            if ($stage['key'] === 'review' && $status === 'info_requested') {
                $note = 'The office has asked you for more information — please check your email.';
            }

            if ($stage['key'] === 'decision') {
                $note = match ($status) {
                    'confirmed'   => 'Approved — confirmed for ' . Dates::humanDate((string) $appointment['appointment_date'])
                        . ' at ' . Dates::humanTime((string) $appointment['start_time']),
                    'rescheduled' => 'A new time has been set: ' . Dates::humanDate((string) $appointment['appointment_date'])
                        . ' at ' . Dates::humanTime((string) $appointment['start_time']),
                    'declined'    => 'The office was unable to grant this request.'
                        . ($appointment['decline_reason'] !== null ? ' Reason: ' . $appointment['decline_reason'] : ''),
                    'cancelled'   => 'This appointment was cancelled.'
                        . ($appointment['cancellation_reason'] !== null ? ' ' . $appointment['cancellation_reason'] : ''),
                    default       => null,
                };
            }

            if ($stage['key'] === 'meeting') {
                $note = match ($status) {
                    'checked_in' => 'You have been checked in at reception.',
                    'completed'  => 'The meeting took place. Thank you for coming.',
                    'no_show'    => 'Recorded as not attended. Please contact the office if this is wrong.',
                    default      => in_array($status, ['confirmed', 'rescheduled'], true)
                        ? 'Please arrive ten minutes early with photo identification.'
                        : null,
                };
            }

            $out[] = ['label' => $stage['label'], 'note' => $note, 'state' => $state];
        }

        return $out;
    }
}
