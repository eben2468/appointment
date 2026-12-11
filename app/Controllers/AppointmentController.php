<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Core\View;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\AvailabilityService;
use App\Services\FollowUpService;
use App\Services\NotificationService;
use App\Services\VisitorService;
use App\Support\Pdf;
use App\Support\QrCode;
use App\Support\Spreadsheet;
use App\Support\Ui;
use App\Support\Uploads;

final class AppointmentController extends Controller
{
    private const PER_PAGE = 20;

    // ============================================================== listings

    public function index(): void
    {
        $filters = $this->filtersFromRequest();
        $page    = $this->request->page();

        $count  = AppointmentService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $page);
        $result = AppointmentService::search($filters, self::PER_PAGE, $meta['offset']);

        $this->view('appointments/index', [
            'title'       => 'Appointments',
            'rows'        => $this->redactRows($result['rows']),
            'meta'        => $meta,
            'filters'     => $filters,
            'query'       => $this->queryForLinks($filters),
            'categories'  => $this->categories(),
            'rooms'       => $this->rooms(),
            'statuses'    => AppointmentService::statusCatalogue(),
            'organisations' => VisitorService::organisations(),
            'counts'      => AppointmentService::dashboardCounts(),
        ]);
    }

    /** The requests queue: everything awaiting a decision. */
    public function queue(): void
    {
        $tab = (string) $this->request->query('tab', 'pending');

        $filters = match ($tab) {
            'info'      => ['status' => ['info_requested'], 'sort' => 'created'],
            'alternative' => ['status' => ['rescheduled'], 'sort' => 'date_asc'],
            'decided'   => ['status' => ['declined', 'cancelled'], 'sort' => 'created'],
            default     => ['status' => ['pending'], 'sort' => 'priority'],
        };

        if ($this->request->filled('search')) {
            $filters['search'] = (string) $this->request->query('search');
        }

        $page   = $this->request->page();
        $count  = AppointmentService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $page);
        $result = AppointmentService::search($filters, self::PER_PAGE, $meta['offset']);

        $tabCounts = [
            'pending'     => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE status = "pending"'),
            'info'        => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE status = "info_requested"'),
            'alternative' => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE status = "rescheduled"'),
            'decided'     => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE status IN ("declined","cancelled")'),
        ];

        $this->view('appointments/queue', [
            'title'     => 'Appointment requests',
            'rows'      => $this->redactRows($result['rows']),
            'meta'      => $meta,
            'tab'       => $tab,
            'tabCounts' => $tabCounts,
            'search'    => (string) $this->request->query('search', ''),
            'query'     => ['tab' => $tab, 'search' => (string) $this->request->query('search', '')],
        ]);
    }

    // ================================================================ detail

    public function show(int $id): void
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canView($appointment)) {
            $this->forbidden('You may only view your own appointment requests.');
        }

        $seePrivate = AppointmentService::canSeePrivateDetail($appointment);

        if (!$seePrivate) {
            // Someone who may see the diary but not this record: show the shell only.
            $this->view('appointments/restricted', [
                'title'       => 'Private appointment',
                'appointment' => AppointmentService::redact($appointment),
            ]);

            return;
        }

        $visitorBriefing = $appointment['visitor_id'] !== null
            ? VisitorService::briefing((int) $appointment['visitor_id'], $id)
            : null;

        $visitorMessages = \App\Services\VisitorMessageService::forAppointment($id);
        $unreadMessages  = count(array_filter($visitorMessages, static fn (array $m): bool => $m['sender'] === 'visitor' && (int) $m['is_read'] === 0));

        $this->view('appointments/show', [
            'title'        => 'Appointment ' . $appointment['reference'],
            'appointment'  => $appointment,
            'notes'        => AppointmentService::notes($id),
            'history'      => AppointmentService::statusHistory($id),
            'attachments'  => AppointmentService::attachments($id),
            'followUps'    => FollowUpService::forAppointment($id),
            'checkIn'      => AppointmentService::checkInRecord($id),
            'briefing'     => $visitorBriefing,
            'auditTrail'   => Auth::can('audit.view') ? AuditService::forRecord('appointment', $id, 12) : [],
            'qrSvg'        => $this->qrSvg($appointment),
            'trackingUrl'  => NotificationService::trackingUrl($appointment),
            'mobileActions'=> $this->detailMobileActions($appointment),
            'visitorMessages' => $visitorMessages,
            'unreadMessages'  => $unreadMessages,
        ]);

        // Opening the record counts as reading what the visitor wrote.
        if ($unreadMessages > 0) {
            \App\Services\VisitorMessageService::markRead($id);
        }
    }

    public function restricted(int $id): void
    {
        $this->show($id);
    }

    // ================================================================ create

    public function create(): void
    {
        $this->view('appointments/form', [
            'title'       => 'New appointment',
            'appointment' => null,
            'categories'  => $this->categories(),
            'rooms'       => $this->rooms(),
            'executives'  => $this->executives(),
            'prefill'     => [
                'date'       => (string) $this->request->query('date', ''),
                'time'       => (string) $this->request->query('time', ''),
                'visitor_id' => $this->request->integer('visitor_id', 0),
            ],
            'maxVisitors' => Settings::int('max_visitors_per_appointment', 15),
            'allowedExt'  => Uploads::allowedExtensions(),
        ]);
    }

    /** The same form, rendered bare for the calendar's modal. */
    public function createModal(): void
    {
        Response::html(View::render('appointments/panels/create', [
            'categories'  => $this->categories(),
            'rooms'       => $this->rooms(),
            'executives'  => $this->executives(),
            'date'        => (string) $this->request->query('date', Dates::today()),
            'time'        => (string) $this->request->query('time', ''),
            'maxVisitors' => Settings::int('max_visitors_per_appointment', 15),
        ]));
    }

    public function store(): void
    {
        $maxVisitors = Settings::int('max_visitors_per_appointment', 15);

        $data = $this->validate([
            'visitor_mode'       => 'required|in:existing,new,internal',
            'visitor_id'         => 'required_if:visitor_mode,existing|nullable|integer',
            'full_name'          => 'required_if:visitor_mode,new|nullable|string|min:3|max:150',
            'email'              => 'nullable|email|max:190',
            'phone'              => 'nullable|phone|max:40',
            'organization'       => 'nullable|string|max:180',
            'position'           => 'nullable|string|max:150',
            'category_id'        => 'nullable|integer|exists:appointment_categories,id',
            'room_id'            => 'nullable|integer',
            'assigned_to'        => 'nullable|integer|exists:users,id',
            'title'              => 'required|string|min:3|max:190',
            'purpose'            => 'nullable|string|max:250',
            'description'        => 'nullable|string|max:5000',
            'appointment_date'   => 'required|date',
            'start_time'         => 'required|time',
            'duration_minutes'   => 'required|integer|between:10,480',
            'meeting_mode'       => 'required|in:physical,virtual,telephone',
            'location_text'      => 'nullable|string|max:190',
            'virtual_link'       => 'nullable|url|max:480',
            'number_of_visitors' => 'required|integer|between:1,' . $maxVisitors,
            'priority'           => 'nullable|in:low,normal,high,urgent',
            'status'             => 'required|in:pending,confirmed',
            'is_private'         => 'nullable',
            'notify'             => 'nullable',
        ], [
            'title'            => 'Title',
            'appointment_date' => 'Date',
            'start_time'       => 'Start time',
        ]);

        $visitorId = null;

        if ($data['visitor_mode'] === 'existing') {
            $visitorId = (int) $data['visitor_id'];

            if (VisitorService::find($visitorId) === null) {
                $this->back(null, 'That visitor record no longer exists.', '/appointments/new');

                return;
            }
        } elseif ($data['visitor_mode'] === 'new') {
            if (empty($data['email']) && empty($data['phone'])) {
                $this->back(null, 'Please give the visitor an email address or a telephone number so they can be told the outcome.', '/appointments/new');

                return;
            }

            $resolved  = VisitorService::resolve([
                'full_name'    => $data['full_name'],
                'email'        => $data['email'] ?? null,
                'phone'        => $data['phone'] ?? null,
                'organization' => $data['organization'] ?? null,
                'position'     => $data['position'] ?? null,
                'visitor_type' => 'public',
            ], Auth::id());

            $visitorId = (int) $resolved['visitor']['id'];
        }
        // 'internal' leaves the visitor empty — an office engagement with no external guest.

        $result = AppointmentService::create([
            'visitor_id'         => $visitorId,
            'category_id'        => $data['category_id'] ?? null,
            'room_id'            => $data['room_id'] ?? null,
            'assigned_to'        => $data['assigned_to'] ?? null,
            'title'              => $data['title'],
            'purpose'            => $data['purpose'] ?? null,
            'description'        => $data['description'] ?? null,
            'appointment_date'   => $data['appointment_date'],
            'start_time'         => $data['start_time'],
            'duration_minutes'   => (int) $data['duration_minutes'],
            'meeting_mode'       => $data['meeting_mode'],
            'location_text'      => $data['location_text'] ?? null,
            'virtual_link'       => $data['virtual_link'] ?? null,
            'number_of_visitors' => (int) $data['number_of_visitors'],
            'priority'           => $data['priority'] ?? 'normal',
            'status'             => $data['status'],
            'is_private'         => !empty($data['is_private']),
            'source'             => 'office',
            'history_reason'     => 'Created by the office',
            // The office may deliberately book outside the usual pattern.
            'allow_outside_hours' => $this->request->boolean('allow_outside_hours'),
            'ignore_notice'      => true,
        ]);

        if (!$result['ok']) {
            \App\Core\Session::flashInput($this->request->all());
            $this->back(null, $result['message'], '/appointments/new');

            return;
        }

        $appointmentId = (int) $result['appointment_id'];

        $file = $this->request->file('document');

        if ($file !== null) {
            $upload = Uploads::storeAttachment($file, $appointmentId, $visitorId, Auth::id());

            if (!$upload['ok']) {
                \App\Core\Session::flashInfo('The appointment was created, but the attachment was not accepted: ' . $upload['message']);
            }
        }

        AuditService::log(
            'create',
            'Appointments',
            sprintf(
                'Created appointment %s for %s at %s (%s).',
                $result['reference'],
                Dates::humanDate($data['appointment_date']),
                Dates::humanTime($data['start_time']),
                $data['status']
            ),
            'appointment',
            $appointmentId
        );

        // Confirm to the visitor when the office booked it as confirmed.
        if ($data['status'] === 'confirmed' && $this->request->boolean('notify') && $visitorId !== null) {
            $appointment = AppointmentService::find($appointmentId);

            if ($appointment !== null) {
                NotificationService::sendToVisitor('appointment_confirmed', $appointment, [
                    'message'     => 'This appointment was arranged by the Office of the Vice-Chancellor.',
                    'approved_by' => Auth::name(),
                ], true);
            }
        }

        if ($this->request->isAjax()) {
            $this->json([
                'ok'       => true,
                'message'  => 'Appointment ' . $result['reference'] . ' created.',
                'redirect' => Url::to('/appointments/' . $appointmentId),
            ]);

            return;
        }

        $this->redirect('/appointments/' . $appointmentId, 'Appointment ' . $result['reference'] . ' created.');
    }

    // ================================================================== edit

    public function edit(int $id): void
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $this->forbidden('This is a confidential appointment.');
        }

        $this->view('appointments/form', [
            'title'       => 'Edit ' . $appointment['reference'],
            'appointment' => $appointment,
            'categories'  => $this->categories(),
            'rooms'       => $this->rooms(),
            'executives'  => $this->executives(),
            'prefill'     => ['date' => '', 'time' => '', 'visitor_id' => 0],
            'maxVisitors' => Settings::int('max_visitors_per_appointment', 15),
            'allowedExt'  => Uploads::allowedExtensions(),
        ]);
    }

    public function update(int $id): void
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $this->forbidden('This is a confidential appointment.');
        }

        $maxVisitors = Settings::int('max_visitors_per_appointment', 15);

        $data = $this->validate([
            'category_id'        => 'nullable|integer|exists:appointment_categories,id',
            'room_id'            => 'nullable|integer',
            'assigned_to'        => 'nullable|integer|exists:users,id',
            'title'              => 'required|string|min:3|max:190',
            'purpose'            => 'nullable|string|max:250',
            'description'        => 'nullable|string|max:5000',
            'appointment_date'   => 'required|date',
            'start_time'         => 'required|time',
            'duration_minutes'   => 'required|integer|between:10,480',
            'meeting_mode'       => 'required|in:physical,virtual,telephone',
            'location_text'      => 'nullable|string|max:190',
            'virtual_link'       => 'nullable|url|max:480',
            'number_of_visitors' => 'required|integer|between:1,' . $maxVisitors,
            'priority'           => 'nullable|in:low,normal,high,urgent',
            'is_private'         => 'nullable',
        ], ['title' => 'Title', 'appointment_date' => 'Date']);

        $result = AppointmentService::updateDetails($id, $data);

        if (!$result['ok']) {
            \App\Core\Session::flashInput($this->request->all());
            $this->back(null, $result['message'], '/appointments/' . $id . '/edit');

            return;
        }

        $file = $this->request->file('document');

        if ($file !== null) {
            $upload = Uploads::storeAttachment($file, $id, $appointment['visitor_id'] === null ? null : (int) $appointment['visitor_id'], Auth::id());

            if (!$upload['ok']) {
                \App\Core\Session::flashInfo('Changes were saved, but the attachment was not accepted: ' . $upload['message']);
            }
        }

        $this->redirect('/appointments/' . $id, $result['message']);
    }

    // ================================================= modal panels (AJAX)

    public function approvePanel(int $id): void
    {
        $appointment = $this->loadForPanel($id);

        Response::html(View::render('appointments/panels/approve', [
            'appointment' => $appointment,
            'rooms'       => AvailabilityService::freeRooms(
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                (int) $appointment['duration_minutes'],
                $id
            ),
            'slotCheck'   => AvailabilityService::check(
                (string) $appointment['appointment_date'],
                (string) $appointment['start_time'],
                (int) $appointment['duration_minutes'],
                $id,
                null,
                true,
                true
            ),
        ]));
    }

    public function reschedulePanel(int $id): void
    {
        $appointment = $this->loadForPanel($id);

        Response::html(View::render('appointments/panels/reschedule', [
            'appointment' => $appointment,
            'rooms'       => $this->rooms(),
            'suggestions' => AvailabilityService::nextAvailable(
                Dates::today(),
                (int) $appointment['duration_minutes'],
                6
            ),
        ]));
    }

    public function alternativePanel(int $id): void
    {
        $appointment = $this->loadForPanel($id);

        Response::html(View::render('appointments/panels/alternative', [
            'appointment' => $appointment,
            'suggestions' => AvailabilityService::nextAvailable(
                Dates::today(),
                (int) $appointment['duration_minutes'],
                6
            ),
        ]));
    }

    public function messagePanel(int $id): void
    {
        Response::html(View::render('appointments/panels/message', [
            'appointment' => $this->loadForPanel($id),
        ]));
    }

    public function notePanel(int $id): void
    {
        Response::html(View::render('appointments/panels/note', [
            'appointment' => $this->loadForPanel($id),
        ]));
    }

    public function completePanel(int $id): void
    {
        Response::html(View::render('appointments/panels/complete', [
            'appointment' => $this->loadForPanel($id),
        ]));
    }

    public function followUpPanel(int $id): void
    {
        Response::html(View::render('appointments/panels/followup', [
            'appointment' => $this->loadForPanel($id),
            'users'       => $this->assignableUsers(),
        ]));
    }

    private function loadForPanel(int $id): array
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $this->forbidden('This is a confidential appointment.');
        }

        return $appointment;
    }

    // ====================================================== print and export

    public function printSheet(int $id): void
    {
        $appointment = $this->loadForPanel($id);

        Response::html(View::render('appointments/print', [
            'title'        => 'Briefing sheet ' . $appointment['reference'],
            'documentKind' => 'Briefing sheet · Confidential',
            'appointment'  => $appointment,
            'notes'        => AppointmentService::notes($id),
            'briefing'     => $appointment['visitor_id'] !== null
                ? VisitorService::briefing((int) $appointment['visitor_id'], $id)
                : null,
            'qrSvg'        => $this->qrSvg($appointment),
        ], 'print'));
    }

    public function pdf(int $id): void
    {
        $appointment = $this->loadForPanel($id);

        $pdf = new Pdf();
        $pdf->setInstitution(Settings::universityName(), Settings::officeName())
            ->setHeading('Appointment ' . $appointment['reference'], $appointment['title'])
            ->setFooterNote(Settings::officeName() . ' · Confidential');

        $pdf->heading('Appointment');
        $pdf->definitionList([
            'Reference'        => (string) $appointment['reference'],
            'Status'           => AppointmentService::statusLabel((string) $appointment['status']),
            'Date'             => Dates::humanDate((string) $appointment['appointment_date']),
            'Time'             => Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time']),
            'Duration'         => Dates::humanDuration((int) $appointment['duration_minutes']),
            'Venue'            => NotificationService::locationText($appointment),
            'Format'           => NotificationService::modeLabel((string) $appointment['meeting_mode']),
            'Category'         => (string) ($appointment['category_name'] ?? 'Uncategorised'),
            'Purpose'          => (string) ($appointment['purpose'] ?? '—'),
            'People attending' => (string) $appointment['number_of_visitors'],
            'Priority'         => ucfirst((string) $appointment['priority']),
            'Confidential'     => (int) $appointment['is_private'] === 1 ? 'Yes' : 'No',
        ]);

        if ($appointment['visitor_id'] !== null) {
            $pdf->heading('Visitor');
            $pdf->definitionList([
                'Name'         => (string) $appointment['visitor_name'],
                'Organisation' => (string) ($appointment['visitor_organization'] ?? '—'),
                'Position'     => (string) ($appointment['visitor_position'] ?? '—'),
                'Email'        => (string) ($appointment['visitor_email'] ?? '—'),
                'Telephone'    => (string) ($appointment['visitor_phone'] ?? '—'),
                'Country'      => (string) ($appointment['visitor_country'] ?? '—'),
            ]);

            $briefing = VisitorService::briefing((int) $appointment['visitor_id'], $id);
            $stats    = $briefing['statistics'];

            $pdf->heading('History with this office');
            $pdf->statRow([
                'Total requests' => $stats['total'],
                'Completed'      => $stats['completed'],
                'Cancelled'      => $stats['cancelled'],
                'No-shows'       => $stats['no_show'],
            ]);

            if ($briefing['previous'] !== []) {
                $pdf->table(
                    ['Date', 'Reference', 'Subject', 'Outcome'],
                    array_map(
                        static fn (array $row): array => [
                            Dates::shortDate((string) $row['appointment_date']),
                            (string) $row['reference'],
                            (string) $row['title'],
                            Ui::outcomeLabel($row['outcome']),
                        ],
                        $briefing['previous']
                    ),
                    [1.1, 1.4, 2.6, 1.4]
                );
            }

            if ($briefing['outstanding'] !== []) {
                $pdf->heading('Outstanding follow-ups');
                $pdf->table(
                    ['Task', 'Owner', 'Due', 'Status'],
                    array_map(
                        static fn (array $row): array => [
                            (string) $row['task'],
                            trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: 'Unassigned',
                            Dates::shortDate((string) $row['due_date']),
                            ucfirst(str_replace('_', ' ', (string) $row['status'])),
                        ],
                        $briefing['outstanding']
                    ),
                    [3.2, 1.6, 1.1, 1.1]
                );
            }
        }

        if (!empty($appointment['description'])) {
            $pdf->heading('Description as submitted');
            $pdf->paragraph((string) $appointment['description']);
        }

        $notes = AppointmentService::notes($id);

        if ($notes !== []) {
            $pdf->heading('Notes');

            foreach ($notes as $note) {
                $pdf->paragraph(sprintf(
                    '%s — %s (%s): %s',
                    Dates::humanStamp((string) $note['created_at']),
                    (string) ($note['author_name'] ?? 'Office'),
                    str_replace('_', ' ', (string) $note['note_type']),
                    (string) $note['note']
                ), 9);
            }
        }

        $history = AppointmentService::statusHistory($id);

        if ($history !== []) {
            $pdf->heading('Audit trail');
            $pdf->table(
                ['When', 'Change', 'By', 'Reason'],
                array_map(
                    static fn (array $row): array => [
                        Dates::humanStamp((string) $row['created_at']),
                        ($row['from_status'] !== null ? AppointmentService::statusLabel((string) $row['from_status']) . ' -> ' : '')
                            . AppointmentService::statusLabel((string) $row['to_status']),
                        (string) ($row['changed_by_name'] ?? 'System'),
                        (string) ($row['reason'] ?? ''),
                    ],
                    $history
                ),
                [1.5, 1.5, 1.3, 2.7]
            );
        }

        AuditService::log(
            'export',
            'Appointments',
            'Downloaded a PDF of appointment ' . $appointment['reference'] . '.',
            'appointment',
            $id
        );

        Response::download(
            $appointment['reference'] . '.pdf',
            $pdf->output(),
            'application/pdf'
        );
    }

    public function export(): void
    {
        $filters = $this->filtersFromRequest();
        $format  = strtolower((string) $this->request->query('format', 'xlsx'));

        $rows = \App\Services\ReportService::appointmentRows($filters, 5000);

        $sheet = new Spreadsheet();
        $sheet->addSheet(
            'Appointments',
            ['Reference', 'Date', 'Start', 'End', 'Minutes', 'Status', 'Priority', 'Category', 'Room',
             'Format', 'Visitor', 'Organisation', 'Email', 'Telephone', 'People', 'Purpose', 'Outcome',
             'Confidential', 'Source', 'Approved by', 'Created'],
            array_map(
                static fn (array $row): array => [
                    (string) $row['reference'],
                    (string) $row['appointment_date'],
                    substr((string) $row['start_time'], 0, 5),
                    substr((string) $row['end_time'], 0, 5),
                    (int) $row['duration_minutes'],
                    (string) $row['status_name'],
                    ucfirst((string) $row['priority']),
                    (string) ($row['category_name'] ?? ''),
                    (string) ($row['room_name'] ?? ''),
                    NotificationService::modeLabel((string) $row['meeting_mode']),
                    (int) $row['is_private'] === 1 ? '[confidential]' : (string) ($row['visitor_name'] ?? ''),
                    (int) $row['is_private'] === 1 ? '' : (string) ($row['visitor_organization'] ?? ''),
                    (int) $row['is_private'] === 1 ? '' : (string) ($row['visitor_email'] ?? ''),
                    (int) $row['is_private'] === 1 ? '' : (string) ($row['visitor_phone'] ?? ''),
                    (int) $row['number_of_visitors'],
                    (int) $row['is_private'] === 1 ? '[confidential]' : (string) ($row['purpose'] ?? ''),
                    Ui::outcomeLabel($row['outcome']),
                    (int) $row['is_private'] === 1 ? 'Yes' : 'No',
                    Ui::sourceLabel((string) $row['source']),
                    trim((string) $row['approved_by_name']),
                    Dates::humanStamp((string) $row['created_at']),
                ],
                $rows
            ),
            [16, 12, 8, 8, 9, 16, 10, 22, 20, 14, 26, 26, 26, 16, 8, 40, 18, 12, 16, 20, 20],
            'Appointment register — ' . Settings::officeName(),
            \App\Services\ReportService::periodLabel($filters) . ' · ' . count($rows) . ' record(s) · exported '
                . Dates::now()->format('j M Y H:i')
        );

        AuditService::log(
            'export',
            'Appointments',
            sprintf('Exported %d appointment record(s) as %s.', count($rows), strtoupper($format)),
            'appointment',
            null
        );

        if ($format === 'csv') {
            Response::download('appointments-' . Dates::today() . '.csv', $sheet->csv(), Spreadsheet::MIME_CSV);

            return;
        }

        Response::download('appointments-' . Dates::today() . '.xlsx', $sheet->xlsx(), Spreadsheet::MIME_XLSX);
    }

    // ============================================================== helpers

    private function filtersFromRequest(): array
    {
        $filters = [];

        foreach (['search', 'category_id', 'room_id', 'mode', 'priority', 'organization', 'date', 'from', 'to', 'sort', 'visitor_id'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        if ($this->request->filled('status')) {
            $status = $this->request->query('status');
            $filters['status'] = is_array($status) ? $status : [$status];
        }

        if ($this->request->filled('upcoming')) {
            $filters['upcoming'] = true;
        }

        if ($this->request->filled('past')) {
            $filters['past'] = true;
        }

        if ($this->request->filled('is_private')) {
            $filters['is_private'] = (int) $this->request->query('is_private');
        }

        return $filters;
    }

    private function queryForLinks(array $filters): array
    {
        $query = [];

        foreach ($filters as $key => $value) {
            if ($key === 'status' && is_array($value)) {
                $query['status'] = $value[0] ?? '';
                continue;
            }

            if (is_scalar($value)) {
                $query[$key] = $value;
            } elseif ($value === true) {
                $query[$key] = 1;
            }
        }

        return array_filter($query, static fn ($v): bool => $v !== '' && $v !== null);
    }

    /** Hide the detail of private appointments this user may not see. */
    private function redactRows(array $rows): array
    {
        if (Auth::can('appointments.view_private')) {
            return $rows;
        }

        return array_map(
            static function (array $row): array {
                if ((int) $row['is_private'] !== 1) {
                    return $row;
                }

                return AppointmentService::redact($row);
            },
            $rows
        );
    }

    private function categories(): array
    {
        return Database::all(
            'SELECT id, name, colour, default_duration, is_confidential
             FROM appointment_categories WHERE is_active = 1 ORDER BY sort_order, name'
        );
    }

    private function rooms(): array
    {
        return Database::all(
            'SELECT id, name, location, capacity, room_type, status, facilities
             FROM meeting_rooms WHERE status = "available" ORDER BY sort_order, name'
        );
    }

    private function executives(): array
    {
        return Database::all(
            'SELECT u.id, u.first_name, u.last_name, u.job_title
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.slug IN ("vice-chancellor","super-admin") AND u.status = "active" AND u.deleted_at IS NULL
             ORDER BY r.level, u.first_name'
        );
    }

    private function assignableUsers(): array
    {
        return Database::all(
            'SELECT u.id, u.first_name, u.last_name, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.status = "active" AND u.deleted_at IS NULL
             ORDER BY r.level, u.first_name'
        );
    }

    private function qrSvg(array $appointment): ?string
    {
        if (!in_array((string) $appointment['status'], ['confirmed', 'rescheduled', 'checked_in'], true)) {
            return null;
        }

        try {
            return QrCode::svg(NotificationService::verifyUrl($appointment), 2);
        } catch (\Throwable) {
            return null;
        }
    }

    private function detailMobileActions(array $appointment): string
    {
        $id     = (int) $appointment['id'];
        $status = (string) $appointment['status'];
        $html   = '';

        if (in_array($status, ['pending', 'info_requested'], true) && Auth::can('appointments.approve')) {
            $html .= Ui::actionButton('approve', '/api/appointments/' . $id . '/approve', 'Approve', 'check', 'success');
            $html .= Ui::actionButton('decline', '/api/appointments/' . $id . '/decline', 'Decline', 'close', 'danger-quiet');
        } elseif (in_array($status, ['confirmed', 'rescheduled'], true)) {
            if (Auth::can('appointments.checkin')) {
                $html .= Ui::actionButton('check-in', '/api/appointments/' . $id . '/check-in', 'Check in', 'user-check', 'primary');
            }
            if (Auth::can('appointments.reschedule')) {
                $html .= '<button type="button" class="btn btn--secondary" data-modal-load="/appointments/' . $id
                    . '/panel/reschedule" data-modal-size="lg">' . Ui::icon('calendar-clock') . '<span>Move</span></button>';
            }
        } elseif ($status === 'checked_in' && Auth::can('appointments.complete')) {
            $html .= '<button type="button" class="btn btn--primary" data-modal-load="/appointments/' . $id
                . '/panel/complete">' . Ui::icon('check-circle') . '<span>Complete</span></button>';
        }

        return $html;
    }
}
