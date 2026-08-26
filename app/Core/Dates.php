<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Date/time helper.
 *
 * Storage model:
 *   • Audit/technical timestamps (created_at, sent_at, …) are stored in UTC.
 *   • Appointment dates and times are stored as local wall-clock values for the
 *     office timezone, because "10:00 on 12 June in the VC's office" is what the
 *     Secretary and the visitor both mean — it must not drift.
 * Every conversion between the two goes through this class so nothing anywhere
 * relies on ambiguous server-local time.
 */
final class Dates
{
    private static ?DateTimeZone $tz = null;

    public static function timezone(): DateTimeZone
    {
        if (self::$tz instanceof DateTimeZone) {
            return self::$tz;
        }

        $name = 'Africa/Accra';

        // Settings override the .env default once the database is available.
        try {
            if (class_exists(Settings::class) && Settings::isReady()) {
                $name = (string) Settings::get('timezone', (string) Env::get('APP_TIMEZONE', 'Africa/Accra'));
            } else {
                $name = (string) Env::get('APP_TIMEZONE', 'Africa/Accra');
            }
        } catch (\Throwable) {
            $name = (string) Env::get('APP_TIMEZONE', 'Africa/Accra');
        }

        try {
            return self::$tz = new DateTimeZone($name);
        } catch (\Throwable) {
            return self::$tz = new DateTimeZone('Africa/Accra');
        }
    }

