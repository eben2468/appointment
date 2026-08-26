<?php
/**
 * ---------------------------------------------------------------------------
 * VVU EAMS — command line console
 *
 * Usage:  php bin/console.php <command> [options]
 *
 * Setup
 *   install                 Create the database, migrate and seed
 *   key:generate            Generate a new APP_KEY
 *   migrate                 Run any pending migrations
 *   migrate:status          Show which migrations have run
 *   migrate:fresh           Drop every table and rebuild (asks for --force)
 *   seed                    Load or refresh the reference data
 *   seed:demo               Load the demonstration data
 *   demo:purge              Remove the demonstration data
 *   admin:create            Create an administrator account
 *
 * Scheduled tasks (point cron or Task Scheduler at these)
 *   reminders:send          Send any reminders that are due
 *   recurring:generate      Top up recurring meeting occurrences
 *   maintenance:run         Everything below, in one call
 *   waitlist:expire         Expire waiting-list entries for past dates
 *   audit:prune             Delete audit entries past the retention period
 *   backup:create           Write a database backup
 *
 * Diagnostics
 *   check                   Report on the environment and configuration
 *   routes                  List every registered route
 *   mail:test <address>     Send a test message
 * ---------------------------------------------------------------------------
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script may only be run from the command line.');
}

$root = dirname(__DIR__);

// Path is needed to tell the autoloader where to look, so it is required first.
require $root . '/app/Core/Autoloader.php';
require $root . '/app/Core/Path.php';

use App\Core\Autoloader;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Path;
use App\Core\Settings;
use App\Core\Str;
use App\Services\AuditService;
use App\Services\RecurrenceService;
use App\Services\ReminderService;
use App\Services\WaitingListService;
use App\Support\Mailer;
use Database\DemoSeeder;
use Database\Seeder;

Path::setRoot($root);
Autoloader::register(Path::app(), Path::database());

Env::load(Path::root('.env'));
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

foreach (['logs', 'sessions', 'cache', 'uploads', 'backups', 'public/branding'] as $dir) {
    Path::ensure(Path::storage($dir));
}

// ---------------------------------------------------------------- output

const C_RESET = "\033[0m";
const C_BOLD  = "\033[1m";
const C_DIM   = "\033[2m";
const C_GREEN = "\033[32m";
const C_RED   = "\033[31m";
const C_AMBER = "\033[33m";
const C_BLUE  = "\033[36m";

function out(string $text = ''): void
{
    echo $text . PHP_EOL;
}

function heading(string $text): void
{
    out();
    out(C_BOLD . $text . C_RESET);
    out(C_DIM . str_repeat('-', min(72, max(20, strlen($text)))) . C_RESET);
}

function ok(string $text): void
{
    out(C_GREEN . '  OK   ' . C_RESET . $text);
}

function warn(string $text): void
{
    out(C_AMBER . '  WARN ' . C_RESET . $text);
}

function fail(string $text): void
{
    out(C_RED . '  FAIL ' . C_RESET . $text);
}

function info(string $text): void
{
    out(C_BLUE . '  ..   ' . C_RESET . $text);
}

function ask(string $question, bool $hidden = false): string
{
    echo $question . ': ';

    if ($hidden && DIRECTORY_SEPARATOR !== '\\') {
        @shell_exec('stty -echo');
        $answer = trim((string) fgets(STDIN));
        @shell_exec('stty echo');
        echo PHP_EOL;

        return $answer;
    }

    return trim((string) fgets(STDIN));
}

function options(array $argv): array
{
    $flags = [];

    foreach (array_slice($argv, 2) as $argument) {
        if (str_starts_with($argument, '--')) {
            $pair = explode('=', substr($argument, 2), 2);
            $flags[$pair[0]] = $pair[1] ?? true;
        } else {
            $flags[] = $argument;
        }
    }

    return $flags;
}

$command = $argv[1] ?? 'help';
$flags   = options($argv);

out();
out(C_BOLD . 'VVU Executive Appointment Management System' . C_RESET);
out(C_DIM . 'Office of the Vice-Chancellor, Valley View University' . C_RESET);

try {
    switch ($command) {

        // =============================================================== setup

        case 'install':
            heading('Installing');

            if (!is_file(Path::root('.env'))) {
                if (is_file(Path::root('.env.example'))) {
                    copy(Path::root('.env.example'), Path::root('.env'));
                    Env::load(Path::root('.env'));
                    warn('Created .env from .env.example — edit the database settings and run install again.');
                    exit(1);
                }

                fail('No .env file found. Copy .env.example to .env and fill in the database details.');
                exit(1);
            }

            if ((string) Env::get('APP_KEY', '') === '') {
                Env::persist(Path::root('.env'), ['APP_KEY' => Str::randomToken(24)]);
                ok('Generated APP_KEY.');
            }

            info('Connecting to the database server…');

            $database = (string) Env::get('DB_DATABASE', 'vvu_eams');
            $pdo      = Database::serverConnection();
            $pdo->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                str_replace('`', '', $database)
            ));
            ok('Database "' . $database . '" is ready.');

            $result = Migrator::migrate();
            foreach ($result['ran'] as $file) {
                ok('Applied ' . $file);
            }
            foreach ($result['skipped'] as $file) {
                out(C_DIM . '  skip ' . $file . C_RESET);
            }
            foreach ($result['changed'] as $file) {
                warn($file . ' has changed since it was applied — review it by hand.');
            }

            Settings::flush();

            $seed = Seeder::run();
            ok(sprintf(
                'Reference data: %d role(s), %d permission(s), %d grant(s), %d categor(ies), %d room(s), %d template(s), %d setting(s).',
                $seed['roles'], $seed['permissions'], $seed['grants'], $seed['categories'],
                $seed['rooms'], $seed['templates'], $seed['settings']
            ));

            $admins = (int) Database::value(
                'SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = "super-admin"'
            );

            if ($admins === 0) {
                warn('No administrator exists yet. Run: php bin/console.php admin:create');
            }

            heading('Done');
            out('  Open the system in a browser, or run "php bin/console.php seed:demo" for demonstration data.');
            break;

        case 'key:generate':
            $key = Str::randomToken(24);
            Env::persist(Path::root('.env'), ['APP_KEY' => $key]);
            heading('Application key');
            ok('New APP_KEY written to .env.');
            warn('Existing sessions have been invalidated; users will need to sign in again.');
            break;

        case 'migrate':
            heading('Migrations');
            $result = Migrator::migrate();

            if ($result['ran'] === []) {
                out('  Nothing to do — the database is already up to date.');
            }

            foreach ($result['ran'] as $file) {
                ok('Applied ' . $file);
            }
            foreach ($result['changed'] as $file) {
                warn($file . ' differs from the version that was applied.');
            }
            break;

        case 'migrate:status':
            heading('Migration status');

            foreach (Migrator::status() as $row) {
                if ($row['ran_at'] === null) {
                    warn(str_pad($row['migration'], 34) . 'pending');
                } else {
                    ok(str_pad($row['migration'], 34) . Dates::humanStamp((string) $row['ran_at']));
                }
            }
            break;

        case 'migrate:fresh':
            heading('Rebuilding the database');

            if (!isset($flags['force'])) {
                fail('This deletes every table and all data. Re-run with --force if you are sure.');
                exit(1);
            }

            $dropped = Migrator::dropAll();
            ok('Dropped ' . $dropped . ' table(s).');

            $result = Migrator::migrate();
            ok('Applied ' . count($result['ran']) . ' migration(s).');

            Settings::flush();
            Seeder::run();
            ok('Reference data loaded.');
            break;

        case 'seed':
            heading('Reference data');
            Settings::flush();
            $seed = Seeder::run();

            foreach ($seed as $label => $count) {
                out(sprintf('  %-14s %s', $label, $count > 0 ? C_GREEN . '+' . $count . C_RESET : C_DIM . 'up to date' . C_RESET));
            }
            break;

        case 'seed:demo':
            heading('Demonstration data');
            $report = DemoSeeder::run();

            foreach ($report as $label => $count) {
                out(sprintf('  %-14s %s', $label, $count > 0 ? C_GREEN . '+' . $count . C_RESET : C_DIM . 'already present' . C_RESET));
            }

            out();
            out('  Demonstration accounts (password ' . C_BOLD . DemoSeeder::DEMO_PASSWORD . C_RESET . '):');

            foreach (Database::all(
                'SELECT u.email, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.is_demo = 1 ORDER BY r.level'
            ) as $row) {
                out(sprintf('    %-34s %s', $row['email'], $row['role']));
            }
            break;

        case 'demo:purge':
            heading('Removing demonstration data');
            $removed = DemoSeeder::purge();

            foreach ($removed as $label => $count) {
                out(sprintf('  %-14s %s', $label, C_GREEN . '-' . $count . C_RESET));
            }
            break;

        case 'admin:create':
            heading('Create an administrator');

            $firstName = ask('  First name');
            $lastName  = ask('  Surname');
            $email     = strtolower(ask('  Email address'));
            $password  = ask('  Password', true);

            if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                fail('A first name, surname and valid email address are required.');
                exit(1);
            }

            $problems = \App\Core\Validator::passwordProblems($password);

            if ($problems !== []) {
                foreach ($problems as $problem) {
                    fail($problem);
                }
                exit(1);
            }

            if (Database::value('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
                fail('An account with that email address already exists.');
                exit(1);
            }

            $roleId = (int) Database::value('SELECT id FROM roles WHERE slug = "super-admin"', [], 0);

            if ($roleId === 0) {
                fail('The super-admin role is missing. Run "php bin/console.php seed" first.');
                exit(1);
            }

            $userId = Database::insert('users', [
                'uuid'                 => Str::uuid(),
                'first_name'           => $firstName,
                'last_name'            => $lastName,
                'email'                => $email,
                'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
                'role_id'              => $roleId,
                'job_title'            => 'System Administrator',
                'status'               => 'active',
                'must_change_password' => 0,
                'password_changed_at'  => Dates::utcStamp(),
                'created_at'           => Dates::utcStamp(),
                'updated_at'           => Dates::utcStamp(),
            ]);

            AuditService::system('create', 'Administration', 'Administrator ' . $email . ' created from the console.');
            ok('Created administrator #' . $userId . ' (' . $email . ').');
            break;

        // ==================================================== scheduled tasks

        case 'reminders:send':
            heading('Sending due reminders');
            $result = ReminderService::process(isset($flags['limit']) ? (int) $flags['limit'] : 50);

            foreach ($result['details'] as $line) {
                out('  ' . $line);
            }

            out();
            ok(sprintf('%d sent, %d skipped, %d failed.', $result['sent'], $result['skipped'], $result['failed']));
            break;

        case 'recurring:generate':
            heading('Generating recurring occurrences');
            $result = RecurrenceService::generateAll();
            ok(sprintf('%d created, %d skipped.', $result['created'], $result['skipped']));
            break;

        case 'waitlist:expire':
            heading('Expiring waiting-list entries');
            ok(WaitingListService::expirePast() . ' entry/entries expired.');
            break;

        case 'audit:prune':
            heading('Pruning the activity log');
            ok(AuditService::prune() . ' entry/entries removed.');
            \App\Core\RateLimiter::prune();
            break;

        case 'backup:create':
            heading('Creating a backup');
            $result = \App\Services\BackupService::create(isset($flags['label']) ? (string) $flags['label'] : null);
            $result['ok'] ? ok($result['message']) : fail($result['message']);
            break;

        case 'maintenance:run':
            heading('Maintenance run');

            $reminders = ReminderService::process(80);
            ok(sprintf('Reminders: %d sent, %d skipped, %d failed.', $reminders['sent'], $reminders['skipped'], $reminders['failed']));

            $recurring = RecurrenceService::generateAll();
            ok(sprintf('Recurring: %d occurrence(s) created.', $recurring['created']));

            ok('Waiting list: ' . WaitingListService::expirePast() . ' expired.');
            ok('Activity log: ' . AuditService::prune() . ' pruned.');
            ok('Rate limits: ' . \App\Core\RateLimiter::prune() . ' cleared.');

            if (isset($flags['backup'])) {
                $backup = \App\Services\BackupService::create('scheduled');
                $backup['ok'] ? ok($backup['message']) : fail($backup['message']);
            }
            break;

        // ======================================================== diagnostics

        case 'check':
            heading('Environment');

            out(sprintf('  %-26s %s', 'PHP version', PHP_VERSION));
            out(sprintf('  %-26s %s', 'Root path', Path::root()));

            foreach (['pdo_mysql', 'mbstring', 'openssl', 'gd', 'curl', 'fileinfo', 'json'] as $extension) {
                extension_loaded($extension)
                    ? ok(str_pad($extension, 20) . 'loaded')
                    : warn(str_pad($extension, 20) . 'missing');
            }

            heading('Writable directories');
            foreach (['storage', 'storage/logs', 'storage/uploads', 'storage/backups', 'storage/sessions'] as $dir) {
                is_writable(Path::root($dir))
                    ? ok(str_pad($dir, 26) . 'writable')
                    : fail(str_pad($dir, 26) . 'NOT writable');
            }

            heading('Configuration');
            out(sprintf('  %-26s %s', 'APP_ENV', (string) Env::get('APP_ENV', 'not set')));
            $debug = Env::bool('APP_DEBUG', false);
            out(sprintf('  %-26s %s', 'APP_DEBUG', $debug ? C_AMBER . 'on' . C_RESET : 'off'));
            out(sprintf('  %-26s %s', 'APP_URL', (string) Env::get('APP_URL', 'not set')));
            out(sprintf('  %-26s %s', 'APP_KEY', (string) Env::get('APP_KEY', '') !== '' ? 'set' : C_RED . 'NOT SET' . C_RESET));
            out(sprintf('  %-26s %s', 'MAIL_DRIVER', (string) Env::get('MAIL_DRIVER', 'log')));

            if ($debug && (string) Env::get('APP_ENV', '') === 'production') {
                warn('APP_DEBUG is on while APP_ENV is production. Turn debug off.');
            }

            heading('Database');
            try {
                out(sprintf('  %-26s %s', 'Server', (string) Database::value('SELECT VERSION()')));
                out(sprintf('  %-26s %s', 'Database', (string) Env::get('DB_DATABASE', '')));

                $tables = (int) Database::value(
                    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
                );
                ok($tables . ' table(s) present.');

                foreach ([
                    'users' => 'Users', 'appointments' => 'Appointments', 'visitors' => 'Visitors',
                    'appointment_categories' => 'Categories', 'meeting_rooms' => 'Rooms',
                    'notification_templates' => 'Templates', 'settings' => 'Settings',
                ] as $table => $label) {
                    if (Database::tableExists($table)) {
                        out(sprintf('  %-26s %d row(s)', $label, (int) Database::value('SELECT COUNT(*) FROM `' . $table . '`')));
                    } else {
                        fail($label . ' table is missing — run migrate.');
                    }
                }

                heading('Scheduled work');
                $due = count(ReminderService::due(500));
                $queued = count(ReminderService::queued(500));
                out(sprintf('  %-26s %d', 'Reminders due now', $due));
                out(sprintf('  %-26s %d', 'Reminders queued', $queued));

                if ($due > 20) {
                    warn('A large backlog suggests the reminders:send task is not running. Check your cron schedule.');
                }
            } catch (\Throwable $e) {
                fail('Database unreachable: ' . $e->getMessage());
            }
            break;

        case 'routes':
            heading('Registered routes');

            $kernel = new \App\Core\Kernel($root);
            // Populate the router without dispatching.
            (function () use ($kernel, $root): void {
                $router = $kernel->router();
                require $root . '/routes/web.php';
                require $root . '/routes/api.php';
            })->call($kernel);

            $routes = $kernel->router()->all();

            usort($routes, static fn (array $a, array $b): int => strcmp($a['pattern'], $b['pattern']));

            foreach ($routes as $route) {
                out(sprintf(
                    '  %-7s %-46s %-42s %s',
                    $route['method'],
                    $route['pattern'],
                    $route['handler'],
                    C_DIM . $route['middleware'] . C_RESET
                ));
            }

            out();
            ok(count($routes) . ' route(s).');
            break;

        case 'mail:test':
            heading('Sending a test message');

            $address = (string) ($flags[0] ?? ask('  Send to'));

            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                fail('That is not a valid email address.');
                exit(1);
            }

            $result = Mailer::sendTest($address);
            $result['ok'] ? ok($result['message']) : fail($result['message']);

            if ((string) Env::get('MAIL_DRIVER', 'log') === 'log') {
                info('The driver is "log": look in storage/logs/mail for the rendered message.');
            }
            break;

        case 'help':
        default:
            heading('Commands');

            $lines = file(__FILE__, FILE_IGNORE_NEW_LINES) ?: [];

            foreach (array_slice($lines, 5, 34) as $line) {
                $clean = ltrim($line, ' *');
                if ($clean === '' || str_starts_with($clean, '/')) {
                    continue;
                }
                out('  ' . $clean);
            }
            break;
    }

    out();
    exit(0);
} catch (\Throwable $e) {
    out();
    fail($e::class . ': ' . $e->getMessage());
    out(C_DIM . '  ' . $e->getFile() . ':' . $e->getLine() . C_RESET);

    if (isset($flags['trace'])) {
        out(C_DIM . $e->getTraceAsString() . C_RESET);
    } else {
        out(C_DIM . '  Re-run with --trace for a stack trace.' . C_RESET);
    }

    out();
    exit(1);
}
