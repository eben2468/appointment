<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuditService;
use App\Services\VisitorService;
use App\Support\Spreadsheet;
use App\Support\Ui;

final class VisitorController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): void
    {
        $filters = [];

        foreach (['search', 'type', 'organization', 'sort'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        if ($this->request->filled('vip')) {
            $filters['vip'] = true;
        }

        if ($this->request->filled('blacklisted')) {
            $filters['blacklisted'] = true;
        }

        $count  = VisitorService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $this->request->page());
        $result = VisitorService::search($filters, self::PER_PAGE, $meta['offset']);

        $summary = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(is_vip = 1) AS vip,
                    SUM(is_blacklisted = 1) AS blocked,
                    SUM(visitor_type = "staff") AS staff,
                    SUM(visitor_type = "government") AS government,
                    SUM(visitor_type = "partner") AS partner,
                    COUNT(DISTINCT organization) AS organisations
             FROM visitors'
        ) ?? [];

        $this->view('visitors/index', [
            'title'         => 'Visitors',
            'rows'          => $result['rows'],
            'meta'          => $meta,
            'filters'       => $filters,
            'query'         => array_filter($filters, static fn ($v): bool => is_scalar($v)),
            'organisations' => VisitorService::organisations(),
            'summary'       => $summary,
        ]);
    }

    public function show(int $id): void
    {
        $visitor = VisitorService::find($id);

        if ($visitor === null) {
            $this->notFound('That visitor record could not be found.');
        }

        $appointments = VisitorService::appointments($id, 40);

        // Confidential appointments are reduced for anyone without the permission.
        if (!Auth::can('appointments.view_private')) {
            $appointments = array_map(
                static fn (array $row): array => (int) $row['is_private'] === 1
                    ? \App\Services\AppointmentService::redact($row)
                    : $row,
                $appointments
            );
        }

        $this->view('visitors/show', [
            'title'        => (string) $visitor['full_name'],
            'visitor'      => $visitor,
            'statistics'   => VisitorService::statistics($id),
            'appointments' => $appointments,
            'notes'        => Database::all(
                'SELECT n.*, a.reference, a.appointment_date
                 FROM appointment_notes n
                 JOIN appointments a ON a.id = n.appointment_id
                 WHERE a.visitor_id = ?
                 ORDER BY n.created_at DESC LIMIT 20',
                [$id]
            ),
            'followUps'    => Database::all(
                'SELECT f.*, u.first_name AS assignee_first, u.last_name AS assignee_last
                 FROM appointment_followups f
                 LEFT JOIN users u ON u.id = f.assigned_to
                 WHERE f.visitor_id = ? OR f.appointment_id IN (SELECT id FROM appointments WHERE visitor_id = ?)
                 ORDER BY FIELD(f.status,"pending","in_progress","completed","cancelled"), f.due_date',
                [$id, $id]
            ),
            'waiting'      => Database::all(
                'SELECT * FROM waiting_list WHERE visitor_id = ? AND status IN ("waiting","notified") ORDER BY preferred_date',
                [$id]
            ),
        ]);
    }

    public function create(): void
    {
        $this->view('visitors/form', [
            'title'   => 'Add a visitor',
            'visitor' => null,
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();

        if (($data['email'] ?? '') === '' && ($data['phone'] ?? '') === '') {
            Session::flashInput($this->request->all());
            $this->back(null, 'Please supply an email address or a telephone number — the office needs a way to reach them.', '/visitors/new');

            return;
        }

        $existing = VisitorService::findExisting($data['email'] ?? null, $data['phone'] ?? null);

        if ($existing !== null) {
            $this->redirect(
                '/visitors/' . (int) $existing['id'],
                null,
                'That person is already on the register as "' . $existing['full_name'] . '". '
                . 'Their record is shown below — edit it rather than creating a second one.'
            );

            return;
        }

        $id = VisitorService::create($data, Auth::id());

        AuditService::log(
            'create',
            'Visitors',
            sprintf('Added the visitor %s%s.', $data['full_name'],
                ($data['organization'] ?? '') !== '' ? ' (' . $data['organization'] . ')' : ''),
            'visitor',
            $id
        );

        $this->redirect('/visitors/' . $id, 'Visitor added.');
    }

    public function edit(int $id): void
    {
        $visitor = VisitorService::find($id);

        if ($visitor === null) {
            $this->notFound('That visitor record could not be found.');
        }

        $this->view('visitors/form', [
            'title'   => 'Edit ' . $visitor['full_name'],
            'visitor' => $visitor,
        ]);
    }

    public function update(int $id): void
    {
        $visitor = VisitorService::find($id);

        if ($visitor === null) {
            $this->notFound('That visitor record could not be found.');
        }

        $data = $this->validated($id);

        VisitorService::update($id, $data);

        AuditService::log(
            'update',
            'Visitors',
            sprintf('Updated the visitor record for %s.', $data['full_name']),
            'visitor',
            $id,
            $visitor,
            $data
        );

        $this->redirect('/visitors/' . $id, 'Changes saved.');
    }

    public function destroy(int $id): void
    {
        $visitor = VisitorService::find($id);

        if ($visitor === null) {
            $this->notFound('That visitor record could not be found.');
        }

        if (!VisitorService::delete($id)) {
            $this->back(
                null,
                'This visitor has appointments on record, so the register keeps their details. '
                . 'Mark them as blocked instead if you need to stop future requests.',
                '/visitors/' . $id
            );

            return;
        }

        AuditService::log(
            'delete',
            'Visitors',
            sprintf('Deleted the visitor record for %s.', $visitor['full_name']),
            'visitor',
            $id,
            $visitor,
            null
        );

        $this->redirect('/visitors', 'Visitor removed from the register.');
    }

    public function export(): void
    {
        $filters = [];

        foreach (['search', 'type', 'organization'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        $result = VisitorService::search($filters, 5000, 0);

        $sheet = new Spreadsheet();
        $sheet->addSheet(
            'Visitors',
            ['Name', 'Organisation', 'Position', 'Email', 'Telephone', 'Country', 'Type',
             'Appointments', 'Last visit', 'Priority', 'Blocked', 'Added'],
            array_map(
                static fn (array $row): array => [
                    (string) $row['full_name'],
                    (string) ($row['organization'] ?? ''),
                    (string) ($row['position'] ?? ''),
                    (string) ($row['email'] ?? ''),
                    (string) ($row['phone'] ?? ''),
                    (string) ($row['country'] ?? ''),
                    ucfirst((string) $row['visitor_type']),
                    (int) $row['appointment_count'],
                    $row['last_visit_date'] === null ? '' : (string) $row['last_visit_date'],
                    (int) $row['is_vip'] === 1 ? 'Yes' : '',
                    (int) $row['is_blacklisted'] === 1 ? 'Yes' : '',
                    Dates::humanStamp((string) $row['created_at']),
                ],
                $result['rows']
            ),
            [28, 28, 22, 28, 18, 14, 14, 13, 13, 10, 10, 20],
            'Visitor register — ' . \App\Core\Settings::officeName(),
            count($result['rows']) . ' record(s) · exported ' . Dates::now()->format('j M Y H:i')
        );

        AuditService::log('export', 'Visitors', sprintf('Exported %d visitor record(s).', count($result['rows'])), 'visitor', null);

        if (strtolower((string) $this->request->query('format', 'xlsx')) === 'csv') {
            Response::download('visitors-' . Dates::today() . '.csv', $sheet->csv(), Spreadsheet::MIME_CSV);

            return;
        }

        Response::download('visitors-' . Dates::today() . '.xlsx', $sheet->xlsx(), Spreadsheet::MIME_XLSX);
    }

    private function validated(?int $ignoreId = null): array
    {
        return $this->validate([
            'full_name'      => 'required|string|min:3|max:150',
            'email'          => 'nullable|email|max:190',
            'phone'          => 'nullable|phone|max:40',
            'organization'   => 'nullable|string|max:180',
            'position'       => 'nullable|string|max:150',
            'country'        => 'nullable|string|max:80',
            'address'        => 'nullable|string|max:250',
            'visitor_type'   => 'required|in:public,staff,student,organisation,government,media,partner',
            'notes'          => 'nullable|string|max:4000',
            'is_vip'         => 'nullable',
            'is_blacklisted' => 'nullable',
        ], [
            'full_name'    => 'Full name',
            'visitor_type' => 'Visitor type',
        ]);
    }
}
