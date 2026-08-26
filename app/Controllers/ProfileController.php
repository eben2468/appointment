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

final class ProfileController extends Controller
{
    public function index(): void
    {
        $user = Auth::user();

        $this->view('profile/index', [
            'title'       => 'My profile',
            'user'        => $user,
            'departments' => Database::all('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name'),
            'activity'    => AccountService::loginActivity((int) $user['id'], 8),
            'statistics'  => $this->ownStatistics((int) $user['id']),
        ]);
    }

    public function update(): void
    {
        $userId = (int) Auth::id();

        $data = $this->validate([
            'first_name'    => 'required|string|min:2|max:80',
            'last_name'     => 'required|string|min:2|max:80',
            'phone'         => 'nullable|phone|max:40',
            'job_title'     => 'nullable|string|max:120',
            'department_id' => 'nullable|integer|exists:departments,id',
            'notify_email'  => 'nullable',
            'notify_sms'    => 'nullable',
        ], [
            'first_name' => 'First name',
            'last_name'  => 'Surname',
        ]);

        $before = Auth::user();

        Database::update('users', [
            'first_name'    => $data['first_name'],
            'last_name'     => $data['last_name'],
            'phone'         => $data['phone'] ?? null,
            'job_title'     => $data['job_title'] ?? null,
            'department_id' => empty($data['department_id']) ? null : (int) $data['department_id'],
            'notify_email'  => !empty($data['notify_email']) ? 1 : 0,
            'notify_sms'    => !empty($data['notify_sms']) ? 1 : 0,
            'updated_at'    => Dates::utcStamp(),
        ], 'id = :id', ['id' => $userId]);

        AuditService::log('update', 'Profile', 'Updated their own profile.', 'user', $userId, $before, $data);

        $this->redirect('/profile', 'Your profile has been updated.');
    }

    public function security(): void
    {
        $user = Auth::user();

        $this->view('profile/security', [
            'title'    => 'Password and security',
            'user'     => $user,
            'activity' => AccountService::loginActivity((int) $user['id'], 20),
            'sessions' => (int) Database::value(
                'SELECT COUNT(*) FROM remember_tokens WHERE user_id = ? AND expires_at > UTC_TIMESTAMP()',
                [(int) $user['id']]
            ),
        ]);
    }

    /** Shown when the account is flagged must_change_password. */
    public function forcedChange(): void
    {
        $this->view('profile/change-password', [
            'title'  => 'Choose your password',
            'forced' => true,
        ], 'auth');
    }

    public function changePassword(): void
    {
        $data = $this->validate([
            'current_password' => 'required|string',
            'password'         => 'required|password|confirmed',
        ], [
            'current_password' => 'Current password',
            'password'         => 'New password',
        ]);

        $result = AccountService::changeOwnPassword((int) Auth::id(), $data['current_password'], $data['password']);

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/profile/security');

            return;
        }

        // The user is still signed in; only the stored hash changed.
        Session::regenerate();

        $this->redirect(Auth::homePath(), $result['message']);
    }

    public function toggleTwoFactor(): void
    {
        $enable = $this->request->boolean('enable');

        AccountService::setTwoFactor((int) Auth::id(), $enable);

        $this->redirect(
            '/profile/security',
            $enable
                ? 'Two-step verification is on. From now on you will be emailed a code each time you sign in.'
                : 'Two-step verification is off.'
        );
    }

    /** A user's own footprint in the system. */
    private function ownStatistics(int $userId): array
    {
        return [
            'approved'   => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE approved_by = ?', [$userId]),
            'created'    => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE created_by = ?', [$userId]),
            'notes'      => (int) Database::value('SELECT COUNT(*) FROM appointment_notes WHERE user_id = ?', [$userId]),
            'checkins'   => (int) Database::value('SELECT COUNT(*) FROM check_ins WHERE checked_in_by = ?', [$userId]),
            'followups'  => (int) Database::value(
                'SELECT COUNT(*) FROM appointment_followups WHERE assigned_to = ? AND status IN ("pending","in_progress")',
                [$userId]
            ),
            'actions'    => (int) Database::value('SELECT COUNT(*) FROM audit_logs WHERE user_id = ?', [$userId]),
        ];
    }
}
