<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;

/**
 * Follow-up tasks arising from meetings — "send the partnership proposal to the
 * Registrar by Friday". Kept deliberately simple: a task, an owner, a due date
 * and a state, because that is what the office actually tracks.
 */
final class FollowUpService
{
    public const STATUSES = ['pending', 'in_progress', 'completed', 'cancelled'];

    public static function create(array $data): array
    {
        $dueDate = (string) $data['due_date'];

        $id = Database::insert('appointment_followups', [
            'appointment_id' => empty($data['appointment_id']) ? null : (int) $data['appointment_id'],
            'visitor_id'     => empty($data['visitor_id']) ? null : (int) $data['visitor_id'],
            'task'           => Str::limit((string) $data['task'], 250, ''),
            'description'    => isset($data['description']) ? Str::limit((string) $data['description'], 4000, '') : null,
            'assigned_to'    => empty($data['assigned_to']) ? Auth::id() : (int) $data['assigned_to'],
            'due_date'       => $dueDate,
            'priority'       => in_array($data['priority'] ?? '', ['low', 'normal', 'high', 'urgent'], true) ? (string) $data['priority'] : 'normal',
            'status'         => 'pending',
            'notes'          => isset($data['notes']) ? Str::limit((string) $data['notes'], 4000, '') : null,
            'created_by'     => Auth::id(),
            'created_at'     => Dates::utcStamp(),
            'updated_at'     => Dates::utcStamp(),
        ]);

        $assignee = empty($data['assigned_to']) ? Auth::id() : (int) $data['assigned_to'];

        if ($assignee !== null && $assignee !== Auth::id()) {
            NotificationService::notify(
                $assignee,
                'followup_assigned',
                'A follow-up has been assigned to you',
                Str::limit((string) $data['task'], 150) . ' — due ' . Dates::humanDate($dueDate),
                '/follow-ups/' . $id,
                'clipboard-check',
                'info'
            );
        }

        $reference = '';
        if (!empty($data['appointment_id'])) {
            $reference = (string) Database::value(
                'SELECT reference FROM appointments WHERE id = ?',
                [(int) $data['appointment_id']],
                ''
            );
        }

        AuditService::log(
            'create',
            'Follow-ups',
            sprintf('Created follow-up "%s"%s, due %s.',
                Str::limit((string) $data['task'], 120),
                $reference !== '' ? ' for appointment ' . $reference : '',
                Dates::humanDate($dueDate)
            ),
            'followup',
            $id
        );

        return ['ok' => true, 'message' => 'Follow-up created.', 'id' => $id];
    }

    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT f.*,
                    a.reference, a.appointment_date, a.title AS appointment_title, a.is_private,
                    v.full_name AS visitor_name, v.email AS visitor_email, v.organization AS visitor_organization,
                    au.first_name AS assignee_first, au.last_name AS assignee_last,
                    cu.first_name AS creator_first, cu.last_name AS creator_last,
                    du.first_name AS completer_first, du.last_name AS completer_last
             FROM appointment_followups f
             LEFT JOIN appointments a ON a.id = f.appointment_id
             LEFT JOIN visitors v ON v.id = COALESCE(f.visitor_id, a.visitor_id)
             LEFT JOIN users au ON au.id = f.assigned_to
             LEFT JOIN users cu ON cu.id = f.created_by
             LEFT JOIN users du ON du.id = f.completed_by
             WHERE f.id = ?',
            [$id]
        );
    }

    /** @return array{rows:array,total:int} */
    public static function search(array $filters, int $perPage, int $offset): array
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if (!empty($filters['search'])) {
            $where[]       = '(f.task LIKE :q OR f.description LIKE :q OR a.reference LIKE :q OR v.full_name LIKE :q)';
            $bindings['q'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $where[]            = 'f.status IN ("pending","in_progress") AND f.due_date < :today';
                $bindings['today']  = Dates::today();
            } elseif ($filters['status'] === 'due_today') {
                $where[]            = 'f.status IN ("pending","in_progress") AND f.due_date = :today';
                $bindings['today']  = Dates::today();
            } elseif ($filters['status'] === 'open') {
                $where[] = 'f.status IN ("pending","in_progress")';
            } else {
                $where[]            = 'f.status = :status';
                $bindings['status'] = $filters['status'];
            }
        }

        if (!empty($filters['priority'])) {
            $where[]          = 'f.priority = :prio';
            $bindings['prio'] = $filters['priority'];
        }

        if (!empty($filters['assigned_to'])) {
            $where[]              = 'f.assigned_to = :assignee';
            $bindings['assignee'] = (int) $filters['assigned_to'];
        }

        if (!empty($filters['appointment_id'])) {
            $where[]         = 'f.appointment_id = :aid';
            $bindings['aid'] = (int) $filters['appointment_id'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM appointment_followups f
             LEFT JOIN appointments a ON a.id = f.appointment_id
             LEFT JOIN visitors v ON v.id = COALESCE(f.visitor_id, a.visitor_id)
             WHERE $clause",
            $bindings
        );

        $sort = match ($filters['sort'] ?? 'due') {
            'priority' => "FIELD(f.priority,'urgent','high','normal','low'), f.due_date ASC",
            'created'  => 'f.created_at DESC',
            default    => 'FIELD(f.status,"pending","in_progress","completed","cancelled"), f.due_date ASC',
        };

        $rows = Database::all(
            "SELECT f.*, a.reference, a.appointment_date, a.title AS appointment_title, a.is_private,
                    v.full_name AS visitor_name, v.organization AS visitor_organization,
                    au.first_name AS assignee_first, au.last_name AS assignee_last
             FROM appointment_followups f
             LEFT JOIN appointments a ON a.id = f.appointment_id
             LEFT JOIN visitors v ON v.id = COALESCE(f.visitor_id, a.visitor_id)
             LEFT JOIN users au ON au.id = f.assigned_to
             WHERE $clause
             ORDER BY $sort
             LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    public static function forAppointment(int $appointmentId): array
    {
        return Database::all(
            'SELECT f.*, au.first_name AS assignee_first, au.last_name AS assignee_last
             FROM appointment_followups f
             LEFT JOIN users au ON au.id = f.assigned_to
             WHERE f.appointment_id = ?
             ORDER BY FIELD(f.status,"pending","in_progress","completed","cancelled"), f.due_date',
            [$appointmentId]
        );
    }

    public static function update(int $id, array $data): array
    {
        $existing = self::find($id);

        if ($existing === null) {
            return ['ok' => false, 'message' => 'That follow-up could not be found.'];
        }

        $update = [
            'task'        => Str::limit((string) ($data['task'] ?? $existing['task']), 250, ''),
            'description' => isset($data['description']) ? Str::limit((string) $data['description'], 4000, '') : $existing['description'],
            'assigned_to' => empty($data['assigned_to']) ? $existing['assigned_to'] : (int) $data['assigned_to'],
            'due_date'    => (string) ($data['due_date'] ?? $existing['due_date']),
            'priority'    => in_array($data['priority'] ?? '', ['low', 'normal', 'high', 'urgent'], true)
                ? (string) $data['priority']
                : (string) $existing['priority'],
            'notes'       => isset($data['notes']) ? Str::limit((string) $data['notes'], 4000, '') : $existing['notes'],
            'updated_at'  => Dates::utcStamp(),
        ];

        Database::update('appointment_followups', $update, 'id = :id', ['id' => $id]);

        AuditService::log(
            'update',
            'Follow-ups',
            sprintf('Updated follow-up "%s".', Str::limit((string) $update['task'], 120)),
            'followup',
            $id,
            $existing,
            $update
        );

        return ['ok' => true, 'message' => 'Follow-up updated.'];
    }

    public static function setStatus(int $id, string $status, ?string $note = null): array
    {
        if (!in_array($status, self::STATUSES, true)) {
            return ['ok' => false, 'message' => 'That is not a valid follow-up status.'];
        }

        $existing = self::find($id);

        if ($existing === null) {
            return ['ok' => false, 'message' => 'That follow-up could not be found.'];
        }

        $update = [
            'status'     => $status,
            'updated_at' => Dates::utcStamp(),
        ];

        if ($status === 'completed') {
            $update['completed_at'] = Dates::utcStamp();
            $update['completed_by'] = Auth::id();
        } else {
            $update['completed_at'] = null;
            $update['completed_by'] = null;
        }

        if ($note !== null && trim($note) !== '') {
            $update['notes'] = trim(((string) $existing['notes'] !== '' ? $existing['notes'] . "\n" : '')
                . Dates::now()->format('j M Y') . ' — ' . Auth::name() . ': ' . trim($note));
        }

        Database::update('appointment_followups', $update, 'id = :id', ['id' => $id]);

        AuditService::log(
            $status === 'completed' ? 'complete' : 'update',
            'Follow-ups',
            sprintf('Marked follow-up "%s" as %s.', Str::limit((string) $existing['task'], 120), str_replace('_', ' ', $status)),
            'followup',
            $id,
            ['status' => $existing['status']],
            ['status' => $status]
        );

        // Tell whoever raised it, if that is not the person closing it.
        if ($status === 'completed'
            && $existing['created_by'] !== null
            && (int) $existing['created_by'] !== Auth::id()) {
            NotificationService::notify(
                (int) $existing['created_by'],
                'followup_completed',
                'A follow-up you raised is complete',
                Str::limit((string) $existing['task'], 150),
                '/follow-ups/' . $id,
                'check-circle',
                'success'
            );
        }

        return ['ok' => true, 'message' => 'Follow-up marked as ' . str_replace('_', ' ', $status) . '.'];
    }

    public static function delete(int $id): array
    {
        $existing = self::find($id);

        if ($existing === null) {
            return ['ok' => false, 'message' => 'That follow-up could not be found.'];
        }

        Database::delete('appointment_followups', 'id = :id', ['id' => $id]);

        AuditService::log(
            'delete',
            'Follow-ups',
            sprintf('Deleted follow-up "%s".', Str::limit((string) $existing['task'], 120)),
            'followup',
            $id,
            $existing,
            null
        );

        return ['ok' => true, 'message' => 'Follow-up deleted.'];
    }

    /** Open tasks due today or earlier, for the dashboard panel. */
    public static function dueNow(int $limit = 6, ?int $assignedTo = null): array
    {
        $bindings = ['today' => Dates::today()];
        $filter   = '';

        if ($assignedTo !== null) {
            $filter               = ' AND f.assigned_to = :assignee';
            $bindings['assignee'] = $assignedTo;
        }

        return Database::all(
            "SELECT f.*, a.reference, a.is_private, v.full_name AS visitor_name,
                    au.first_name AS assignee_first, au.last_name AS assignee_last
             FROM appointment_followups f
             LEFT JOIN appointments a ON a.id = f.appointment_id
             LEFT JOIN visitors v ON v.id = COALESCE(f.visitor_id, a.visitor_id)
             LEFT JOIN users au ON au.id = f.assigned_to
             WHERE f.status IN ('pending','in_progress') AND f.due_date <= :today $filter
             ORDER BY f.due_date ASC, FIELD(f.priority,'urgent','high','normal','low')
             LIMIT " . max(1, $limit),
            $bindings
        );
    }

    public static function counts(?int $assignedTo = null): array
    {
        $bindings = ['today' => Dates::today(), 'today2' => Dates::today()];
        $filter   = '';

        if ($assignedTo !== null) {
            $filter               = ' AND assigned_to = :assignee';
            $bindings['assignee'] = $assignedTo;
        }

        $row = Database::first(
            "SELECT
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END)     AS pending,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END)   AS completed,
                SUM(CASE WHEN status IN ('pending','in_progress') AND due_date < :today THEN 1 ELSE 0 END)  AS overdue,
                SUM(CASE WHEN status IN ('pending','in_progress') AND due_date = :today2 THEN 1 ELSE 0 END) AS due_today
             FROM appointment_followups WHERE 1 = 1 $filter",
            $bindings
        ) ?? [];

        return [
            'pending'     => (int) ($row['pending'] ?? 0),
            'in_progress' => (int) ($row['in_progress'] ?? 0),
            'completed'   => (int) ($row['completed'] ?? 0),
            'overdue'     => (int) ($row['overdue'] ?? 0),
            'due_today'   => (int) ($row['due_today'] ?? 0),
        ];
    }

    /** A task is shown as overdue rather than stored that way. */
    public static function isOverdue(array $followUp): bool
    {
        return in_array((string) $followUp['status'], ['pending', 'in_progress'], true)
            && (string) $followUp['due_date'] < Dates::today();
    }

    public static function displayStatus(array $followUp): string
    {
        return self::isOverdue($followUp) ? 'overdue' : (string) $followUp['status'];
    }
}
