<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Support\Mailer;

/**
 * Sign-in, lock-out, two-step verification, password reset and user accounts.
 *
 * Design notes:
 *   • Failed attempts are counted per account *and* the response time is kept
 *     even for unknown accounts, so the form does not reveal who exists.
 *   • Password recovery always reports success, whether or not the address is
 *     registered.
 *   • Reset tokens are stored as a hash with a separate lookup selector, so a
 *     database leak does not hand over working reset links.
 */
final class AccountService
{
    private const RESET_TTL_MINUTES = 45;
    private const CODE_TTL_MINUTES  = 10;

    // =====================================================================
    // Sign in
    // =====================================================================

    /**
     * @return array{ok:bool,message:string,user?:array,needs_2fa?:bool,must_change_password?:bool}
     */
    public static function attemptLogin(string $identifier, string $password, string $ip, string $userAgent): array
    {
        $identifier = trim($identifier);

        $user = Database::first(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE (LOWER(u.email) = LOWER(?) OR LOWER(u.username) = LOWER(?)) AND u.deleted_at IS NULL',
            [$identifier, $identifier]
        );

        // Always spend a comparable amount of time, so timing does not leak
        // whether the account exists.
        $hash = $user['password_hash'] ?? '$2y$12$usesomesillystringfooooooooooooooooooooooooooooooooooooo';
        $ok   = password_verify($password, $hash);

        if ($user === null) {
            self::recordAttempt($identifier, null, $ip, $userAgent, false, 'Unknown account');

            return ['ok' => false, 'message' => 'Those sign-in details are not correct.'];
        }

        if ($user['status'] === 'suspended') {
            self::recordAttempt($identifier, (int) $user['id'], $ip, $userAgent, false, 'Account suspended');

            return [
                'ok'      => false,
                'message' => 'This account has been suspended. Please contact the system administrator.',
            ];
        }

        // Lock-out window still running?
        if ($user['locked_until'] !== null && $user['locked_until'] > Dates::utcStamp()) {
            $unlockAt = Dates::local((string) $user['locked_until']);
            self::recordAttempt($identifier, (int) $user['id'], $ip, $userAgent, false, 'Account locked');

            return [
                'ok'      => false,
                'message' => 'Too many failed attempts. This account is locked until '
                    . ($unlockAt === null ? 'shortly' : $unlockAt->format('H:i')) . '.',
            ];
        }

        if (!$ok) {
            $attempts   = (int) $user['failed_attempts'] + 1;
            $maxAllowed = max(3, Settings::int('max_login_attempts', 5));
            $update     = ['failed_attempts' => $attempts];
            $reason     = 'Wrong password';

            if ($attempts >= $maxAllowed) {
                $minutes                = max(1, Settings::int('lockout_minutes', 15));
                $update['locked_until'] = Dates::utcNow()->modify('+' . $minutes . ' minutes')->format('Y-m-d H:i:s');
                $update['failed_attempts'] = 0;
                $reason                 = 'Locked after ' . $attempts . ' failed attempts';
            }

            Database::update('users', $update, 'id = :id', ['id' => (int) $user['id']]);
            self::recordAttempt($identifier, (int) $user['id'], $ip, $userAgent, false, $reason);

            $remaining = $maxAllowed - $attempts;

            return [
                'ok'      => false,
                'message' => $remaining > 0 && $remaining <= 2
                    ? sprintf('Those sign-in details are not correct. %d attempt%s left before the account is locked.', $remaining, $remaining === 1 ? '' : 's')
                    : 'Those sign-in details are not correct.',
            ];
        }

        // Correct password. Refresh the hash if the cost has since increased.
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Database::update(
                'users',
                ['password_hash' => password_hash($password, PASSWORD_DEFAULT)],
                'id = :id',
                ['id' => (int) $user['id']]
            );
        }

        self::recordAttempt($identifier, (int) $user['id'], $ip, $userAgent, true, null);

        $needs2fa = (int) $user['two_factor_enabled'] === 1
            || (Settings::bool('require_2fa_admin', false) && $user['role_slug'] === Auth::ROLE_SUPER_ADMIN);

