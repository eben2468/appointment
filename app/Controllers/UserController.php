<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Services\AccountService;
use App\Services\AuditService;

final class UserController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): void
    {
        $filters = [];

        foreach (['search', 'role_id', 'status', 'department_id'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        $count  = AccountService::searchUsers($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $this->request->page());
        $result = AccountService::searchUsers($filters, self::PER_PAGE, $meta['offset']);

        $summary = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status = "active") AS active,
                    SUM(status = "suspended") AS suspended,
                    SUM(is_demo = 1) AS demo,
                    SUM(two_factor_enabled = 1) AS two_factor,
                    SUM(locked_until IS NOT NULL AND locked_until > UTC_TIMESTAMP()) AS locked
             FROM users WHERE deleted_at IS NULL'
        ) ?? [];

        $this->view('admin/users/index', [
            'title'       => 'Users',
            'rows'        => $result['rows'],
            'meta'        => $meta,
            'filters'     => $filters,
            'query'       => $filters,
            'roles'       => $this->roles(),
            'departments' => $this->departments(),
            'summary'     => $summary,
        ]);
    }

    public function show(int $id): void
    {
        $user = AccountService::findUser($id);

        if ($user === null) {
            $this->notFound('That user could not be found.');
        }

        $this->view('admin/users/show', [
            'title'      => trim($user['first_name'] . ' ' . $user['last_name']),
            'user'       => $user,
            'activity'   => AccountService::loginActivity($id, 15),
            'audit'      => Database::all(
                'SELECT * FROM audit_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 20',
                [$id]
            ),
            'statistics' => [
                'approved'  => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE approved_by = ?', [$id]),
                'created'   => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE created_by = ?', [$id]),
                'requests'  => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE staff_user_id = ?', [$id]),
                'followups' => (int) Database::value(
                    'SELECT COUNT(*) FROM appointment_followups WHERE assigned_to = ? AND status IN ("pending","in_progress")',
                    [$id]
                ),
                'actions'   => (int) Database::value('SELECT COUNT(*) FROM audit_logs WHERE user_id = ?', [$id]),
            ],
        ]);
    }

    public function create(): void
    {
        $this->view('admin/users/form', [
            'title'       => 'Add a user',
            'user'        => null,
            'roles'       => $this->roles(),
            'departments' => $this->departments(),
        ]);
    }

    public function store(): void
    {
        $data = $this->validate([
            'first_name'    => 'required|string|min:2|max:80',
            'last_name'     => 'required|string|min:2|max:80',
            'email'         => 'required|email|max:190|unique:users,email',
            'username'      => 'nullable|string|max:60|unique:users,username',
            'phone'         => 'nullable|phone|max:40',
            'role_id'       => 'required|integer|exists:roles,id',
            'department_id' => 'nullable|integer|exists:departments,id',
            'job_title'     => 'nullable|string|max:120',
            'status'        => 'required|in:active,suspended,invited',
            'two_factor_enabled' => 'nullable',
            'send_invitation'    => 'nullable',
        ], [
            'first_name' => 'First name',
            'last_name'  => 'Surname',
            'email'      => 'Email address',
            'role_id'    => 'Role',
        ]);

        if (!$this->mayAssignRole((int) $data['role_id'])) {
            $this->back(null, 'You cannot create a user with a role at or above your own level.', '/admin/users/new');

            return;
        }

        $result = AccountService::createUser($data, !empty($data['send_invitation']));

        // Show the temporary password once when no email was sent.
        if (empty($data['send_invitation'])) {
            Session::flashInfo(
                'Temporary password for ' . $data['email'] . ': ' . $result['temporary_password']
                . ' — give it to them directly. It is not shown again.'
            );
        }

        $this->redirect('/admin/users/' . $result['user_id'], $result['message']);
    }

    public function edit(int $id): void
    {
        $user = AccountService::findUser($id);

        if ($user === null) {
            $this->notFound('That user could not be found.');
        }

        if (!$this->mayManage($user)) {
            $this->forbidden('You cannot edit a user whose role is at or above your own level.');
        }

        $this->view('admin/users/form', [
            'title'       => 'Edit ' . trim($user['first_name'] . ' ' . $user['last_name']),
            'user'        => $user,
            'roles'       => $this->roles(),
            'departments' => $this->departments(),
        ]);
    }

    public function update(int $id): void
    {
        $user = AccountService::findUser($id);

        if ($user === null) {
            $this->notFound('That user could not be found.');
        }

        if (!$this->mayManage($user)) {
            $this->forbidden('You cannot edit a user whose role is at or above your own level.');
        }

        $data = $this->validate([
            'first_name'    => 'required|string|min:2|max:80',
            'last_name'     => 'required|string|min:2|max:80',
            'email'         => 'required|email|max:190|unique:users,email,' . $id,
            'username'      => 'nullable|string|max:60|unique:users,username,' . $id,
            'phone'         => 'nullable|phone|max:40',
            'role_id'       => 'required|integer|exists:roles,id',
            'department_id' => 'nullable|integer|exists:departments,id',
            'job_title'     => 'nullable|string|max:120',
            'status'        => 'required|in:active,suspended,invited',
            'two_factor_enabled' => 'nullable',
        ], [
            'first_name' => 'First name',
            'last_name'  => 'Surname',
            'email'      => 'Email address',
            'role_id'    => 'Role',
        ]);

        if (!$this->mayAssignRole((int) $data['role_id'])) {
            $this->back(null, 'You cannot give a user a role at or above your own level.', '/admin/users/' . $id . '/edit');

            return;
        }

        // Guard against an administrator locking themselves out.
        if ($id === Auth::id() && $data['status'] !== 'active') {
            $this->back(null, 'You cannot suspend your own account.', '/admin/users/' . $id . '/edit');

            return;
        }

        if ($id === Auth::id() && (int) $data['role_id'] !== (int) $user['role_id']) {
            $this->back(null, 'You cannot change your own role. Ask another administrator to do it.', '/admin/users/' . $id . '/edit');

            return;
        }

        $result = AccountService::updateUser($id, $data);

        $this->redirect('/admin/users/' . $id, $result['message']);
    }

    public function resetPassword(int $id): void
    {
        $user = AccountService::findUser($id);

        if ($user === null) {
            $this->notFound('That user could not be found.');
        }

        // The super administrator may reset anyone's password, including other
        // administrators; everyone else only for users below their own level.
        if (!Auth::isAdmin() && !$this->mayManage($user)) {
            $this->forbidden('You cannot reset the password of a user at or above your own level.');
        }

        $byEmail = $this->request->boolean('send_email');
        $result  = AccountService::resetUserPassword($id, $byEmail);

        if (!$byEmail && isset($result['temporary_password'])) {
            Session::flashInfo(
                'Temporary password: ' . $result['temporary_password']
                . ' — give it to them directly. It is not shown again.'
            );
        }

        $this->redirect('/admin/users/' . $id, $result['message']);
    }

    public function destroy(int $id): void
    {
        $user = AccountService::findUser($id);

        if ($user === null) {
            $this->notFound('That user could not be found.');
        }

        if ($id === Auth::id()) {
            $this->back(null, 'You cannot remove your own account.', '/admin/users/' . $id);

            return;
        }

        if (!$this->mayManage($user)) {
            $this->forbidden('You cannot remove a user at or above your own level.');
        }

        $result = AccountService::softDelete($id);

        $result['ok']
            ? $this->redirect('/admin/users', $result['message'])
            : $this->back(null, $result['message'], '/admin/users/' . $id);
    }

    /** Sign-in activity across the whole system. */
    public function activity(): void
    {
        $failuresOnly = $this->request->boolean('failures');

        $this->view('admin/users/activity', [
            'title'        => 'Sign-in activity',
            'rows'         => AccountService::recentAttempts(120, $failuresOnly),
            'failuresOnly' => $failuresOnly,
            'summary'      => Database::first(
                'SELECT COUNT(*) AS total,
                        SUM(successful = 1) AS successes,
                        SUM(successful = 0) AS failures
                 FROM login_attempts WHERE created_at >= ?',
                [Dates::utcNow()->modify('-30 days')->format('Y-m-d H:i:s')]
            ) ?? [],
            'lockedOut'    => Database::all(
                'SELECT u.id, u.first_name, u.last_name, u.email, u.locked_until, u.failed_attempts, r.name AS role_name
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.locked_until IS NOT NULL AND u.locked_until > UTC_TIMESTAMP()'
            ),
        ]);
    }

    // ---------------------------------------------------------------- guards

    /**
     * An administrator may only manage users whose role sits strictly below
     * their own, so nobody can quietly promote themselves or edit a peer.
     */
    private function mayManage(array $user): bool
    {
        $me = Auth::user();

        if ($me === null) {
            return false;
        }

        if ((int) $user['id'] === (int) $me['id']) {
            return true;
        }

        return (int) $user['role_level'] > (int) $me['role_level'];
    }

    private function mayAssignRole(int $roleId): bool
    {
        $me = Auth::user();

        if ($me === null) {
            return false;
        }

        $level = Database::value('SELECT level FROM roles WHERE id = ?', [$roleId]);

        if ($level === null) {
            return false;
        }

        // The top-level administrator may assign any role, including their own.
        if ((int) $me['role_level'] <= 10) {
            return true;
        }

        return (int) $level > (int) $me['role_level'];
    }

    private function roles(): array
    {
        return Database::all(
            'SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS user_count
             FROM roles r ORDER BY r.level'
        );
    }

    private function departments(): array
    {
        return Database::all('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name');
    }
}
