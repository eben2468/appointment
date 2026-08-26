<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Path;
use App\Core\Session;
use App\Core\Settings;
use App\Services\AuditService;
use App\Support\Mailer;
use App\Support\Uploads;
use Database\DemoSeeder;

final class SettingsController extends Controller
{
    private const GROUPS = [
        'general'       => ['General', 'The University, the office, and how dates and times are written.', 'landmark'],
        'appointment'   => ['Booking rules', 'Notice periods, durations, buffers and what visitors may do themselves.', 'calendar'],
        'notifications' => ['Notifications', 'Which channels are used, and when reminders go out.', 'bell'],
        'security'      => ['Security', 'Session timeouts, lock-outs and two-step verification.', 'shield'],
    ];

    public function index(string $group = 'general'): void
    {
        if (!isset(self::GROUPS[$group])) {
            $group = 'general';
        }

        $this->view('admin/settings/index', [
            'title'    => 'Settings — ' . self::GROUPS[$group][0],
            'group'    => $group,
            'groups'   => self::GROUPS,
            'settings' => Settings::group($group),
            'meta'     => self::GROUPS[$group],
            'logoUrl'  => Settings::logoUrl(),
            'loginImageUrl' => Settings::loginImageUrl(),
            'loginOverlay'  => Settings::loginImageOverlay(),
            'portalImages'  => Settings::portalImageUrls(),
            'portalSlots'   => Settings::PORTAL_IMAGES,
            'portalOverlay' => Settings::portalHeroOverlay(),
            'demo'     => [
                'users'        => (int) Database::value('SELECT COUNT(*) FROM users WHERE is_demo = 1 AND deleted_at IS NULL'),
                'visitors'     => (int) Database::value('SELECT COUNT(*) FROM visitors WHERE is_demo = 1'),
                'appointments' => (int) Database::value('SELECT COUNT(*) FROM appointments WHERE is_demo = 1'),
            ],
            'mail'     => [
                'driver'  => (string) Env::get('MAIL_DRIVER', 'log'),
                'host'    => (string) Env::get('MAIL_HOST', ''),
                'port'    => Env::int('MAIL_PORT', 0),
                'from'    => (string) Env::get('MAIL_FROM_ADDRESS', ''),
                'sms'     => (string) Env::get('SMS_DRIVER', 'log'),
                'whatsapp'=> (string) Env::get('WHATSAPP_DRIVER', 'log'),
            ],
        ]);
    }

    public function save(): void
    {
        $group = (string) $this->request->input('group', 'general');

        if (!isset(self::GROUPS[$group])) {
            $this->back(null, 'That settings group does not exist.', '/admin/settings');

            return;
        }

        $definitions = Settings::group($group);
        $submitted   = $this->request->array('settings');
        $changes     = [];
        $before      = [];

        foreach ($definitions as $definition) {
            $key  = (string) $definition['key'];
            $type = (string) $definition['type'];

            // Booleans arrive only when ticked, so absence means false.
            if ($type === 'bool') {
                $value = !empty($submitted[$key]) ? '1' : '0';
            } elseif (!array_key_exists($key, $submitted)) {
                continue;
            } else {
                $value = trim((string) $submitted[$key]);
            }

            $problem = $this->validateSetting($key, $type, $value);

            if ($problem !== null) {
                $this->back(null, $problem, '/admin/settings/' . $group);

                return;
            }

            if ((string) $definition['value'] !== $value) {
                $before[$key]  = $definition['value'];
                $changes[$key] = $value;
            }
        }

        if ($changes === []) {
            $this->redirect('/admin/settings/' . $group, 'Nothing had changed.');

            return;
        }

        Settings::putMany($changes);
        Settings::flush();

        AuditService::log(
            'update',
            'Settings',
            sprintf('Changed %d setting(s) in the %s group: %s.',
                count($changes), self::GROUPS[$group][0], implode(', ', array_keys($changes))),
            'settings',
            null,
            $before,
            $changes
        );

        // Reminder timings changed? Say so plainly — existing queues are not rebuilt.
        if (array_intersect(array_keys($changes), ['reminder_first_hours', 'reminder_second_hours',
            'reminder_first_enabled', 'reminder_second_enabled'])) {
            Session::flashInfo(
                'Reminder timings apply to appointments confirmed from now on. Reminders already queued keep their '
                . 'original times.'
            );
        }

        $this->redirect('/admin/settings/' . $group, count($changes) . ' setting(s) saved.');
    }

