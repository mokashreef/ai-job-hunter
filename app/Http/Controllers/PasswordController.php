<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Mailer;
use App\Core\Request;
use App\Core\Session;
use App\Services\AccountService;

final class PasswordController extends Controller
{
    public function showRequest(): void
    {
        $this->view('auth/password-request', ['title' => __('auth.forgot_title')], 'layouts/auth');
    }

    public function send(Request $request): never
    {
        $data = $this->validate($request, ['email' => 'required|email'], '/password/request');
        $reset = AccountService::createReset((string) $data['email']);
        if ($reset !== null && Mailer::devMode()) {
            // Development only: surface the link because no real email is sent.
            Session::flash('dev_reset_url', $reset['url']);
        }
        // Always the same response, whether or not the account exists.
        Session::flash('success', __('auth.reset_sent'));
        redirect('/password/request');
    }

    public function showReset(Request $request, string $token): void
    {
        $this->view('auth/password-reset', [
            'title' => __('auth.reset_title'),
            'token' => $token,
        ], 'layouts/auth');
    }

    public function reset(Request $request): never
    {
        $data = $this->validate($request, [
            'token' => 'required|min:16',
            'password' => 'required|password|confirmed',
        ], '/password/request');

        $result = AccountService::resetPassword((string) $data['token'], (string) $data['password']);
        if (!$result['ok']) {
            $error = (string) ($result['error'] ?? '');
            $message = match ($error) {
                'expired_token' => __('auth.verify_expired'),
                'already_used' => __('auth.verify_used'),
                default => __('auth.verify_invalid'),
            };
            Session::flash('error', $message);
            redirect('/password/request');
        }
        Session::flash('success', __('auth.password_changed'));
        redirect('/login');
    }
}
