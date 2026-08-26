<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Services\FollowUpService;

final class FollowUpController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): void
    {
        $filters = [];

        foreach (['search', 'status', 'priority', 'assigned_to', 'sort'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        // The default view is what still needs doing.
        if (!isset($filters['status'])) {
            $filters['status'] = 'open';
        }

        $count  = FollowUpService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $this->request->page());
        $result = FollowUpService::search($filters, self::PER_PAGE, $meta['offset']);

        $this->view('followups/index', [
            'title'   => 'Follow-ups',
            'rows'    => $result['rows'],
            'meta'    => $meta,
            'filters' => $filters,
            'query'   => array_filter($filters, static fn ($v): bool => is_scalar($v)),
            'counts'  => FollowUpService::counts(),
            'mine'    => FollowUpService::counts(Auth::id()),
            'users'   => $this->users(),
        ]);
    }

    public function create(): void
    {
        $this->view('followups/form', [
            'title'    => 'New follow-up',
            'followUp' => null,
            'users'    => $this->users(),
            'appointments' => $this->recentAppointments(),
            'prefill'  => ['appointment_id' => $this->request->integer('appointment_id', 0)],
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();

        $result = FollowUpService::create($data);

        $this->redirect('/follow-ups/' . $result['id'], $result['message']);
    }

    public function show(int $id): void
    {
        $followUp = FollowUpService::find($id);

        if ($followUp === null) {
            $this->notFound('That follow-up could not be found.');
        }

        // A follow-up on a confidential appointment inherits its restriction.
        if ($followUp['appointment_id'] !== null && (int) ($followUp['is_private'] ?? 0) === 1
            && !Auth::can('appointments.view_private')) {
            $followUp['appointment_title'] = 'Private appointment';
            $followUp['visitor_name']      = 'Restricted';
            $followUp['reference']         = $followUp['reference'];
        }

        $this->view('followups/show', [
            'title'    => 'Follow-up',
            'followUp' => $followUp,
            'related'  => $followUp['appointment_id'] !== null
                ? FollowUpService::forAppointment((int) $followUp['appointment_id'])
                : [],
            'users'    => $this->users(),
        ]);
    }

    public function edit(int $id): void
    {
        $followUp = FollowUpService::find($id);

        if ($followUp === null) {
            $this->notFound('That follow-up could not be found.');
        }

        $this->view('followups/form', [
            'title'        => 'Edit follow-up',
            'followUp'     => $followUp,
            'users'        => $this->users(),
            'appointments' => $this->recentAppointments(),
            'prefill'      => ['appointment_id' => 0],
        ]);
    }

    public function update(int $id): void
    {
        $followUp = FollowUpService::find($id);

        if ($followUp === null) {
            $this->notFound('That follow-up could not be found.');
        }

        $data   = $this->validated();
        $result = FollowUpService::update($id, $data);

        // The status may also be changed from the same form.
        if ($this->request->filled('status')) {
            $status = (string) $this->request->input('status');

            if ($status !== (string) $followUp['status']) {
                FollowUpService::setStatus($id, $status, (string) $this->request->input('status_note', '') ?: null);
            }
        }

        $this->redirect('/follow-ups/' . $id, $result['message']);
    }

    private function validated(): array
    {
        return $this->validate([
            'task'           => 'required|string|min:4|max:250',
            'description'    => 'nullable|string|max:4000',
            'assigned_to'    => 'nullable|integer|exists:users,id',
            'appointment_id' => 'nullable|integer|exists:appointments,id',
            'due_date'       => 'required|date',
            'priority'       => 'required|in:low,normal,high,urgent',
            'notes'          => 'nullable|string|max:4000',
        ], [
            'task'     => 'Task',
            'due_date' => 'Due date',
            'priority' => 'Priority',
        ]);
    }

    private function users(): array
    {
        return Database::all(
            'SELECT u.id, u.first_name, u.last_name, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.status = "active" AND u.deleted_at IS NULL
             ORDER BY r.level, u.first_name'
        );
    }

    private function recentAppointments(): array
    {
        return Database::all(
            'SELECT a.id, a.reference, a.appointment_date, a.title, a.is_private,
                    v.full_name AS visitor_name
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE a.appointment_date >= ?
             ORDER BY a.appointment_date DESC LIMIT 60',
            [Dates::addDays(Dates::today(), -120)]
        );
    }
}
