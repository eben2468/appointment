<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Session handling with hardened cookie flags, idle timeout and periodic ID
 * regeneration (protects against fixation and long-lived stolen cookies).
 */
final class Session
{
    private const REGENERATE_EVERY = 300; // seconds

    private static bool $started = false;
    private static ?string $timeoutReason = null;

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            self::$started = true;

            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        $lifetimeMinutes = Env::int('SESSION_LIFETIME', 45);

        session_name((string) Env::get('SESSION_NAME', 'vvu_eams_session'));
        session_set_cookie_params([
            'lifetime' => 0,                       // browser-session cookie
            'path'     => Url::basePath() ?: '/',
            'domain'   => '',
            'secure'   => Env::bool('SESSION_SECURE', false),
            'httponly' => true,
            'samesite' => (string) Env::get('COOKIE_SAMESITE', 'Lax'),
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) ($lifetimeMinutes * 60));

        $dir = Path::storage('sessions');
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }

        session_start();
        self::$started = true;

        // Bind the session to the user agent to blunt simple cookie replay.
        $fingerprint = hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . (string) Env::get('APP_KEY', ''));
        if (!isset($_SESSION['__fingerprint'])) {
            $_SESSION['__fingerprint'] = $fingerprint;
        } elseif (!hash_equals($_SESSION['__fingerprint'], $fingerprint)) {
            self::destroy();
            session_start();
            $_SESSION['__fingerprint'] = $fingerprint;
        }

        // Idle timeout.
        $now = time();
        if (isset($_SESSION['__last_activity'], $_SESSION['user_id'])
            && ($now - (int) $_SESSION['__last_activity']) > $lifetimeMinutes * 60) {
            self::flushUser();
            self::$timeoutReason = 'Your session expired after a period of inactivity. Please sign in again.';
        }
        $_SESSION['__last_activity'] = $now;

        // Periodic ID rotation.
        if (!isset($_SESSION['__created'])) {
            $_SESSION['__created'] = $now;
        } elseif ($now - (int) $_SESSION['__created'] > self::REGENERATE_EVERY) {
            session_regenerate_id(true);
            $_SESSION['__created'] = $now;
        }
    }

    public static function timeoutReason(): ?string
    {
        return self::$timeoutReason;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $value = self::get($key, $default);
        self::forget($key);

        return $value;
    }

    public static function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['__created'] = time();
        }
    }

    /** Clear identity but keep the session container (for flash messages). */
    public static function flushUser(): void
    {
        foreach (['user_id', 'role_slug', 'permissions', '2fa_pending_user', '2fa_verified'] as $key) {
            unset($_SESSION[$key]);
        }
    }

    public static function destroy(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    // ---------------------------------------------------------------- flash

    public static function flash(string $type, string $message): void
    {
        $_SESSION['__flash'][] = ['type' => $type, 'message' => $message];
    }

    public static function flashSuccess(string $message): void
    {
        self::flash('success', $message);
    }

    public static function flashError(string $message): void
    {
        self::flash('error', $message);
    }

    public static function flashInfo(string $message): void
    {
        self::flash('info', $message);
    }

    public static function takeFlashes(): array
    {
        $flashes = $_SESSION['__flash'] ?? [];
        unset($_SESSION['__flash']);

        return $flashes;
    }

    /** Remember submitted input so a failed form can be re-rendered filled in. */
    public static function flashInput(array $input, array $errors = []): void
    {
        unset($input['_token'], $input['password'], $input['password_confirmation'], $input['current_password']);
        $_SESSION['__old_input'] = $input;
        $_SESSION['__errors']    = $errors;
    }

    public static function oldInput(): array
    {
        return $_SESSION['__old_input'] ?? [];
    }

    public static function errors(): array
    {
        return $_SESSION['__errors'] ?? [];
    }

    public static function clearInput(): void
    {
        unset($_SESSION['__old_input'], $_SESSION['__errors']);
    }
}
