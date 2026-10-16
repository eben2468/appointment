<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Env;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Str;
use App\Services\AccountService;
use App\Services\AuditService;
use Database\DemoSeeder;

final class AuthController extends Controller
{
    // ------------------------------------------------------------- sign in

    public function showLogin(): void
    {
        $this->view('auth/login', [
            'title'        => 'Sign in',
            'demoAccounts' => $this->demoAccounts(),
        ], 'auth');
    }

    public function login(): void
    {
        $data = $this->validate([
            'identifier' => 'required|string|max:190',
            'password'   => 'required|string|max:190',
        ], [
            'identifier' => 'Email address or username',
            'password'   => 'Password',
        ]);

        $result = AccountService::attemptLogin(
            $data['identifier'],
            $data['password'],
            $this->request->ip(),
            $this->request->userAgent()
        );

        if (!$result['ok']) {
            Session::flashInput(['identifier' => $data['identifier']]);
            $this->back($result['message'] === '' ? null : null, $result['message'], '/login');

            return;
        }

        $user = $result['user'];

        // Two-step verification, when the account or the policy requires it.
        if (!empty($result['needs_2fa'])) {
            Session::put('2fa_remember', $this->request->boolean('remember'));
            $issued = AccountService::beginTwoFactor($user);

            Session::flashInfo($issued['message']);
            $this->redirect('/login/verify');

            return;
        }

        $this->completeSignIn($user, $this->request->boolean('remember'), !empty($result['must_change_password']));
    }

    private function completeSignIn(array $user, bool $remember, bool $mustChangePassword): void
    {
        Auth::login($user, $remember);
        Csrf::rotate();

        AuditService::log(
            'login',
            'Security',
            sprintf('Signed in from %s.', $this->request->ip()),
            'user',
            (int) $user['id']
        );

        if ($mustChangePassword) {
            Session::flashInfo('Please choose your own password before continuing.');
            $this->redirect('/password/change');

            return;
        }

        $intended = Session::pull('__intended');
        $target   = is_string($intended) && $intended !== '' && $intended !== '/login'
            ? $intended
            : Auth::homePath($user['role_slug'] ?? null);

        Session::flashSuccess('Welcome back, ' . Str::firstName($user['first_name']) . '.');
        $this->redirect($target);
    }

    // -------------------------------------------------- two-step verification

    public function showVerify(): void
    {
        if (!Session::has('2fa_pending_user')) {
            $this->redirect('/login');

            return;
        }

        $userId = (int) Session::get('2fa_pending_user');
        $email  = (string) Database::value('SELECT email FROM users WHERE id = ?', [$userId], '');

        $this->view('auth/verify', [
            'title'       => 'Two-step verification',
            'maskedEmail' => Str::maskEmail($email),
        ], 'auth');
    }

    public function verify(): void
    {
        if (!Session::has('2fa_pending_user')) {
            $this->redirect('/login');

            return;
        }

        $data = $this->validate([
            'code' => 'required|string|min:4|max:12',
        ], ['code' => 'Verification code']);

        $result = AccountService::verifyTwoFactor($data['code']);

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/login/verify');

            return;
        }

        $remember = (bool) Session::pull('2fa_remember', false);
        $user     = $result['user'];

        $this->completeSignIn($user, $remember, (int) $user['must_change_password'] === 1);
    }

    public function resendCode(): void
    {
        if (!Session::has('2fa_pending_user')) {
            $this->redirect('/login');

            return;
        }

        $userId = (int) Session::get('2fa_pending_user');

        $user = Database::first(
            'SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$userId]
        );

        if ($user === null) {
            AccountService::clearTwoFactor();
            $this->redirect('/login', null, 'That sign-in session is no longer valid.');

            return;
        }

        $issued = AccountService::beginTwoFactor($user);
        $this->back($issued['message'], null, '/login/verify');
    }

    // ------------------------------------------------------------- sign out

    public function logout(): void
    {
        if (Auth::check()) {
            AuditService::log('logout', 'Security', 'Signed out.', 'user', Auth::id());
        }

        Auth::logout();
        Session::start();
        Session::flashInfo('You have been signed out.');

        $this->redirect('/login');
    }

    // ------------------------------------------------------- password reset

    public function showForgot(): void
    {
        $this->view('auth/forgot', ['title' => 'Reset your password'], 'auth');
    }

    public function sendReset(): void
    {
        $data = $this->validate(['email' => 'required|email|max:190'], ['email' => 'Email address']);

        $result = AccountService::requestPasswordReset($data['email'], $this->request->ip());

        // The same message is shown whether or not the address is registered.
        Session::flashSuccess($result['message']);
        $this->redirect('/forgot-password');
    }

    public function showReset(string $selector, string $token): void
    {
        $reset = AccountService::findValidReset($selector, $token);

        if ($reset === null) {
            $this->view('auth/reset-invalid', ['title' => 'Reset link expired'], 'auth');

            return;
        }

        $this->view('auth/reset', [
            'title'    => 'Choose a new password',
            'selector' => $selector,
            'token'    => $token,
            'email'    => Str::maskEmail((string) $reset['email']),
            'name'     => (string) $reset['first_name'],
        ], 'auth');
    }

    public function reset(): void
    {
        $data = $this->validate([
            'selector' => 'required|string|max:40',
            'token'    => 'required|string|max:80',
            'password' => 'required|password|confirmed',
        ], ['password' => 'New password']);

        $result = AccountService::completePasswordReset($data['selector'], $data['token'], $data['password']);

        if (!$result['ok']) {
            $this->redirect('/forgot-password', null, $result['message']);

            return;
        }

        $this->redirect('/login', $result['message']);
    }

    // ------------------------------------------------------------ demo help

    /**
     * The demonstration accounts shown on the sign-in page.
     *
     * Only ever returned for accounts explicitly flagged is_demo, so a real
     * deployment shows nothing here once the demo data has been purged.
     *
     * @return array<int, array{name:string,role:string,email:string,password:string}>
     */
    private function demoAccounts(): array
    {
        // Never advertise credentials on a live server, whatever the flags say.
        if (!in_array(strtolower((string) Env::get('APP_ENV', 'production')), ['local', 'development'], true)) {
            return [];
        }

        try {
            $rows = Database::all(
                'SELECT u.first_name, u.last_name, u.email, r.name AS role_name, r.level
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.is_demo = 1 AND u.status = "active" AND u.deleted_at IS NULL
                 ORDER BY r.level'
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(
            static fn (array $row): array => [
                'name'     => trim($row['first_name'] . ' ' . $row['last_name']),
                'role'     => (string) $row['role_name'],
                'email'    => (string) $row['email'],
                'password' => DemoSeeder::DEMO_PASSWORD,
            ],
            $rows
        );
    }
}