        return [
            'ok'                   => true,
            'message'              => 'Signed in.',
            'user'                 => $user,
            'needs_2fa'            => $needs2fa,
            'must_change_password' => (int) $user['must_change_password'] === 1,
        ];
    }

    private static function recordAttempt(string $identifier, ?int $userId, string $ip, string $userAgent, bool $success, ?string $reason): void
    {
        try {
            Database::insert('login_attempts', [
                'identifier' => Str::limit($identifier, 180, ''),
                'user_id'    => $userId,
                'ip_address' => $ip,
                'user_agent' => Str::limit($userAgent, 480, ''),
                'successful' => $success ? 1 : 0,
                'reason'     => $reason === null ? null : Str::limit($reason, 110, ''),
                'created_at' => Dates::utcStamp(),
            ]);
        } catch (\Throwable) {
            // Never block a sign-in because the log could not be written.
        }
    }

    /** Recent sign-in activity, shown on the profile page. */
    public static function loginActivity(int $userId, int $limit = 15): array
    {
        return Database::all(
            'SELECT * FROM login_attempts WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    public static function recentAttempts(int $limit = 60, bool $failuresOnly = false): array
    {
        $sql = 'SELECT la.*, u.first_name, u.last_name, r.name AS role_name
                FROM login_attempts la
                LEFT JOIN users u ON u.id = la.user_id
                LEFT JOIN roles r ON r.id = u.role_id';

        if ($failuresOnly) {
            $sql .= ' WHERE la.successful = 0';
        }

        return Database::all($sql . ' ORDER BY la.created_at DESC LIMIT ' . max(1, $limit));
    }

    // =====================================================================
    // Two-step verification
    // =====================================================================

    /** Issue a one-time code by email and hold the sign-in in a pending state. */
    public static function beginTwoFactor(array $user): array
    {
        $code = Str::code(6);

        Session::put('2fa_pending_user', (int) $user['id']);
        Session::put('2fa_code_hash', password_hash($code, PASSWORD_DEFAULT));
        Session::put('2fa_expires', time() + (self::CODE_TTL_MINUTES * 60));
        Session::put('2fa_attempts', 0);
        Session::put('2fa_remember', false);

        $result = Mailer::sendTemplate('two_factor_code', (string) $user['email'], trim($user['first_name'] . ' ' . $user['last_name']), [
            'user_name'       => $user['first_name'],
            'code'            => $code,
            'expires_minutes' => (string) self::CODE_TTL_MINUTES,
            'ip_address'      => (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
        ]);

        return [
            'ok'      => true,
            'message' => $result['ok']
                ? 'We have emailed a six-character code to ' . Str::maskEmail((string) $user['email']) . '.'
                : 'A code was generated but the email could not be sent. Check the delivery log or contact IT support.',
        ];
    }

    /** @return array{ok:bool,message:string,user?:array} */
    public static function verifyTwoFactor(string $code): array
    {
        $userId  = Session::get('2fa_pending_user');
        $hash    = Session::get('2fa_code_hash');
        $expires = (int) Session::get('2fa_expires', 0);

        if ($userId === null || $hash === null) {
            return ['ok' => false, 'message' => 'Your sign-in session has expired. Please start again.'];
        }

        if (time() > $expires) {
            self::clearTwoFactor();

            return ['ok' => false, 'message' => 'That code has expired. Please sign in again to get a new one.'];
        }

        $attempts = (int) Session::get('2fa_attempts', 0) + 1;
        Session::put('2fa_attempts', $attempts);

        if ($attempts > 5) {
            self::clearTwoFactor();

            return ['ok' => false, 'message' => 'Too many incorrect codes. Please sign in again.'];
        }

        if (!password_verify(strtoupper(trim($code)), (string) $hash)) {
            return [
                'ok'      => false,
                'message' => 'That code is not correct. ' . (6 - $attempts) . ' attempt(s) remaining.',
            ];
        }

        $user = Database::first(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.deleted_at IS NULL',
            [(int) $userId]
        );

        self::clearTwoFactor();

        if ($user === null || $user['status'] !== 'active') {
            return ['ok' => false, 'message' => 'That account is no longer available.'];
        }

        return ['ok' => true, 'message' => 'Verified.', 'user' => $user];
    }

    public static function clearTwoFactor(): void
    {
        foreach (['2fa_pending_user', '2fa_code_hash', '2fa_expires', '2fa_attempts', '2fa_remember'] as $key) {
            Session::forget($key);
        }
    }

    public static function setTwoFactor(int $userId, bool $enabled): void
    {
        Database::update('users', [
            'two_factor_enabled' => $enabled ? 1 : 0,
            'updated_at'         => Dates::utcStamp(),
        ], 'id = :id', ['id' => $userId]);

        AuditService::log(
            $enabled ? 'enable_2fa' : 'disable_2fa',
            'Security',
            ($enabled ? 'Enabled' : 'Disabled') . ' two-step verification for their own account.',
            'user',
            $userId
        );
    }

    // =====================================================================
    // Password reset
    // =====================================================================

    /**
     * Always returns the same message, whether or not the address exists.
     */
    public static function requestPasswordReset(string $email, string $ip): array
    {
        $neutral = [
            'ok'      => true,
            'message' => 'If that email address belongs to an account, a reset link is on its way. '
                . 'Please check your inbox, including the junk folder.',
        ];

        $user = Database::first(
            'SELECT * FROM users WHERE LOWER(email) = LOWER(?) AND deleted_at IS NULL AND status <> "suspended"',
            [trim($email)]
        );

        if ($user === null) {
            return $neutral;
        }

        // Invalidate any earlier unused link.
        Database::delete('password_resets', 'user_id = :uid AND used_at IS NULL', ['uid' => (int) $user['id']]);

        $selector = bin2hex(random_bytes(12));
        $token    = bin2hex(random_bytes(32));

        Database::insert('password_resets', [
            'user_id'    => (int) $user['id'],
            'selector'   => $selector,
            'token_hash' => hash('sha256', $token),
            'expires_at' => Dates::utcNow()->modify('+' . self::RESET_TTL_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
            'ip_address' => $ip,
            'created_at' => Dates::utcStamp(),
        ]);

        Mailer::sendTemplate('password_reset', (string) $user['email'], trim($user['first_name'] . ' ' . $user['last_name']), [
            'user_name'       => $user['first_name'],
            'reset_link'      => Url::absolute('/reset-password/' . $selector . '/' . $token),
            'expires_minutes' => (string) self::RESET_TTL_MINUTES,
            'ip_address'      => $ip,
        ]);

        AuditService::system(
            'password_reset_request',
            'Security',
            'A password reset link was issued for ' . Str::maskEmail((string) $user['email']) . ' from ' . $ip . '.'
        );

        return $neutral;
    }

    public static function findValidReset(string $selector, string $token): ?array
    {
        $row = Database::first(
            'SELECT pr.*, u.email, u.first_name, u.last_name
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.selector = ? AND pr.used_at IS NULL AND pr.expires_at > UTC_TIMESTAMP()
               AND u.deleted_at IS NULL',
            [$selector]
        );

        if ($row === null || !hash_equals((string) $row['token_hash'], hash('sha256', $token))) {
            return null;
        }

        return $row;
    }

    public static function completePasswordReset(string $selector, string $token, string $newPassword): array
    {
        $reset = self::findValidReset($selector, $token);

        if ($reset === null) {
            return [
                'ok'      => false,
                'message' => 'That reset link is no longer valid. Please request a new one.',
            ];
        }

        Database::transaction(static function () use ($reset, $newPassword): void {
            Database::update('users', [
                'password_hash'        => password_hash($newPassword, PASSWORD_DEFAULT),
                'must_change_password' => 0,
                'failed_attempts'      => 0,
                'locked_until'         => null,
                'password_changed_at'  => Dates::utcStamp(),
                'updated_at'           => Dates::utcStamp(),
            ], 'id = :id', ['id' => (int) $reset['user_id']]);

            Database::update('password_resets', ['used_at' => Dates::utcStamp()], 'id = :id', ['id' => (int) $reset['id']]);

            // Any "remember me" cookie must stop working after a reset.
            Database::delete('remember_tokens', 'user_id = :uid', ['uid' => (int) $reset['user_id']]);
        });

        AuditService::system(
            'password_reset',
            'Security',
            'The password for ' . Str::maskEmail((string) $reset['email']) . ' was reset using an emailed link.'
        );

        return ['ok' => true, 'message' => 'Your password has been changed. You can now sign in.'];
    }

    /** Change your own password while signed in. */
    public static function changeOwnPassword(int $userId, string $current, string $new): array
    {
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);

        if ($user === null) {
            return ['ok' => false, 'message' => 'Your account could not be found.'];
        }

        if (!password_verify($current, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Your current password is not correct.'];
        }

        if (password_verify($new, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Please choose a password you have not used here before.'];
        }

        Database::update('users', [
            'password_hash'        => password_hash($new, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'password_changed_at'  => Dates::utcStamp(),
            'updated_at'           => Dates::utcStamp(),
        ], 'id = :id', ['id' => $userId]);

        // Sign out other devices that were kept in with "remember me".
        Database::delete('remember_tokens', 'user_id = :uid', ['uid' => $userId]);

        AuditService::log('change_password', 'Security', 'Changed their own password.', 'user', $userId);

        return ['ok' => true, 'message' => 'Your password has been updated.'];
    }

    // =====================================================================
    // User administration
    // =====================================================================

    /** @return array{ok:bool,message:string,user_id?:int,temporary_password?:string} */
    public static function createUser(array $data, bool $sendInvitation = true): array
    {
        $temporary = self::generateTemporaryPassword();

        $userId = Database::insert('users', [
            'uuid'                 => Str::uuid(),
            'first_name'           => trim((string) $data['first_name']),
            'last_name'            => trim((string) $data['last_name']),
            'email'                => strtolower(trim((string) $data['email'])),
            'username'             => !empty($data['username']) ? strtolower(trim((string) $data['username'])) : null,
            'phone'                => !empty($data['phone']) ? trim((string) $data['phone']) : null,
            'password_hash'        => password_hash($temporary, PASSWORD_DEFAULT),
            'role_id'              => (int) $data['role_id'],
            'department_id'        => empty($data['department_id']) ? null : (int) $data['department_id'],
            'job_title'            => !empty($data['job_title']) ? trim((string) $data['job_title']) : null,
            'status'               => in_array($data['status'] ?? '', ['active', 'suspended', 'invited'], true) ? (string) $data['status'] : 'active',
            'must_change_password' => 1,
            'two_factor_enabled'   => !empty($data['two_factor_enabled']) ? 1 : 0,
            'is_demo'              => !empty($data['is_demo']) ? 1 : 0,
            'created_at'           => Dates::utcStamp(),
            'updated_at'           => Dates::utcStamp(),
        ]);

        $role = Database::first('SELECT name FROM roles WHERE id = ?', [(int) $data['role_id']]);

        if ($sendInvitation) {
            Mailer::sendTemplate('account_invited', (string) $data['email'], trim($data['first_name'] . ' ' . $data['last_name']), [
                'user_name'          => $data['first_name'],
                'email'              => $data['email'],
                'temporary_password' => $temporary,
                'role_name'          => $role['name'] ?? 'User',
                'login_link'         => Url::absolute('/login'),
            ]);
        }

        AuditService::log(
            'create',
            'Administration',
            sprintf('Created the user account %s %s (%s) with the role %s.',
                $data['first_name'], $data['last_name'], $data['email'], $role['name'] ?? 'unknown'),
            'user',
            $userId
        );

        return [
            'ok'                 => true,
            'message'            => 'Account created' . ($sendInvitation ? ' and the sign-in details have been emailed.' : '.'),
            'user_id'            => $userId,
            'temporary_password' => $temporary,
        ];
    }

    public static function updateUser(int $userId, array $data): array
    {
        $existing = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);

        if ($existing === null) {
            return ['ok' => false, 'message' => 'That user could not be found.'];
        }

        $update = [
            'first_name'    => trim((string) ($data['first_name'] ?? $existing['first_name'])),
            'last_name'     => trim((string) ($data['last_name'] ?? $existing['last_name'])),
            'email'         => strtolower(trim((string) ($data['email'] ?? $existing['email']))),
            'username'      => !empty($data['username']) ? strtolower(trim((string) $data['username'])) : null,
            'phone'         => !empty($data['phone']) ? trim((string) $data['phone']) : null,
            'department_id' => empty($data['department_id']) ? null : (int) $data['department_id'],
            'job_title'     => !empty($data['job_title']) ? trim((string) $data['job_title']) : null,
            'updated_at'    => Dates::utcStamp(),
        ];

        if (!empty($data['role_id'])) {
            $update['role_id'] = (int) $data['role_id'];
        }

        if (isset($data['status']) && in_array($data['status'], ['active', 'suspended', 'invited'], true)) {
            $update['status'] = (string) $data['status'];

            // Unsuspending should also clear a stale lock-out.
            if ($data['status'] === 'active') {
                $update['locked_until']    = null;
                $update['failed_attempts'] = 0;
            }
        }

        if (array_key_exists('two_factor_enabled', $data)) {
            $update['two_factor_enabled'] = !empty($data['two_factor_enabled']) ? 1 : 0;
        }

        Database::update('users', $update, 'id = :id', ['id' => $userId]);

        AuditService::log(
            'update',
            'Administration',
            sprintf('Updated the user account %s %s.', $update['first_name'], $update['last_name']),
            'user',
            $userId,
            $existing,
            $update
        );

        return ['ok' => true, 'message' => 'Account updated.'];
    }

    /** @return array{ok:bool,message:string,temporary_password?:string} */
    public static function resetUserPassword(int $userId, bool $email = true): array
    {
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);

        if ($user === null) {
            return ['ok' => false, 'message' => 'That user could not be found.'];
        }

        $temporary = self::generateTemporaryPassword();

        Database::update('users', [
            'password_hash'        => password_hash($temporary, PASSWORD_DEFAULT),
            'must_change_password' => 1,
            'failed_attempts'      => 0,
            'locked_until'         => null,
            'password_changed_at'  => Dates::utcStamp(),
            'updated_at'           => Dates::utcStamp(),
        ], 'id = :id', ['id' => $userId]);

        Database::delete('remember_tokens', 'user_id = :uid', ['uid' => $userId]);

        $role = Database::first('SELECT name FROM roles WHERE id = ?', [(int) $user['role_id']]);

        if ($email) {
            Mailer::sendTemplate('account_invited', (string) $user['email'], trim($user['first_name'] . ' ' . $user['last_name']), [
                'user_name'          => $user['first_name'],
                'email'              => $user['email'],
                'temporary_password' => $temporary,
                'role_name'          => $role['name'] ?? 'User',
                'login_link'         => Url::absolute('/login'),
            ]);
        }

        AuditService::log(
            'reset_password',
            'Administration',
            sprintf('Reset the password for %s %s.', $user['first_name'], $user['last_name']),
            'user',
            $userId
        );

        return [
            'ok'                 => true,
            'message'            => 'A new temporary password has been set' . ($email ? ' and emailed to the user.' : '.'),
            'temporary_password' => $temporary,
        ];
    }

    public static function softDelete(int $userId): array
    {
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);

        if ($user === null) {
            return ['ok' => false, 'message' => 'That user could not be found.'];
        }

        // Keep at least one administrator who can still sign in.
        $adminCount = (int) Database::value(
            'SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.slug = "super-admin" AND u.status = "active" AND u.deleted_at IS NULL AND u.id <> ?',
            [$userId]
        );

        $role = Database::first('SELECT slug FROM roles WHERE id = ?', [(int) $user['role_id']]);

        if (($role['slug'] ?? '') === 'super-admin' && $adminCount === 0) {
            return [
                'ok'      => false,
                'message' => 'This is the only active administrator. Create another one before removing this account.',
            ];
        }

        Database::update('users', [
            'status'     => 'suspended',
            'deleted_at' => Dates::utcStamp(),
            'updated_at' => Dates::utcStamp(),
            // Free the unique keys so the address can be reused later.
            'email'      => 'deleted-' . $userId . '-' . (string) $user['email'],
            'username'   => null,
        ], 'id = :id', ['id' => $userId]);

        Database::delete('remember_tokens', 'user_id = :uid', ['uid' => $userId]);

        AuditService::log(
            'delete',
            'Administration',
            sprintf('Removed the user account %s %s (%s).', $user['first_name'], $user['last_name'], $user['email']),
            'user',
            $userId,
            $user,
            null
        );

        return ['ok' => true, 'message' => 'Account removed.'];
    }

    /** @return array{rows:array,total:int} */
    public static function searchUsers(array $filters, int $perPage, int $offset): array
    {
        $where    = ['u.deleted_at IS NULL'];
        $bindings = [];

        if (!empty($filters['search'])) {
            $where[]       = '(u.first_name LIKE :q OR u.last_name LIKE :q OR u.email LIKE :q OR u.job_title LIKE :q)';
            $bindings['q'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['role_id'])) {
            $where[]          = 'u.role_id = :role';
            $bindings['role'] = (int) $filters['role_id'];
        }

        if (!empty($filters['status'])) {
            $where[]            = 'u.status = :status';
            $bindings['status'] = $filters['status'];
        }

        if (!empty($filters['department_id'])) {
            $where[]         = 'u.department_id = :dept';
            $bindings['dept'] = (int) $filters['department_id'];
        }

        $clause = implode(' AND ', $where);

        $total = (int) Database::value("SELECT COUNT(*) FROM users u WHERE $clause", $bindings);

        $rows = Database::all(
            "SELECT u.*, r.name AS role_name, r.slug AS role_slug, d.name AS department_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE $clause
             ORDER BY r.level, u.first_name, u.last_name
             LIMIT $perPage OFFSET $offset",
            $bindings
        );

        return ['rows' => $rows, 'total' => $total];
    }

    public static function findUser(int $userId): ?array
    {
        return Database::first(
            'SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.level AS role_level,
                    d.name AS department_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.id = ? AND u.deleted_at IS NULL',
            [$userId]
        );
    }

    /** Readable but strong: two words, digits and a symbol. */
    public static function generateTemporaryPassword(): string
    {
        $words = ['Valley', 'Oyibi', 'Senate', 'Council', 'Campus', 'Harmony', 'Beacon', 'Summit', 'Charter', 'Provost'];

        return $words[random_int(0, count($words) - 1)]
            . '-' . Str::code(4)
            . '-' . random_int(10, 99);
    }
}
