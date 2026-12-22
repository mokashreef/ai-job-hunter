<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $user = Database::first('SELECT * FROM users WHERE id = ? LIMIT 1', [$id]);
        if (!$user) {
            self::clearSession();
            return null;
        }
        if (($user['status'] ?? 'active') !== 'active') {
            self::clearSession();
            return null;
        }
        $sv = (string) ($user['sessions_version'] ?? '1');
        if ((string) ($_SESSION['sv'] ?? '') !== $sv) {
            self::clearSession();
            return null;
        }
        if (Database::count('user_sessions', 'user_id = ? AND session_hash = ?', [$id, self::sessionHash()]) === 0) {
            self::clearSession();
            return null;
        }
        self::$user = $user;
        self::touchSession();
        return $user;
    }

    public static function forget(): void
    {
        self::$loaded = false;
        self::$user = null;
    }

    /** @return array{ok:bool,error?:string,user?:array} */
    public static function attempt(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        $user = Database::first('SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1', [$email]);
        if (!$user) {
            // Constant-ish time behaviour to reduce account enumeration timing.
            password_verify($password, '$2y$10$abcdefghijklmnopqrstuuJ5Yb0dZb5NEPb3c9K9x1vB3xm0Oe3W');
            return ['ok' => false, 'error' => __('auth.invalid_credentials')];
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            Logger::security('Failed login attempt', ['user_id' => $user['id'], 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
            return ['ok' => false, 'error' => __('auth.invalid_credentials')];
        }
        if (($user['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error' => __('auth.account_disabled')];
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        self::login($user);
        return ['ok' => true, 'user' => $user];
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['sv'] = (string) ($user['sessions_version'] ?? '1');
        $_SESSION['_auth_time'] = time();
        Csrf::rotate();

        $hash = Crypto::hashToken(Session::id());
        $now = now();
        try {
            Database::delete('user_sessions', 'session_hash = ?', [$hash]);
            Database::insert('user_sessions', [
                'user_id'      => (int) $user['id'],
                'session_hash' => $hash,
                'ip_address'   => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                'user_agent'   => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'last_seen_at' => $now,
                'created_at'   => $now,
            ]);
            Database::update('users', [
                'last_login_at' => $now,
                'last_login_ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            ], 'id = ?', [$user['id']]);
        } catch (\Throwable $e) {
            Logger::warning('Could not record login session', ['error' => $e->getMessage()]);
        }

        $locale = Database::value('SELECT locale FROM user_settings WHERE user_id = ?', [$user['id']]);
        if (is_string($locale) && $locale !== '') {
            Lang::load($locale);
        }
        self::forget();
    }

    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $hash = Crypto::hashToken(Session::id());
            try {
                Database::delete('user_sessions', 'session_hash = ?', [$hash]);
            } catch (\Throwable) {
                // ignore
            }
        }
        self::clearSession();
        Session::destroy();
        self::forget();
    }

    public static function isVerified(): bool
    {
        $u = self::user();
        return $u !== null && !empty($u['email_verified_at']);
    }

    public static function sessionHash(): string
    {
        return Crypto::hashToken(Session::id());
    }

    /** Delete a single session row owned by the user; the current session is never removed. */
    public static function revokeSession(int $userId, int $sessionId): bool
    {
        if ($userId <= 0 || $sessionId <= 0) {
            return false;
        }
        return Database::delete(
            'user_sessions',
            'id = ? AND user_id = ? AND session_hash != ?',
            [$sessionId, $userId, self::sessionHash()]
        ) > 0;
    }

    public static function revokeOtherSessions(int $userId): void
    {
        $current = self::sessionHash();
        Database::delete('user_sessions', 'user_id = ? AND session_hash != ?', [$userId, $current]);
        Database::execute('UPDATE users SET sessions_version = sessions_version + 1 WHERE id = ?', [$userId]);
        $_SESSION['sv'] = (string) Database::value('SELECT sessions_version FROM users WHERE id = ?', [$userId], '1');
        self::forget();
    }

    private static function clearSession(): void
    {
        unset($_SESSION['user_id'], $_SESSION['sv'], $_SESSION['_auth_time']);
    }

    private static function touchSession(): void
    {
        $last = (int) ($_SESSION['_last_touch'] ?? 0);
        if (time() - $last < 300) {
            return;
        }
        $_SESSION['_last_touch'] = time();
        try {
            Database::execute(
                'UPDATE user_sessions SET last_seen_at = ? WHERE session_hash = ?',
                [now(), Crypto::hashToken(Session::id())]
            );
        } catch (\Throwable) {
            // Session table may not exist yet during installation.
        }
    }
}
