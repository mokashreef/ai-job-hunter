<?php
declare(strict_types=1);

namespace App\Core;

final class Middleware
{
    public static function handle(string $name, Request $request): void
    {
        $parts = explode(':', $name, 2);
        $type = $parts[0];
        $arg = $parts[1] ?? '';

        switch ($type) {
            case 'auth':
                if (!Auth::check()) {
                    if ($request->expectsJson()) {
                        json_response(['ok' => false, 'error' => __('errors.401')], 401);
                    }
                    Session::set('intended', $request->path());
                    Session::flash('error', __('auth.login_required'));
                    redirect('/login');
                }
                break;

            case 'guest':
                if (Auth::check()) {
                    redirect('/dashboard');
                }
                break;

            case 'admin':
                if (!Auth::check()) {
                    redirect('/login');
                }
                if (!is_admin()) {
                    abort(403);
                }
                break;

            case 'verified':
                if (!Auth::check()) {
                    redirect('/login');
                }
                $user = Auth::user();
                if ($user && empty($user['email_verified_at'])) {
                    if ($request->expectsJson()) {
                        json_response(['ok' => false, 'error' => __('auth.verify_required')], 403);
                    }
                    Session::flash('error', __('auth.verify_required'));
                    redirect('/account/verify');
                }
                break;

            case 'installed':
                if (!Config::isInstalled()) {
                    redirect('/install');
                }
                break;

            case 'throttle':
                [$bucket, $max, $window] = array_pad(explode(',', $arg), 3, '10');
                $key = $bucket . ':' . $request->ip();
                $result = RateLimiter::hit($key, (int) $max, (int) $window);
                if (!$result['allowed']) {
                    if ($request->expectsJson()) {
                        json_response(['ok' => false, 'error' => __('errors.429'), 'retry_after' => $result['retry_after']], 429);
                    }
                    http_response_code(429);
                    header('Retry-After: ' . $result['retry_after']);
                    abort(429);
                }
                break;

            default:
                // Unknown middleware is a programming error; fail closed.
                abort(500, 'Unknown middleware: ' . $name);
        }
    }
}