    /** Sanity checks that a plain "type" cannot express. */
    private function validateSetting(string $key, string $type, string $value): ?string
    {
        if ($type === 'int' && $value !== '' && !ctype_digit(ltrim($value, '-'))) {
            return 'The value for "' . $key . '" must be a whole number.';
        }

        return match ($key) {
            'default_duration' => (int) $value < 5 || (int) $value > 480
                ? 'The default duration must be between 5 and 480 minutes.' : null,
            'buffer_minutes' => (int) $value < 0 || (int) $value > 120
                ? 'The buffer between meetings must be between 0 and 120 minutes.' : null,
            'min_notice_hours' => (int) $value < 0 || (int) $value > 720
                ? 'The minimum notice must be between 0 and 720 hours.' : null,
            'max_advance_days' => (int) $value < 1 || (int) $value > 730
                ? 'The booking window must be between 1 and 730 days.' : null,
            'session_timeout_minutes' => (int) $value < 5 || (int) $value > 480
                ? 'The session timeout must be between 5 and 480 minutes.' : null,
            'max_login_attempts' => (int) $value < 3 || (int) $value > 20
                ? 'Allow between 3 and 20 failed attempts before locking an account.' : null,
            'contact_email' => $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)
                ? 'The office email address is not a valid address.' : null,
            'timezone' => !in_array($value, timezone_identifiers_list(), true)
                ? 'That is not a recognised timezone.' : null,
            'university_name', 'office_name', 'system_name' => trim($value) === ''
                ? 'The ' . str_replace('_', ' ', $key) . ' cannot be empty.' : null,
            default => null,
        };
    }

    public function uploadLogo(): void
    {
        $file = $this->request->file('logo');

        if ($file === null) {
            $this->back(null, 'Please choose an image file.', '/admin/settings/general');

            return;
        }

        $result = Uploads::storeBranding($file, 'university-logo');

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/admin/settings/general');

            return;
        }

        Settings::put('logo_path', $result['path']);
        Settings::flush();

        AuditService::log('update', 'Settings', 'Uploaded a new University logo.', 'settings', null);

        $this->redirect('/admin/settings/general', 'Logo uploaded. It now appears in the interface and on emails.');
    }

    /** The photograph shown behind the sign-in panel. */
    public function uploadLoginImage(): void
    {
        $file = $this->request->file('login_image');

        if ($file === null) {
            $this->back(null, 'Please choose an image file.', '/admin/settings/general');

            return;
        }

        // A photograph, not a mark: bigger allowance, and no SVG.
        $result = Uploads::storeBranding($file, 'login-image', ['jpg', 'jpeg', 'png', 'webp'], 6 * 1024 * 1024);

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/admin/settings/general');

            return;
        }

        Settings::put('login_image_path', $result['path']);
        Settings::flush();

        AuditService::log('update', 'Settings', 'Uploaded a new sign-in image.', 'settings', null);

        $this->redirect('/admin/settings/general', 'Sign-in image uploaded. It now appears behind the sign-in panel.');
    }

    /** How strongly the institutional colour sits over that photograph. */
    public function saveLoginImageOverlay(): void
    {
        $value = $this->request->integer('login_image_overlay', 62);

        if ($value < 0 || $value > 100) {
            $this->back(null, 'The overlay must be between 0 and 100.', '/admin/settings/general');

            return;
        }

        Settings::put('login_image_overlay', (string) $value);
        Settings::flush();

        $this->redirect('/admin/settings/general', 'Sign-in image overlay saved.');
    }

    public function removeLoginImage(): void
    {
        $path = (string) Settings::get('login_image_path', '');

        if ($path !== '') {
            $absolute = Uploads::absolutePath('public/' . ltrim($path, '/'));

            if (is_file($absolute)) {
                @unlink($absolute);
            }
        }

        Settings::put('login_image_path', '');
        Settings::flush();

        AuditService::log('update', 'Settings', 'Removed the sign-in image.', 'settings', null);

        $this->redirect('/admin/settings/general', 'Sign-in image removed.');
    }

    // ------------------------------------------------------- homepage imagery

    /**
     * The public homepage carries up to three photographs — the banner, the
     * panel beside the office's own description, and the closing invitation.
     * One handler serves all three; the slot names the place it goes.
     */
    public function uploadPortalImage(string $slot): void
    {
        $meta = Settings::PORTAL_IMAGES[$slot] ?? null;

        if ($meta === null) {
            $this->back(null, 'That is not one of the homepage images.', '/admin/settings/general');

            return;
        }

        $file = $this->request->file('portal_image');

        if ($file === null) {
            $this->back(null, 'Please choose an image file.', '/admin/settings/general');

            return;
        }

        // Photographs, as on the sign-in screen: a generous allowance, no SVG.
        $result = Uploads::storeBranding($file, $meta[1], ['jpg', 'jpeg', 'png', 'webp'], 6 * 1024 * 1024);

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/admin/settings/general');

            return;
        }

        Settings::put($meta[0], $result['path']);
        Settings::flush();

        AuditService::log('update', 'Settings', sprintf('Uploaded a new homepage image (%s).', $meta[2]), 'settings', null);

        $this->redirect('/admin/settings/general', $meta[2] . ' uploaded. It now appears on the public homepage.');
    }

    public function removePortalImage(string $slot): void
    {
        $meta = Settings::PORTAL_IMAGES[$slot] ?? null;

        if ($meta === null) {
            $this->back(null, 'That is not one of the homepage images.', '/admin/settings/general');

            return;
        }

        $path = (string) Settings::get($meta[0], '');

        if ($path !== '') {
            $absolute = Uploads::absolutePath('public/' . ltrim($path, '/'));

            if (is_file($absolute)) {
                @unlink($absolute);
            }
        }

        Settings::put($meta[0], '');
        Settings::flush();

        AuditService::log('update', 'Settings', sprintf('Removed the homepage image (%s).', $meta[2]), 'settings', null);

        $this->redirect('/admin/settings/general', $meta[2] . ' removed. The drawn artwork returns in its place.');
    }

    /** How strongly the institutional colour sits over the homepage banner. */
    public function savePortalOverlay(): void
    {
        $value = $this->request->integer('portal_hero_overlay', 58);

        if ($value < 0 || $value > 100) {
            $this->back(null, 'The overlay must be between 0 and 100.', '/admin/settings/general');

            return;
        }

        Settings::put('portal_hero_overlay', (string) $value);
        Settings::flush();

        $this->redirect('/admin/settings/general', 'Homepage banner overlay saved.');
    }

    public function testMail(): void
    {
        $data = $this->validate([
            'test_email' => 'required|email|max:190',
        ], ['test_email' => 'Email address']);

        $result = Mailer::sendTest($data['test_email']);

        AuditService::log(
            'test_mail',
            'Settings',
            sprintf('Sent a test message to %s (%s).', $data['test_email'], $result['ok'] ? 'accepted' : 'failed'),
            'settings',
            null
        );

        $this->redirect(
            '/admin/settings/notifications',
            $result['ok'] ? $result['message'] : null,
            $result['ok'] ? null : $result['message']
        );
    }

    public function purgeDemo(): void
    {
        if (!$this->request->boolean('confirm')) {
            $this->back(null, 'Please tick the box to confirm.', '/admin/settings/general');

            return;
        }

        $removed = DemoSeeder::purge();

        $this->redirect(
            '/admin/settings/general',
            sprintf(
                'Demonstration data removed: %d appointment(s), %d visitor(s), %d user(s), %d recurring series.',
                $removed['appointments'], $removed['visitors'], $removed['users'], $removed['recurring']
            )
        );
    }

    /** A read-only picture of the installation, for support. */
    public function diagnostics(): void
    {
        $tables = Database::all(
            'SELECT table_name AS name, table_rows AS rows_estimate,
                    (data_length + index_length) AS bytes
             FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = "BASE TABLE"
             ORDER BY table_name'
        );

        $extensions = [];

        foreach (['pdo_mysql', 'mbstring', 'openssl', 'gd', 'curl', 'fileinfo', 'json', 'zip', 'intl'] as $extension) {
            $extensions[$extension] = extension_loaded($extension);
        }

        $writable = [];

        foreach (['storage', 'storage/logs', 'storage/uploads', 'storage/backups', 'storage/sessions', 'storage/public'] as $dir) {
            $writable[$dir] = is_dir(Path::root($dir)) && is_writable(Path::root($dir));
        }

        $this->view('admin/diagnostics', [
            'title'      => 'Diagnostics',
            'php'        => [
                'version'         => PHP_VERSION,
                'sapi'            => PHP_SAPI,
                'memory_limit'    => ini_get('memory_limit'),
                'max_execution'   => ini_get('max_execution_time'),
                'upload_max'      => ini_get('upload_max_filesize'),
                'post_max'        => ini_get('post_max_size'),
                'display_errors'  => ini_get('display_errors'),
                'timezone'        => date_default_timezone_get(),
            ],
            'extensions' => $extensions,
            'writable'   => $writable,
            'database'   => [
                'server'   => (string) Database::value('SELECT VERSION()'),
                'name'     => (string) Env::get('DB_DATABASE', ''),
                'tables'   => $tables,
                'size'     => (int) array_sum(array_column($tables, 'bytes')),
                'queries'  => Database::queryCount(),
            ],
            'application' => [
                'env'        => (string) Env::get('APP_ENV', 'not set'),
                'debug'      => Env::bool('APP_DEBUG', false),
                'url'        => (string) Env::get('APP_URL', ''),
                'timezone'   => (string) Settings::get('timezone', 'Africa/Accra'),
                'mail'       => (string) Env::get('MAIL_DRIVER', 'log'),
                'sms'        => (string) Env::get('SMS_DRIVER', 'log'),
                'key_set'    => (string) Env::get('APP_KEY', '') !== '',
                'secure_session' => Env::bool('SESSION_SECURE', false),
            ],
            'migrations'  => Migrator::status(),
            'scheduled'   => [
                'reminders_due'   => count(\App\Services\ReminderService::due(500)),
                'reminders_queued'=> count(\App\Services\ReminderService::queued(500)),
                'last_backup'     => \App\Services\BackupService::listBackups()[0] ?? null,
                'audit_entries'   => (int) Database::value('SELECT COUNT(*) FROM audit_logs'),
                'last_audit'      => (string) Database::value('SELECT MAX(created_at) FROM audit_logs', [], ''),
            ],
        ]);
    }
}
