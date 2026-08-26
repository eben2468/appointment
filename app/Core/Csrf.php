<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Per-session CSRF token. Validated on every state-changing request by the
 * kernel, so an individual controller cannot forget to check it.
 */
final class Csrf
{
    private const KEY = '__csrf_token';

    public static function token(): string
    {
        if (!Session::has(self::KEY)) {
            Session::put(self::KEY, bin2hex(random_bytes(32)));
        }

        return (string) Session::get(self::KEY);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }

    public static function check(?string $candidate): bool
    {
        if ($candidate === null || $candidate === '') {
            return false;
        }

        return hash_equals(self::token(), $candidate);
    }

    /** Pull the token from the form body or the X-CSRF-Token header. */
    public static function fromRequest(Request $request): ?string
    {
        $token = $request->input('_token');

        if (!is_string($token) || $token === '') {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }

    public static function rotate(): void
    {
        Session::put(self::KEY, bin2hex(random_bytes(32)));
    }
}
