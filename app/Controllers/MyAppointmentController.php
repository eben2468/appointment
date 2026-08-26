<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Core\Settings;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\AvailabilityService;
use App\Services\NotificationService;
use App\Services\VisitorService;
use App\Support\Uploads;

/**
 * The staff view: a member of University staff requesting time with the
 * Vice-Chancellor, and following their own requests.
 *
 * Every query here is bounded by staff_user_id = the signed-in user, so one
 * member of staff can never see another's request.
 */
final class MyAppointmentController extends Controller
{
    public function index(): void
    {
        // Office users who land here are sent to the full register instead.
        if (Auth::can('appointments.view') && !Auth::isStaff()) {
            $this->redirect('/appointments');

            return;
        }

        $userId = (int) Auth::id();

        $rows = Database::all(
            'SELECT a.*, c.name AS category_name, c.colour AS category_colour, r.name AS room_name
             FROM appointments a
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE a.staff_user_id = ?
             ORDER BY FIELD(a.status,"pending","info_requested","confirmed","rescheduled","checked_in",
                            "completed","declined","cancelled","no_show"),
                      a.appointment_date DESC',
            [$userId]
        );

        $counts = [
            'total'     => count($rows),
            'pending'   => count(array_filter($rows, static fn (array $r): bool => in_array($r['status'], ['pending', 'info_requested'], true))),
            'upcoming'  => count(array_filter($rows, static fn (array $r): bool => in_array($r['status'], ['confirmed', 'rescheduled'], true)
                && (string) $r['appointment_date'] >= Dates::today())),
            'completed' => count(array_filter($rows, static fn (array $r): bool => (string) $r['status'] === 'completed')),
        ];

        $this->view('staff/index', [
            'title'      => 'My appointment requests',
            'rows'       => $rows,
            'counts'     => $counts,
            'portalOpen' => Settings::bool('public_portal_open', true),
        ]);
    }

    public function create(): void
    {
        $window = AvailabilityService::publicDateWindow();

        $this->view('staff/form', [
            'title'       => 'Request an appointment',
            'categories'  => Database::all(
                'SELECT id, name, description, default_duration FROM appointment_categories
                 WHERE is_active = 1 ORDER BY sort_order, name'
            ),
            'window'      => $window,
            'allowedExt'  => Uploads::allowedExtensions(),
            'maxUploadMb' => \App\Core\Env::int('UPLOAD_MAX_MB', 8),
            'user'        => Auth::user(),
        ]);
    }

