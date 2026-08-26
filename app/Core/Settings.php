<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Database-backed configuration. Loaded once per request and cached in memory.
 * Anything an administrator can change lives here rather than in code.
 */
final class Settings
{
    private static ?array $cache = null;
    private static bool $ready = false;

    public static function boot(): void
    {
        if (self::$cache !== null) {
            return;
        }

        self::$cache = [];

        try {
            if (!Database::tableExists('settings')) {
                return;
            }

            foreach (Database::all('SELECT `key`, `value`, `type` FROM settings') as $row) {
                self::$cache[$row['key']] = self::cast((string) $row['value'], (string) $row['type']);
            }

            self::$ready = true;
        } catch (\Throwable) {
            self::$ready = false;
        }
    }

    public static function isReady(): bool
    {
        if (self::$cache === null) {
            self::boot();
        }

        return self::$ready;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$cache === null) {
            self::boot();
        }

        $value = self::$cache[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, null);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, null);

        if ($value === null) {
            return $default;
        }

        return in_array(is_string($value) ? strtolower($value) : $value, ['1', 'true', 'yes', 'on', true, 1], true);
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            self::boot();
        }

        return self::$cache ?? [];
    }

    public static function group(string $group): array
    {
        return Database::all(
            'SELECT * FROM settings WHERE `group` = ? ORDER BY sort_order, id',
            [$group]
        );
    }

    public static function put(string $key, mixed $value): void
    {
        $stored = is_bool($value) ? ($value ? '1' : '0') : (is_array($value) ? json_encode($value) : (string) $value);

        $exists = Database::value('SELECT COUNT(*) FROM settings WHERE `key` = ?', [$key]);

        if ((int) $exists > 0) {
            Database::update('settings', ['value' => $stored, 'updated_at' => Dates::utcStamp()], '`key` = :k', ['k' => $key]);
        } else {
            Database::insert('settings', [
                'key'        => $key,
                'value'      => $stored,
                'group'      => 'general',
                'type'       => 'string',
                'label'      => Str::title($key),
                'created_at' => Dates::utcStamp(),
                'updated_at' => Dates::utcStamp(),
            ]);
        }

        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }

        if ($key === 'timezone') {
            Dates::resetTimezone();
        }
    }

    public static function putMany(array $pairs): void
    {
        Database::transaction(static function () use ($pairs): void {
            foreach ($pairs as $key => $value) {
                self::put($key, $value);
            }
        });
    }

    public static function flush(): void
    {
        self::$cache = null;
        self::$ready = false;
        Dates::resetTimezone();
    }

    private static function cast(string $value, string $type): mixed
    {
        return match ($type) {
            'int', 'integer' => (int) $value,
            'bool', 'boolean' => in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            'json'  => json_decode($value, true) ?? [],
            default => $value,
        };
    }

    // --------------------------------------------------------- shortcuts

    public static function universityName(): string
    {
        return (string) self::get('university_name', 'Valley View University');
    }

    public static function officeName(): string
    {
        return (string) self::get('office_name', 'Office of the Vice-Chancellor');
    }

    public static function systemName(): string
    {
        return (string) self::get('system_name', 'Executive Appointment Management System');
    }

    /**
     * The public URL of an uploaded branding image, or null when none is set.
     *
     * The stored filename is fixed per slot, so a replacement would otherwise
     * be masked by the browser cache. The file's modification time is added as
     * a query string to force the new one through.
     */
    public static function brandingUrl(string $key): ?string
    {
        $path = (string) self::get($key, '');

        if ($path === '') {
            return null;
        }

        $absolute = Path::storage('public/' . ltrim($path, '/'));

        if (!is_file($absolute)) {
            return null;
        }

        return Url::to('storage/public/' . ltrim($path, '/'), ['v' => (string) (@filemtime($absolute) ?: 0)]);
    }

    public static function logoUrl(): ?string
    {
        return self::brandingUrl('logo_path');
    }

    /**
     * The University's mark for use in email.
     *
     * Returns the file on disk as well as its address, because a message
     * carries the image with it rather than linking to it — see Mailer. The
     * square icon is preferred over the full logo: it is a fraction of the
     * size, and it is the shape the masthead reserves room for. Null when the
     * office has uploaded nothing, and the masthead stands on its type alone.
     *
     * @return array{path:string,url:string,mime:string}|null
     */
    public static function emailLogo(): ?array
    {
        $logo = Path::storage('public/' . ltrim((string) self::get('logo_path', ''), '/'));

        foreach (['branding/apple-touch-icon.png', 'branding/favicon-64.png'] as $candidate) {
            $file = Path::storage('public/' . $candidate);

            // Ignore an icon left over from a logo the office has since replaced.
            if (is_file($file) && (!is_file($logo) || @filemtime($file) >= @filemtime($logo))) {
                return self::logoDescriptor($file, $candidate);
            }
        }

        $path = (string) self::get('logo_path', '');

        if ($path === '' || !is_file($logo)) {
            return null;
        }

        return self::logoDescriptor($logo, 'storage-relative:' . ltrim($path, '/'));
    }

    /** @return array{path:string,url:string,mime:string} */
    private static function logoDescriptor(string $file, string $relative): array
    {
        $relative = str_starts_with($relative, 'storage-relative:')
            ? substr($relative, strlen('storage-relative:'))
            : $relative;

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'         => 'image/gif',
            'svg'         => 'image/svg+xml',
            'webp'        => 'image/webp',
            default       => 'image/png',
        };

        return [
            'path' => $file,
            'url'  => Url::absolute('storage/public/' . $relative, ['v' => (string) (@filemtime($file) ?: 0)]),
            'mime' => $mime,
        ];
    }

    /** The mark's address on its own, for anything that links rather than embeds. */
    public static function emailLogoUrl(): ?string
    {
        return self::emailLogo()['url'] ?? null;
    }

    /**
     * A browser icon derived from the University's logo.
     *
     * The small icons live beside the logo in storage/public/branding. One is
     * used only if it is newer than the logo it was made from: if the office
     * uploads a new logo, a stale icon is ignored rather than leaving the old
     * mark in everybody's browser tab.
     */
    public static function iconUrl(string $file): ?string
    {
        $logoPath = (string) self::get('logo_path', '');

        if ($logoPath === '') {
            return null;
        }

        $logo = Path::storage('public/' . ltrim($logoPath, '/'));
        $icon = Path::storage('public/branding/' . $file);

        if (!is_file($icon) || !is_file($logo)) {
            return null;
        }

        $stamp = (int) (@filemtime($icon) ?: 0);

        if ($stamp < (int) (@filemtime($logo) ?: 0)) {
            return null;
        }

        return Url::to('storage/public/branding/' . $file, ['v' => (string) $stamp]);
    }

    public static function loginImageUrl(): ?string
    {
        return self::brandingUrl('login_image_path');
    }

    /** How strongly the institutional colour is laid over the sign-in photograph. */
    public static function loginImageOverlay(): int
    {
        return max(0, min(100, self::int('login_image_overlay', 62)));
    }

    /**
     * The photographs the public homepage can carry.
     *
     * Each entry is [settings key, stored filename, what the office calls it].
     * All three are optional: with none uploaded the page falls back to its own
     * drawn artwork and gradients, so a fresh installation still looks finished.
     */
    public const PORTAL_IMAGES = [
        'hero'  => ['portal_hero_image',  'portal-hero',  'Homepage banner'],
        'about' => ['portal_about_image', 'portal-about', 'About panel'],
        'cta'   => ['portal_cta_image',   'portal-cta',   'Closing banner'],
    ];

    public static function portalImageUrl(string $slot): ?string
    {
        return isset(self::PORTAL_IMAGES[$slot])
            ? self::brandingUrl(self::PORTAL_IMAGES[$slot][0])
            : null;
    }

    /** Every homepage image at once, keyed by slot, for the page and the admin screen. */
    public static function portalImageUrls(): array
    {
        $out = [];

        foreach (array_keys(self::PORTAL_IMAGES) as $slot) {
            $out[$slot] = self::portalImageUrl($slot);
        }

        return $out;
    }

    /** How strongly the institutional colour sits over the homepage banner. */
    public static function portalHeroOverlay(): int
    {
        return max(0, min(100, self::int('portal_hero_overlay', 58)));
    }
}
