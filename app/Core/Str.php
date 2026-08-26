<?php
declare(strict_types=1);

namespace App\Core;

final class Str
{
    public static function slug(string $value, string $separator = '-'): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', $separator, $value) ?? '';

        return trim($value, $separator);
    }

    public static function initials(?string $name, int $count = 2): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '—';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $out   = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
            if (mb_strlen($out) >= $count) {
                break;
            }
        }

        return $out !== '' ? $out : '—';
    }

    public static function limit(?string $value, int $length = 100, string $suffix = '…'): string
    {
        $value = trim((string) $value);

        return mb_strlen($value) <= $length ? $value : rtrim(mb_substr($value, 0, $length)) . $suffix;
    }

    public static function firstName(?string $fullName): string
    {
        $parts = preg_split('/\s+/', trim((string) $fullName)) ?: [];

        return $parts[0] ?? '';
    }

    public static function uuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Human-friendly random code, no ambiguous characters. */
    public static function code(int $length = 6): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out      = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    public static function title(string $value): string
    {
        return ucwords(strtolower(str_replace(['_', '-'], ' ', $value)));
    }

    /** Normalise a phone number for duplicate detection. */
    public static function normalisePhone(?string $phone): string
    {
        return preg_replace('/[^0-9]/', '', (string) $phone) ?? '';
    }

    /**
     * Tidy an address into the form we compare against.
     *
     * trim() only removes ASCII blanks, but an address pasted out of a mail
     * client routinely arrives wrapped in a non-breaking space or a zero-width
     * character, and sometimes with the "mailto:" scheme still attached. Left
     * alone those survive every comparison and the visitor is told, wrongly,
     * that their details do not match.
     */
    public static function normaliseEmail(?string $email): string
    {
        $email = (string) $email;
        $email = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $email) ?? $email;
        $email = preg_replace('/^mailto:/i', '', $email) ?? $email;
        $email = trim($email, '<>');

        return mb_strtolower($email);
    }

    /**
     * Do two addresses reach the same mailbox?
     *
     * Deliberately as forgiving as the telephone comparison, which matches on
     * the last six digits however the number is written. Beyond case and
     * pasted whitespace this accepts subaddress tags (RFC 5233), and — only
     * for Google accounts, where the provider documents them as insignificant
     * — dots in the local part and the googlemail.com alias.
     */
    public static function emailsMatch(?string $a, ?string $b): bool
    {
        $a = self::normaliseEmail($a);
        $b = self::normaliseEmail($b);

        if ($a === '' || $b === '' || !str_contains($a, '@') || !str_contains($b, '@')) {
            return false;
        }

        return $a === $b || self::canonicalEmail($a) === self::canonicalEmail($b);
    }

    /** The mailbox an address resolves to, ignoring insignificant decoration. */
    private static function canonicalEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);

        $plus = strpos($local, '+');
        if ($plus !== false) {
            $local = substr($local, 0, $plus);
        }

        if ($domain === 'googlemail.com') {
            $domain = 'gmail.com';
        }

        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }

        // A tag-only local part would collapse to nothing; keep the original.
        return ($local === '' ? explode('@', $email, 2)[0] : $local) . '@' . $domain;
    }

    public static function maskEmail(?string $email): string
    {
        $email = (string) $email;
        if (!str_contains($email, '@')) {
            return '—';
        }

        [$user, $domain] = explode('@', $email, 2);
        $visible         = mb_substr($user, 0, 2);

        return $visible . str_repeat('•', max(2, mb_strlen($user) - 2)) . '@' . $domain;
    }

    public static function maskPhone(?string $phone): string
    {
        $digits = self::normalisePhone($phone);
        if ($digits === '') {
            return '—';
        }

        return str_repeat('•', max(0, strlen($digits) - 3)) . substr($digits, -3);
    }

    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i     = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return round($value, $i === 0 ? 0 : 1) . ' ' . $units[$i];
    }

    /** Escape for HTML output. Short name because views use it constantly. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