    public function store(): void
    {
        $user = Auth::user();

        $data = $this->validate([
            'category_id'        => 'required|integer|exists:appointment_categories,id',
            'purpose'            => 'required|string|min:6|max:200',
            'description'        => 'required|string|min:20|max:4000',
            'appointment_date'   => 'required|date',
            'start_time'         => 'required|time',
            'alternative_date'   => 'nullable|date',
            'alternative_time'   => 'nullable|time',
            'duration_minutes'   => 'required|integer|between:15,180',
            'number_of_visitors' => 'required|integer|between:1,10',
            'meeting_mode'       => 'required|in:physical,virtual,telephone',
            'priority'           => 'nullable|in:low,normal,high,urgent',
        ], [
            'category_id'      => 'Subject',
            'appointment_date' => 'Preferred date',
            'start_time'       => 'Preferred time',
        ]);

        $check = AvailabilityService::check(
            $data['appointment_date'],
            $data['start_time'],
            (int) $data['duration_minutes']
        );

        if (!$check['ok']) {
            Session::flashInput($this->request->all(), ['appointment_date' => $check['reason']]);
            $this->back(null, $check['reason'] . ' Please choose another time.', '/my/appointments/new');

            return;
        }

        // Staff are represented in the visitor register too, so their history is
        // kept in one place and the executive brief works for them as well.
        $resolved = VisitorService::resolve([
            'full_name'    => trim($user['first_name'] . ' ' . $user['last_name']),
            'email'        => (string) $user['email'],
            'phone'        => (string) ($user['phone'] ?? ''),
            'organization' => Settings::universityName(),
            'position'     => (string) ($user['job_title'] ?? ''),
            'visitor_type' => 'staff',
            'user_id'      => (int) $user['id'],
        ], (int) $user['id']);

        $result = AppointmentService::create([
            'visitor_id'         => (int) $resolved['visitor']['id'],
            'staff_user_id'      => (int) $user['id'],
            'category_id'        => (int) $data['category_id'],
            'title'              => 'Meeting with ' . trim($user['first_name'] . ' ' . $user['last_name']),
            'purpose'            => $data['purpose'],
            'description'        => $data['description'],
            'appointment_date'   => $data['appointment_date'],
            'start_time'         => $data['start_time'],
            'duration_minutes'   => (int) $data['duration_minutes'],
            'meeting_mode'       => $data['meeting_mode'],
            'number_of_visitors' => (int) $data['number_of_visitors'],
            'status'             => 'pending',
            'source'             => 'staff',
            'priority'           => $data['priority'] ?? 'normal',
            'preferred_date'     => $data['appointment_date'],
            'preferred_time'     => $data['start_time'],
            'alternative_date'   => $data['alternative_date'] ?? null,
            'alternative_time'   => $data['alternative_time'] ?? null,
            'history_reason'     => 'Submitted by a member of staff',
        ]);

        if (!$result['ok']) {
            Session::flashInput($this->request->all());
            $this->back(null, $result['message'], '/my/appointments/new');

            return;
        }

        $appointmentId = (int) $result['appointment_id'];

        $file = $this->request->file('document');

        if ($file !== null) {
            $upload = Uploads::storeAttachment($file, $appointmentId, (int) $resolved['visitor']['id'], (int) $user['id']);

            if (!$upload['ok']) {
                Session::flashInfo('Your request was submitted, but the attachment was not accepted: ' . $upload['message']);
            }
        }

        $appointment = AppointmentService::find($appointmentId);

        if ($appointment !== null) {
            NotificationService::sendToVisitor('appointment_received', $appointment);

            NotificationService::notifyOffice(
                'new_request',
                'Staff appointment request',
                sprintf('%s (%s) — %s on %s',
                    trim($user['first_name'] . ' ' . $user['last_name']),
                    $user['job_title'] ?? 'staff',
                    $data['purpose'],
                    Dates::shortDate($data['appointment_date'])
                ),
                '/appointments/' . $appointmentId,
                'inbox',
                'info',
                $appointmentId
            );
        }

        AuditService::log(
            'create',
            'Appointments',
            sprintf('Submitted a staff appointment request (%s) for %s.',
                $result['reference'], Dates::humanDate($data['appointment_date'])),
            'appointment',
            $appointmentId
        );

        $this->redirect(
            '/my/appointments/' . $appointmentId,
            'Your request has been submitted. Reference ' . $result['reference'] . '.'
        );
    }

    public function show(int $id): void
    {
        $appointment = $this->ownAppointment($id);

        $this->view('staff/show', [
            'title'       => 'Request ' . $appointment['reference'],
            'appointment' => $appointment,
            'history'     => AppointmentService::statusHistory($id),
            'attachments' => AppointmentService::attachments($id),
            // Only notes the office chose to share are visible to the requester.
            'notes'       => AppointmentService::notes($id, false),
            'canCancel'   => in_array((string) $appointment['status'], ['pending', 'info_requested', 'confirmed', 'rescheduled'], true),
        ]);
    }

    public function cancel(int $id): void
    {
        $appointment = $this->ownAppointment($id);

        $data = $this->validate([
            'reason' => 'required|string|min:5|max:400',
        ], ['reason' => 'Reason']);

        $result = AppointmentService::cancel(
            $id,
            'Withdrawn by the requester: ' . $data['reason'],
            true
        );

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/my/appointments/' . $id);

            return;
        }

        NotificationService::notifyOffice(
            'appointment_cancelled',
            'A staff request was withdrawn',
            sprintf('%s withdrew %s. Reason: %s',
                Auth::name(), $appointment['reference'], \App\Core\Str::limit($data['reason'], 120)),
            '/appointments/' . $id,
            'calendar-x',
            'warning',
            $id
        );

        $this->redirect('/my/appointments/' . $id, 'Your request has been withdrawn and the office informed.');
    }

    /** Load an appointment, refusing anything that is not the user's own. */
    private function ownAppointment(int $id): array
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That request could not be found.');
        }

        if ($appointment['staff_user_id'] === null || (int) $appointment['staff_user_id'] !== Auth::id()) {
            // Office users may look at anything; staff may not.
            if (!Auth::can('appointments.view')) {
                $this->forbidden('You may only view your own appointment requests.');
            }
        }

        return $appointment;
    }
}
