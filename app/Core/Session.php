<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }
        session_name('aiih_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
        self::ageFlash();
    }

    private static function ageFlash(): void
    {
        $_SESSION['_flash_current'] = $_SESSION['_flash_new'] ?? [];
        $_SESSION['_flash_new'] = [];
        $_SESSION['_old'] = $_SESSION['_old_pending'] ?? [];
        unset($_SESSION['_old_pending']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash_new'][$key] = $value;
    }

    public static function pullFlash(string $key): mixed
    {
        $value = $_SESSION['_flash_current'][$key] ?? null;
        unset($_SESSION['_flash_current'][$key]);
        return $value;
    }

    public static function chunk(string $key, array $value): void
    {
        $_SESSION['_chunks'][$key] = $value;
    }

    public static function takeChunk(string $key): array
    {
        $value = $_SESSION['_chunks'][$key] ?? [];
        unset($_SESSION['_chunks'][$key]);
        return $value;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
            session_destroy();
        }
    }

    public static function id(): string
    {
        return session_id();
    }

    /** Store validation errors + old input for one redirect. */
    public static function withErrors(array $errors, array $old = []): void
    {
        self::flash('errors', $errors);
        $_SESSION['_old_pending'] = $old;
    }

    public static function errors(): array
    {
        return (array) ($_SESSION['_flash_current']['errors'] ?? []);
    }

    public static function error(string $field): ?string
    {
        $errors = self::errors();
        return $errors[$field] ?? null;
    }
}
