<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Authentication and authorisation.
 *
 * Permissions are resolved from the database on login and cached in the session
 * with a version stamp, so a role change takes effect on the user's next request
 * rather than requiring a re-login. Every check is server-side: the UI hides
 * things the user cannot do, but the controllers refuse them regardless.
 */
final class Auth
{
    private static ?array $user = null;
    private static ?array $permissions = null;

    public const ROLE_SUPER_ADMIN = 'super-admin';
    public const ROLE_SECRETARY   = 'secretary';
    public const ROLE_VC          = 'vice-chancellor';
    public const ROLE_STAFF       = 'staff';

    // -------------------------------------------------------------- identity

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function guest(): bool
    {
        return !self::check();
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        $id = Session::get('user_id');
        if ($id === null) {
            return null;
        }

        $row = Database::first(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.level AS role_level,
                    d.name AS department_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.id = ? AND u.deleted_at IS NULL',
            [(int) $id]
        );

        if ($row === null || $row['status'] !== 'active') {
            Session::flushUser();

            return null;
        }

        return self::$user = $row;
    }

    public static function name(): string
    {
        $user = self::user();

        return $user === null ? 'Guest' : trim($user['first_name'] . ' ' . $user['last_name']);
    }

    public static function firstName(): string
    {
        $user = self::user();

        return $user === null ? 'Guest' : $user['first_name'];
    }

    public static function role(): ?string
    {
        $user = self::user();

        return $user === null ? null : $user['role_slug'];
    }

    public static function is(string ...$roles): bool
    {
        $role = self::role();

        return $role !== null && in_array($role, $roles, true);
    }

    public static function isAdmin(): bool
    {
        return self::is(self::ROLE_SUPER_ADMIN);
    }

    public static function isSecretary(): bool
    {
        return self::is(self::ROLE_SECRETARY);
    }

    public static function isVc(): bool
    {
        return self::is(self::ROLE_VC);
    }

    public static function isStaff(): bool
    {
        return self::is(self::ROLE_STAFF);
    }

    /** Users who run the office: admin + secretary. */
    public static function isOffice(): bool
    {
        return self::is(self::ROLE_SUPER_ADMIN, self::ROLE_SECRETARY);
    }

    // ---------------------------------------------------------- permissions

    /** @return string[] */
    public static function permissions(): array
    {
        if (self::$permissions !== null) {
            return self::$permissions;
        }

        $user = self::user();
        if ($user === null) {
            return self::$permissions = [];
        }

        $rows = Database::all(
            'SELECT p.slug FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ?',
            [(int) $user['role_id']]
        );

        return self::$permissions = array_column($rows, 'slug');
    }

    public static function can(string ...$permissions): bool
    {
        $granted = self::permissions();

        // Super admin holds every permission implicitly.
        if (self::isAdmin()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if (in_array($permission, $granted, true)) {
                return true;
            }
        }

        return false;
    }

    public static function cannot(string ...$permissions): bool
    {
        return !self::can(...$permissions);
    }

    /** Abort with 403 unless the user holds one of the given permissions. */
    public static function authorize(string ...$permissions): void
    {
        if (!self::can(...$permissions)) {
            throw new AuthorizationException(
                'You do not have permission to perform this action.'
            );
        }
    }

    // ------------------------------------------------------------- lifecycle

    public static function login(array $user, bool $remember = false): void
    {
        Session::regenerate();
        Session::put('user_id', (int) $user['id']);
        Session::put('role_slug', $user['role_slug'] ?? null);
        Session::forget('2fa_pending_user');

        self::$user        = null;
        self::$permissions = null;

        Database::update('users', [
            'last_login_at'   => Dates::utcStamp(),
            'last_login_ip'   => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            'failed_attempts' => 0,
            'locked_until'    => null,
        ], 'id = :id', ['id' => (int) $user['id']]);

        if ($remember) {
            self::issueRememberToken((int) $user['id']);
        }
    }

    public static function logout(): void
    {
        $userId = self::id();

        if ($userId !== null) {
            self::clearRememberToken($userId);
        }

        self::$user        = null;
        self::$permissions = null;
        Session::destroy();
    }

    // -------------------------------------------------------- remember me

    private const REMEMBER_COOKIE = 'vvu_eams_remember';

    public static function issueRememberToken(int $userId): void
    {
        $selector  = bin2hex(random_bytes(9));
        $validator = bin2hex(random_bytes(32));
        $expires   = Dates::utcNow()->modify('+30 days')->format('Y-m-d H:i:s');

        Database::insert('remember_tokens', [
            'user_id'    => $userId,
            'selector'   => $selector,
            'token_hash' => hash('sha256', $validator),
            'expires_at' => $expires,
            'created_at' => Dates::utcStamp(),
        ]);

        setcookie(self::REMEMBER_COOKIE, $selector . ':' . $validator, [
            'expires'  => time() + 2592000,
            'path'     => Url::basePath() ?: '/',
            'secure'   => Env::bool('SESSION_SECURE', false),
            'httponly' => true,
            'samesite' => (string) Env::get('COOKIE_SAMESITE', 'Lax'),
        ]);
    }

    private static function clearRememberToken(int $userId): void
    {
        Database::delete('remember_tokens', 'user_id = :uid', ['uid' => $userId]);

        setcookie(self::REMEMBER_COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => Url::basePath() ?: '/',
            'httponly' => true,
        ]);
    }

    /** Called by the kernel: restore a session from a valid remember cookie. */
    public static function attemptRemember(): void
    {
        if (self::check() || !isset($_COOKIE[self::REMEMBER_COOKIE])) {
            return;
        }

        $parts = explode(':', (string) $_COOKIE[self::REMEMBER_COOKIE], 2);
        if (count($parts) !== 2) {
            return;
        }

        [$selector, $validator] = $parts;

        try {
            $row = Database::first(
                'SELECT rt.*, u.id AS uid, r.slug AS role_slug
                 FROM remember_tokens rt
                 JOIN users u ON u.id = rt.user_id
                 JOIN roles r ON r.id = u.role_id
                 WHERE rt.selector = ? AND rt.expires_at > UTC_TIMESTAMP()
                   AND u.status = "active" AND u.deleted_at IS NULL',
                [$selector]
            );
        } catch (\Throwable) {
            return;
        }

        if ($row === null || !hash_equals((string) $row['token_hash'], hash('sha256', $validator))) {
            return;
        }

        // Single-use: rotate the token on every automatic sign-in.
        Database::delete('remember_tokens', 'id = :id', ['id' => (int) $row['id']]);

        Session::regenerate();
        Session::put('user_id', (int) $row['uid']);
        Session::put('role_slug', $row['role_slug']);
        self::issueRememberToken((int) $row['uid']);
    }

    /** Landing page for each role after sign-in. */
    public static function homePath(?string $role = null): string
    {
        return match ($role ?? self::role()) {
            self::ROLE_SUPER_ADMIN => '/admin',
            self::ROLE_SECRETARY   => '/dashboard',
            self::ROLE_VC          => '/executive',
            self::ROLE_STAFF       => '/my/appointments',
            default                => '/login',
        };
    }
}

final class AuthorizationException extends \RuntimeException
{
}
