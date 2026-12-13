<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Session;
use App\Services\AccountService;
use App\Services\NotificationService;
use App\Services\SystemService;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        $this->view('auth/login', ['title' => __('auth.login_title')], 'layouts/auth');
    }

    public function login(Request $request): never
    {
        $data = $this->validate($request, [
            'email' => 'required|email',
            'password' => 'required|min:1',
        ], '/login');

        $result = Auth::attempt((string) $data['email'], (string) $data['password']);
        if (!$result['ok']) {
            Session::withErrors(['email' => $result['error'] ?? __('auth.invalid_credentials')], ['email' => $data['email']]);
            redirect('/login');
        }
        $user = $result['user'];
        Session::forget('intended');

        if (SystemService::emailVerificationRequired() && empty($user['email_verified_at'])) {
            Session::flash('info', __('auth.verify_prompt'));
            redirect('/account/verify');
        }
        $intended = (string) Session::pull('intended', '');
        if ($intended === '' || !str_starts_with($intended, '/') || str_starts_with($intended, '//')) {
            $intended = '/dashboard';
        }
        Session::flash('success', __('auth.welcome_back', ['name' => (string) $user['name']]));
        redirect($intended);
    }

    public function showRegister(): void
    {
        if (!SystemService::registrationOpen()) {
            Session::flash('error', __('auth.registration_closed'));
            redirect('/login');
        }
        $this->view('auth/register', ['title' => __('auth.register_title')], 'layouts/auth');
    }

    public function register(Request $request): never
    {
        if (!SystemService::registrationOpen()) {
            $this->fail(__('auth.registration_closed'), '/login');
        }
        $data = $this->validate($request, [
            'name' => 'required|min:2|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|password|confirmed',
            'terms' => 'required',
        ], '/register');

        $result = AccountService::register(
            (string) $data['name'],
            (string) $data['email'],
            (string) $data['password'],
            (string) $request->input('locale', lang())
        );
        if (!$result['ok']) {
            Session::withErrors(['email' => (string) ($result['error'] ?? __('errors.generic'))], [
                'name' => $data['name'],
                'email' => $data['email'],
            ]);
            redirect('/register');
        }

        $userId = (int) $result['user_id'];
        $verificationRequired = SystemService::emailVerificationRequired();
        if (!$verificationRequired) {
            Database::update('users', ['email_verified_at' => now()], 'id = ?', [$userId]);
        }
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user !== null) {
            Auth::login($user);
        }

        if ($verificationRequired) {
            Session::flash('success', __('auth.register_success'));
            if (!empty($result['verification']['url'])) {
                Session::flash('dev_verify_url', (string) $result['verification']['url']);
            }
            redirect('/account/verify');
        }
        Session::flash('success', __('auth.register_success'));
        redirect('/profile');
    }

    public function logout(): never
    {
        Auth::logout();
        Session::flash('success', __('auth.logged_out'));
        redirect('/');
    }

    public function verifyNotice(): void
    {
        $user = $this->user();
        $this->view('auth/verify', [
            'title' => __('auth.verify_title'),
            'devUrl' => Session::pullFlash('dev_verify_url'),
            'verified' => !empty($user['email_verified_at']),
            'mailConfigured' => Mailer::isConfigured() && !Mailer::devMode(),
        ], 'layouts/auth');
    }

    public function resendVerification(): never
    {
        $userId = $this->userId();
        $result = AccountService::resendVerification($userId);
        if (!$result['ok']) {
            $error = (string) ($result['error'] ?? '');
            $this->fail($error === 'already_verified' ? __('auth.already_verified') : __('auth.resend_failed'), '/account/verify');
        }
        if (!empty($result['verification']['url']) && Mailer::devMode()) {
            Session::flash('dev_verify_url', (string) $result['verification']['url']);
        }
        NotificationService::notifyOnce($userId, 'system', __('auth.verification_resent'), __('auth.check_inbox'), null, 1);
        $this->success(__('auth.resend_success'), '/account/verify');
    }

    public function verify(Request $request, string $token): never
    {
        $result = AccountService::verify($token);
        if (!$result['ok']) {
            $error = (string) ($result['error'] ?? 'invalid_token');
            $message = match ($error) {
                'expired_token' => __('auth.verify_expired'),
                'already_used' => __('auth.verify_used'),
                default => __('auth.verify_invalid'),
            };
            Session::flash('error', $message);
            redirect(auth() !== null ? '/account/verify' : '/login');
        }
        if (Auth::check()) {
            Auth::forget();
            Session::flash('success', __('auth.verified_success'));
            redirect('/dashboard');
        }
        Session::flash('success', __('auth.verified_login'));
        redirect('/login');
    }
}