    public static function resetTimezone(): void
    {
        self::$tz = null;
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::timezone());
    }

    public static function utcNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** UTC timestamp string for writing to created_at / updated_at columns. */
    public static function utcStamp(?string $localExpression = null): string
    {
        if ($localExpression === null) {
            return self::utcNow()->format('Y-m-d H:i:s');
        }

        return (new DateTimeImmutable($localExpression, self::timezone()))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    }

    /** Convert a stored UTC timestamp to the office timezone. */
    public static function local(?string $utcStamp): ?DateTimeImmutable
    {
        if ($utcStamp === null || $utcStamp === '' || str_starts_with($utcStamp, '0000')) {
            return null;
        }

        try {
            return (new DateTimeImmutable($utcStamp, new DateTimeZone('UTC')))->setTimezone(self::timezone());
        } catch (\Throwable) {
            return null;
        }
    }

    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    public static function nowTime(): string
    {
        return self::now()->format('H:i:s');
    }

    /** "Monday, 17 August 2026" */
    public static function humanDate(?string $date): string
    {
        if (!$date) {
            return '—';
        }

        try {
            $dt     = new DateTimeImmutable($date, self::timezone());
            $format = self::dateFormat();

            return $dt->format($format);
        } catch (\Throwable) {
            return (string) $date;
        }
    }

    /** "Mon, 17 Aug" — used in dense tables. */
    public static function shortDate(?string $date): string
    {
        if (!$date) {
            return '—';
        }

        try {
            return (new DateTimeImmutable($date, self::timezone()))->format('D, j M Y');
        } catch (\Throwable) {
            return (string) $date;
        }
    }

    /** "10:00 AM" (or 24-hour, per Settings). */
    public static function humanTime(?string $time): string
    {
        if (!$time) {
            return '—';
        }

        try {
            $dt = new DateTimeImmutable('2000-01-01 ' . $time, self::timezone());

            return $dt->format(self::timeFormat());
        } catch (\Throwable) {
            return (string) $time;
        }
    }

    public static function humanRange(?string $start, ?string $end): string
    {
        if (!$start) {
            return '—';
        }

        return $end ? self::humanTime($start) . ' – ' . self::humanTime($end) : self::humanTime($start);
    }

    /** "17 Aug 2026, 10:00 AM" from a stored UTC timestamp. */
    public static function humanStamp(?string $utcStamp): string
    {
        $dt = self::local($utcStamp);

        return $dt === null ? '—' : $dt->format('j M Y, ' . self::timeFormat());
    }

    /** "3 hours ago", "in 2 days" */
    public static function relative(?string $utcStamp): string
    {
        $dt = self::local($utcStamp);
        if ($dt === null) {
            return '—';
        }

        $diff   = self::now()->getTimestamp() - $dt->getTimestamp();
        $future = $diff < 0;
        $diff   = abs($diff);

        $units = [
            [31536000, 'year'],
            [2592000, 'month'],
            [604800, 'week'],
            [86400, 'day'],
            [3600, 'hour'],
            [60, 'minute'],
        ];

        foreach ($units as [$seconds, $label]) {
            if ($diff >= $seconds) {
                $count = (int) floor($diff / $seconds);
                $text  = $count . ' ' . $label . ($count > 1 ? 's' : '');

                return $future ? 'in ' . $text : $text . ' ago';
            }
        }

        return $future ? 'in a moment' : 'just now';
    }

    public static function dateFormat(): string
    {
        $stored = self::settingSafe('date_format', 'l, j F Y');

        return $stored !== '' ? $stored : 'l, j F Y';
    }

    public static function timeFormat(): string
    {
        $stored = self::settingSafe('time_format', 'h:i A');

        return $stored !== '' ? $stored : 'h:i A';
    }

    private static function settingSafe(string $key, string $default): string
    {
        try {
            if (class_exists(Settings::class) && Settings::isReady()) {
                return (string) Settings::get($key, $default);
            }
        } catch (\Throwable) {
            // fall through
        }

        return $default;
    }

    /** Add minutes to a HH:MM[:SS] time, returning HH:MM:SS. */
    public static function addMinutes(string $time, int $minutes): string
    {
        $base = new DateTimeImmutable('2000-01-01 ' . self::normaliseTime($time), new DateTimeZone('UTC'));

        return $base->modify(sprintf('%+d minutes', $minutes))->format('H:i:s');
    }

    public static function minutesBetween(string $start, string $end): int
    {
        $s = self::toMinutes($start);
        $e = self::toMinutes($end);

        return $e >= $s ? $e - $s : ($e + 1440) - $s;
    }

    public static function toMinutes(string $time): int
    {
        $parts = explode(':', self::normaliseTime($time));

        return ((int) ($parts[0] ?? 0)) * 60 + (int) ($parts[1] ?? 0);
    }

    public static function fromMinutes(int $minutes): string
    {
        $minutes = max(0, min(1439, $minutes));

        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    public static function normaliseTime(string $time): string
    {
        $time = trim($time);

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(am|pm)?$/i', $time, $m)) {
            $hour   = (int) $m[1];
            $minute = (int) $m[2];
            $second = (int) ($m[3] ?? 0);
            $mer    = strtolower($m[4] ?? '');

            if ($mer === 'pm' && $hour < 12) {
                $hour += 12;
            } elseif ($mer === 'am' && $hour === 12) {
                $hour = 0;
            }

            return sprintf('%02d:%02d:%02d', min(23, $hour), min(59, $minute), min(59, $second));
        }

        return '00:00:00';
    }

    /** 0 = Sunday … 6 = Saturday, matching availability_rules.day_of_week. */
    public static function dayOfWeek(string $date): int
    {
        return (int) (new DateTimeImmutable($date, self::timezone()))->format('w');
    }

    public static function dayName(int $dayOfWeek): string
    {
        return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$dayOfWeek] ?? '';
    }

    public static function greeting(): string
    {
        $hour = (int) self::now()->format('G');

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default    => 'Good evening',
        };
    }

    public static function isPast(string $date, ?string $time = null): bool
    {
        $stamp = $date . ' ' . ($time !== null ? self::normaliseTime($time) : '23:59:59');

        try {
            return (new DateTimeImmutable($stamp, self::timezone())) < self::now();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date, self::timezone()))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    public static function startOfWeek(string $date): string
    {
        $dt  = new DateTimeImmutable($date, self::timezone());
        $dow = (int) $dt->format('w');

        return $dt->modify('-' . $dow . ' days')->format('Y-m-d');
    }

    public static function startOfMonth(string $date): string
    {
        return (new DateTimeImmutable($date, self::timezone()))->modify('first day of this month')->format('Y-m-d');
    }

    public static function endOfMonth(string $date): string
    {
        return (new DateTimeImmutable($date, self::timezone()))->modify('last day of this month')->format('Y-m-d');
    }

    /** Duration in minutes → "1 hr 30 min" */
    public static function humanDuration(?int $minutes): string
    {
        $minutes = (int) $minutes;
        if ($minutes <= 0) {
            return '—';
        }

        $hours = intdiv($minutes, 60);
        $mins  = $minutes % 60;

        if ($hours === 0) {
            return $mins . ' min';
        }

        return $hours . ' hr' . ($hours > 1 ? 's' : '') . ($mins > 0 ? ' ' . $mins . ' min' : '');
    }
}
