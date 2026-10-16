<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\AuditService;

/**
 * Front-controller kernel: boots the environment, resolves the route, runs
 * middleware and converts every uncaught error into a friendly page.
 */
final class Kernel
{
    private Router $router;
    private Request $request;

    /** Paths that are always reachable, even before installation. */
    private const INSTALL_ALLOWED = ['/install', '/install/step', '/install/run', '/assets'];

    public function __construct(string $rootPath)
    {
        Path::setRoot($rootPath);
        Autoloader::register(Path::app());

        Env::load(Path::root('.env'));

        date_default_timezone_set('UTC'); // storage baseline; display uses Dates::timezone()
        mb_internal_encoding('UTF-8');

        $this->configureErrorHandling();

        if (PHP_SAPI !== 'cli') {
            header_remove('X-Powered-By'); // do not advertise the PHP version
        }

        foreach (['logs', 'sessions', 'cache', 'uploads', 'backups', 'public/branding', 'public/qr'] as $dir) {
            Path::ensure(Path::storage($dir));
        }

        Session::start();

        $this->request = new Request();
        $this->router  = new Router();
    }

    private function configureErrorHandling(): void
    {
        $debug = Env::bool('APP_DEBUG', false);

        ini_set('display_errors', '0');          // never leak stack traces to users
        ini_set('log_errors', '1');
        error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                Logger::error(sprintf('Fatal: %s in %s:%d', $error['message'], $error['file'], $error['line']));
            }
        });
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function run(): void
    {
        try {
            $this->bootApplication();

            require Path::root('routes/web.php');
            require Path::root('routes/api.php');

            $path   = $this->request->path();
            $method = $this->request->method();

            // Guard: force the installer until the database is ready.
            if (!$this->isInstalled() && !$this->isInstallPath($path)) {
                Response::redirect('/install');

                return;
            }

            // Once installed, the installer refuses to run again — for everyone.
            // It rewrites .env, so it must never be reachable on a live system.
            if ($this->isInstalled() && str_starts_with($path, '/install')) {
                $this->renderError(403, 'The installer has been disabled because the system is already installed.');

                return;
            }

            $match = $this->router->match($method, $path);

            if ($match === null) {
                $this->renderError(404, 'The page you are looking for could not be found.');

                return;
            }

            if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                && !in_array('no-csrf', $match['middleware'], true)
                && !Csrf::check(Csrf::fromRequest($this->request))) {
                $this->handleCsrfFailure();

                return;
            }

            foreach ($match['middleware'] as $middleware) {
                if (!$this->runMiddleware($middleware)) {
                    return;
                }
            }

            $this->dispatch($match['handler'], $match['params']);
        } catch (MethodNotAllowedException $e) {
            $this->renderError(405, 'That action is not available on this page.');
        } catch (AuthorizationException $e) {
            $this->renderError(403, $e->getMessage());
        } catch (NotFoundException $e) {
            $this->renderError(404, $e->getMessage());
        } catch (DatabaseUnavailableException $e) {
            Logger::error('Database unavailable: ' . $e->getMessage());
            $this->renderError(
                503,
                'The system cannot reach its database right now. Please try again in a moment, or contact IT support.'
            );
        } catch (\Throwable $e) {
            $reference = Logger::exception($e);
            $this->renderError(
                500,
                'Something went wrong on our side. Please try again.',
                $reference,
                $e
            );
        }
    }

    private function bootApplication(): void
    {
        if ($this->isInstalled()) {
            Settings::boot();
            Auth::attemptRemember();
        }

        View::share('appName', Settings::isReady() ? Settings::systemName() : 'Executive Appointment Management System');
        View::share('universityName', Settings::isReady() ? Settings::universityName() : 'Valley View University');
        View::share('officeName', Settings::isReady() ? Settings::officeName() : 'Office of the Vice-Chancellor');
        View::share('logoUrl', Settings::isReady() ? Settings::logoUrl() : null);
        View::share('loginImageUrl', Settings::isReady() ? Settings::loginImageUrl() : null);
        View::share('currentUser', Auth::user());
        View::share('request', $this->request);

        if ($reason = Session::timeoutReason()) {
            Session::flashInfo($reason);
        }
    }

    private function isInstalled(): bool
    {
        static $installed = null;

        if ($installed !== null) {
            return $installed;
        }

        // The lock file is authoritative. Without it, a database outage would
        // make the system look uninstalled and expose the installer to anyone.
        if (is_file(self::installLock())) {
            return $installed = true;
        }

        if (!is_file(Path::root('.env'))) {
            return $installed = false;
        }

        try {
            $installed = Database::tableExists('users') && Database::tableExists('settings');
        } catch (\Throwable) {
            return $installed = false;
        }

        if ($installed) {
            self::writeInstallLock();
        }

        return $installed;
    }

    public static function installLock(): string
    {
        return Path::storage('installed.lock');
    }

    public static function writeInstallLock(): void
    {
        @file_put_contents(self::installLock(), 'Installed ' . gmdate('c') . PHP_EOL, LOCK_EX);
    }

    private function isInstallPath(string $path): bool
    {
        foreach (self::INSTALL_ALLOWED as $allowed) {
            if ($path === $allowed || str_starts_with($path, $allowed . '/')) {
                return true;
            }
        }

        return false;
    }

    private function handleCsrfFailure(): void
    {
        Logger::warning('CSRF token mismatch', [
            'path' => $this->request->path(),
            'ip'   => $this->request->ip(),
        ]);

        if ($this->request->isAjax()) {
            // 403 rather than the conventional-but-unregistered 419: Apache
            // will not pass an unknown status code through, and Forbidden is
            // the correct standard status for a rejected forged request. The
            // "code" field lets the client tell this apart from a permission
            // failure and prompt the user to sign in again.
            Response::fail(
                'Your session has expired. Please refresh the page and try again.',
                403,
                ['code' => 'csrf']
            );

            return;
        }

        Session::flashError('Your session expired for security reasons. Please try that again.');
        Response::redirect(Auth::check() ? Auth::homePath() : '/login');
    }

    /** @return bool false stops the pipeline (the middleware already responded) */
    private function runMiddleware(string $middleware): bool
    {
        [$name, $argument] = array_pad(explode(':', $middleware, 2), 2, null);

        switch ($name) {
            case 'auth':
                if (Auth::guest()) {
                    if ($this->request->isAjax()) {
                        Response::fail('Please sign in again to continue.', 401);

                        return false;
                    }
                    Session::put('__intended', $this->request->path());
                    Session::flashInfo('Please sign in to continue.');
                    Response::redirect('/login');

                    return false;
                }

                if (Session::has('2fa_pending_user')) {
                    Response::redirect('/login/verify');

                    return false;
                }
                break;

            case 'guest':
                if (Auth::check()) {
                    Response::redirect(Auth::homePath());

                    return false;
                }
                break;

            case 'role':
                $roles = explode(',', (string) $argument);
                if (!Auth::is(...$roles)) {
                    throw new AuthorizationException('This area is restricted to ' . implode(' / ', array_map([Str::class, 'title'], $roles)) . ' users.');
                }
                break;

            case 'can':
                Auth::authorize(...explode(',', (string) $argument));
                break;

            case 'throttle':
                [$max, $window] = array_pad(explode(',', (string) $argument), 2, '60');
                $key            = 'throttle:' . $this->request->path() . ':' . $this->request->ip();
                $result         = RateLimiter::hit($key, (int) $max, (int) $window);

                if (!$result['allowed']) {
                    $message = sprintf(
                        'Too many attempts. Please wait %d second%s and try again.',
                        $result['retry_after'],
                        $result['retry_after'] === 1 ? '' : 's'
                    );

                    if ($this->request->isAjax()) {
                        Response::fail($message, 429);
                    } else {
                        header('Retry-After: ' . $result['retry_after']);
                        $this->renderError(429, $message);
                    }

                    return false;
                }
                break;

            case 'no-csrf':
                break;
        }

        return true;
    }

    private function dispatch(mixed $handler, array $params): void
    {
        if (is_callable($handler) && !is_array($handler)) {
            $handler($this->request, $params);

            return;
        }

        [$class, $method] = $handler;

        if (!class_exists($class)) {
            throw new \RuntimeException('Controller not found: ' . $class);
        }

        $controller = new $class($this->request);

        if (!method_exists($controller, $method)) {
            throw new \RuntimeException('Action not found: ' . $class . '::' . $method);
        }

        // The router has already cast the parameters a route declared as int;
        // everything else stays a string, so an all-digit token is not mangled.
        $controller->{$method}(...array_values($params));
    }

    private function renderError(int $status, string $message, ?string $reference = null, ?\Throwable $e = null): void
    {
        if ($this->request->isAjax()) {
            Response::json([
                'ok'        => false,
                'message'   => $message,
                'reference' => $reference,
            ], $status);

            return;
        }

        $debugDetail = null;
        if ($e !== null && Env::bool('APP_DEBUG', false)) {
            $debugDetail = $e::class . ': ' . $e->getMessage() . "\n"
                . $e->getFile() . ':' . $e->getLine() . "\n\n"
                . $e->getTraceAsString();
        }

        try {
            View::resetSections();
            Response::html(View::render('errors/error', [
                'status'      => $status,
                'message'     => $message,
                'reference'   => $reference,
                'debugDetail' => $debugDetail,
                'flashes'     => [],
            ], 'error'), $status);
        } catch (\Throwable) {
            http_response_code($status);
            echo '<!doctype html><meta charset="utf-8"><title>' . $status . '</title>'
                . '<div style="font:16px/1.6 system-ui;padding:3rem;max-width:40rem;margin:auto">'
                . '<h1 style="font-size:1.4rem">' . $status . '</h1><p>' . Str::e($message) . '</p></div>';
        }
    }
}
