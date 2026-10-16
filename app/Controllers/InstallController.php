<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Path;
use App\Core\Response;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Validator;
use App\Services\AuditService;
use App\Support\Ui;
use Database\DemoSeeder;
use Database\Seeder;

/**
 * Web installer.
 *
 * Checks the environment, writes .env, creates the database, runs the
 * migrations, seeds the reference data and creates the first administrator —
 * then locks itself out (the kernel refuses /install once users and settings
 * exist).
 */
final class InstallController extends Controller
{
    public function index(): void
    {
        $this->view('install/index', [
            'title'   => 'Install the appointment system',
            'checks'  => $this->environmentChecks(),
            'guessed' => [
                'db_host'     => (string) Env::get('DB_HOST', '127.0.0.1'),
                'db_port'     => (string) Env::int('DB_PORT', 3306),
                'db_database' => (string) Env::get('DB_DATABASE', 'vvu_eams'),
                'db_username' => (string) Env::get('DB_USERNAME', 'root'),
                'app_url'     => $this->guessAppUrl(),
            ],
        ], 'error');
    }

    public function run(): void
    {
        $checks = $this->environmentChecks();

        foreach ($checks as $check) {
            if ($check['required'] && !$check['ok']) {
                $this->fail('The server does not meet a requirement: ' . $check['label'] . '. ' . $check['hint']);

                return;
            }
        }

        $data = $this->validate([
            'db_host'      => 'required|string|max:120',
            'db_port'      => 'required|integer|between:1,65535',
            'db_database'  => 'required|string|max:64|regex:/^[A-Za-z0-9_]+$/',
            'db_username'  => 'required|string|max:64',
            'db_password'  => 'nullable|string|max:190',
            'app_url'      => 'required|url|max:190',
            'timezone'     => 'required|string|max:60',
            'first_name'   => 'required|string|max:80',
            'last_name'    => 'required|string|max:80',
            'admin_email'  => 'required|email|max:190',
            'admin_password' => 'required|password|confirmed',
            'seed_demo'    => 'nullable',
        ], [
            'db_database'    => 'Database name',
            'admin_email'    => 'Administrator email',
            'admin_password' => 'Administrator password',
        ]);

        // --- 1. connect and create the database ---------------------------
        try {
            $pdo = Database::serverConnection([
                'host'     => $data['db_host'],
                'port'     => (int) $data['db_port'],
                'username' => $data['db_username'],
                'password' => $data['db_password'] ?? '',
            ]);

            $pdo->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                str_replace('`', '', $data['db_database'])
            ));
        } catch (\Throwable $e) {
            $this->fail('The database could not be reached: ' . $e->getMessage()
                . ' Check the host, port, username and password.');

            return;
        }

        // --- 2. write .env -------------------------------------------------
        $envPath = Path::root('.env');

        if (!is_file($envPath)) {
            $example = Path::root('.env.example');

            if (is_file($example)) {
                @copy($example, $envPath);
            } else {
                @file_put_contents($envPath, "# VVU EAMS environment\n");
            }
        }

        if (!is_writable($envPath)) {
            $this->fail('The .env file is not writable. Grant write permission to ' . $envPath . ' and try again.');

            return;
        }

        Env::persist($envPath, [
            'APP_NAME'      => 'Executive Appointment Management System',
            'APP_ENV'       => 'production',
            'APP_DEBUG'     => 'false',
            'APP_URL'       => rtrim($data['app_url'], '/'),
            'APP_KEY'       => Str::randomToken(24),
            'APP_TIMEZONE'  => $data['timezone'],
            'DB_HOST'       => $data['db_host'],
            'DB_PORT'       => $data['db_port'],
            'DB_DATABASE'   => $data['db_database'],
            'DB_USERNAME'   => $data['db_username'],
            'DB_PASSWORD'   => $data['db_password'] ?? '',
            'MAIL_DRIVER'   => 'log',
            'MAIL_FROM_ADDRESS' => $data['admin_email'],
        ]);

        // --- 3. migrate and seed ------------------------------------------
        try {
            $migration = Migrator::migrate();
            Settings::flush();
            $seed = Seeder::run();
        } catch (\Throwable $e) {
            $this->fail('The database structure could not be created: ' . $e->getMessage());

            return;
        }

        // --- 4. create the administrator -----------------------------------
        try {
            $roleId = (int) Database::value('SELECT id FROM roles WHERE slug = "super-admin"');

            if ($roleId === 0) {
                throw new \RuntimeException('The super-admin role is missing after seeding.');
            }

            $existing = Database::value('SELECT id FROM users WHERE email = ?', [strtolower($data['admin_email'])]);

            if ($existing === null) {
                Database::insert('users', [
                    'uuid'                 => Str::uuid(),
                    'first_name'           => $data['first_name'],
                    'last_name'            => $data['last_name'],
                    'email'                => strtolower($data['admin_email']),
                    'username'             => null,
                    'password_hash'        => password_hash($data['admin_password'], PASSWORD_DEFAULT),
                    'role_id'              => $roleId,
                    'job_title'            => 'System Administrator',
                    'status'               => 'active',
                    'must_change_password' => 0,
                    'password_changed_at'  => Dates::utcStamp(),
                    'created_at'           => Dates::utcStamp(),
                    'updated_at'           => Dates::utcStamp(),
                ]);
            }

            Settings::put('timezone', $data['timezone']);
        } catch (\Throwable $e) {
            $this->fail('The administrator account could not be created: ' . $e->getMessage());

            return;
        }

        // --- 5. optional demonstration data --------------------------------
        $demo = null;

        if (!empty($data['seed_demo'])) {
            try {
                $demo = DemoSeeder::run();
            } catch (\Throwable $e) {
                // Not fatal — the system is installed either way.
                $demo = ['error' => $e->getMessage()];
            }
        }

        \App\Core\Kernel::writeInstallLock();

        AuditService::system(
            'install',
            'Administration',
            sprintf('System installed. %d migration(s) applied; reference data seeded.', count($migration['ran']))
        );

        $this->json([
            'ok'       => true,
            'message'  => 'Installation complete.',
            'redirect' => \App\Core\Url::to('/login'),
            'summary'  => [
                'migrations' => $migration['ran'],
                'seed'       => $seed,
                'demo'       => $demo,
            ],
        ]);
    }

    /** @return array<int, array{label:string,ok:bool,value:string,hint:string,required:bool}> */
    private function environmentChecks(): array
    {
        $writable = static function (string $path): bool {
            Path::ensure($path);

            return is_dir($path) && is_writable($path);
        };

        $checks = [
            [
                'label'    => 'PHP 8.2 or newer',
                'ok'       => PHP_VERSION_ID >= 80200,
                'value'    => PHP_VERSION,
                'hint'     => 'Switch the site to PHP 8.2 or later in your hosting control panel.',
                'required' => true,
            ],
            [
                'label'    => 'PDO MySQL driver',
                'ok'       => extension_loaded('pdo_mysql'),
                'value'    => extension_loaded('pdo_mysql') ? 'Available' : 'Missing',
                'hint'     => 'Enable the pdo_mysql extension in php.ini.',
                'required' => true,
            ],
            [
                'label'    => 'Multibyte string support',
                'ok'       => extension_loaded('mbstring'),
                'value'    => extension_loaded('mbstring') ? 'Available' : 'Missing',
                'hint'     => 'Enable the mbstring extension in php.ini.',
                'required' => true,
            ],
            [
                'label'    => 'OpenSSL',
                'ok'       => extension_loaded('openssl'),
                'value'    => extension_loaded('openssl') ? 'Available' : 'Missing',
                'hint'     => 'Needed for encrypted SMTP. Enable the openssl extension.',
                'required' => true,
            ],
            [
                'label'    => 'GD image library',
                'ok'       => extension_loaded('gd'),
                'value'    => extension_loaded('gd') ? 'Available' : 'Missing',
                'hint'     => 'Needed to draw QR codes as images. Enable the gd extension.',
                'required' => false,
            ],
            [
                'label'    => 'File information (finfo)',
                'ok'       => function_exists('finfo_open'),
                'value'    => function_exists('finfo_open') ? 'Available' : 'Missing',
                'hint'     => 'Needed to verify the true type of uploaded files.',
                'required' => false,
            ],
            [
                'label'    => 'storage/ is writable',
                'ok'       => $writable(Path::storage()),
                'value'    => $writable(Path::storage()) ? 'Writable' : 'Not writable',
                'hint'     => 'Give the web server write permission to the storage directory (0775).',
                'required' => true,
            ],
            [
                'label'    => '.env can be written',
                'ok'       => is_writable(Path::root('.env')) || is_writable(Path::root()),
                'value'    => is_file(Path::root('.env'))
                    ? (is_writable(Path::root('.env')) ? 'Writable' : 'Not writable')
                    : (is_writable(Path::root()) ? 'Can be created' : 'Cannot be created'),
                'hint'     => 'The installer needs to save your database details to .env.',
                'required' => true,
            ],
            [
                'label'    => 'URL rewriting',
                'ok'       => !function_exists('apache_get_modules') || in_array('mod_rewrite', (array) apache_get_modules(), true),
                'value'    => function_exists('apache_get_modules')
                    ? (in_array('mod_rewrite', (array) apache_get_modules(), true) ? 'mod_rewrite enabled' : 'mod_rewrite missing')
                    : 'Cannot be detected',
                'hint'     => 'Enable mod_rewrite so friendly URLs work. On nginx, see docs/DEPLOYMENT.md.',
                'required' => false,
            ],
        ];

        return $checks;
    }

    private function guessAppUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $scheme . '://' . $host . \App\Core\Url::basePath();
    }
}
