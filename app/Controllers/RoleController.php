<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Services\AuditService;

/**
 * Roles and permissions.
 *
 * The permission list is the same one the controllers check, so what is ticked
 * here is exactly what a user can do. The super-admin role is deliberately not
 * editable — it holds every permission implicitly, which is what stops an
 * administrator from accidentally locking everybody out of the system.
 */
final class RoleController extends Controller
{
    public function index(): void
    {
        $roles = Database::all(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
             FROM roles r ORDER BY r.level'
        );

        $totalPermissions = (int) Database::value('SELECT COUNT(*) FROM permissions');

        $this->view('admin/roles/index', [
            'title'            => 'Roles and permissions',
            'roles'            => $roles,
            'totalPermissions' => $totalPermissions,
            'modules'          => $this->permissionsByModule(),
        ]);
    }

    public function edit(int $id): void
    {
        $role = Database::first('SELECT * FROM roles WHERE id = ?', [$id]);

        if ($role === null) {
            $this->notFound('That role could not be found.');
        }

        $granted = array_map(
            'intval',
            array_column(
                Database::all('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$id]),
                'permission_id'
            )
        );

        $this->view('admin/roles/edit', [
            'title'     => 'Permissions for ' . $role['name'],
            'role'      => $role,
            'modules'   => $this->permissionsByModule(),
            'granted'   => $granted,
            'isSuper'   => (string) $role['slug'] === Auth::ROLE_SUPER_ADMIN,
            'userCount' => (int) Database::value(
                'SELECT COUNT(*) FROM users WHERE role_id = ? AND deleted_at IS NULL',
                [$id]
            ),
            'users'     => Database::all(
                'SELECT id, first_name, last_name, email, status FROM users
                 WHERE role_id = ? AND deleted_at IS NULL ORDER BY first_name LIMIT 12',
                [$id]
            ),
        ]);
    }

    public function update(int $id): void
    {
        $role = Database::first('SELECT * FROM roles WHERE id = ?', [$id]);

        if ($role === null) {
            $this->notFound('That role could not be found.');
        }

        if ((string) $role['slug'] === Auth::ROLE_SUPER_ADMIN) {
            $this->back(
                null,
                'The Super Administrator role always holds every permission. That cannot be changed, so that the '
                . 'system can never be locked out of its own administration.',
                '/admin/roles/' . $id
            );

            return;
        }

        $data = $this->validate([
            'name'        => 'required|string|min:3|max:100',
            'description' => 'nullable|string|max:250',
        ], ['name' => 'Role name']);

        $selected = array_map('intval', $this->request->array('permissions'));

        $valid = array_map(
            'intval',
            array_column(Database::all('SELECT id FROM permissions'), 'id')
        );

        $selected = array_values(array_intersect($selected, $valid));

        $before = array_map(
            'intval',
            array_column(
                Database::all('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$id]),
                'permission_id'
            )
        );

        Database::transaction(static function () use ($id, $selected, $data): void {
            Database::update('roles', [
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
                'updated_at'  => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            Database::delete('role_permissions', 'role_id = :rid', ['rid' => $id]);

            foreach ($selected as $permissionId) {
                Database::insert('role_permissions', [
                    'role_id'       => $id,
                    'permission_id' => $permissionId,
                ]);
            }
        });

        $added   = count(array_diff($selected, $before));
        $removed = count(array_diff($before, $selected));

        AuditService::log(
            'update',
            'Roles',
            sprintf('Changed the permissions for the "%s" role: %d granted, %d withdrawn (now %d in total).',
                $role['name'], $added, $removed, count($selected)),
            'role',
            $id,
            ['permissions' => count($before)],
            ['permissions' => count($selected)]
        );

        $this->redirect(
            '/admin/roles/' . $id,
            sprintf('Permissions saved. %d granted, %d withdrawn. Users with this role see the change on their next page.',
                $added, $removed)
        );
    }

    /** @return array<string, array> permissions grouped by module */
    private function permissionsByModule(): array
    {
        $rows    = Database::all('SELECT * FROM permissions ORDER BY module, name');
        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(string) $row['module']][] = $row;
        }

        return $grouped;
    }
}
