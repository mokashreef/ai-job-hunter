<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Validator;

final class AccountService
{
    /** @return array{ok:bool,error?:string,user_id?:int,verification?:array}
     */
    public static function register(string $name, string $email, string $password, string $locale = 'en'): array
    {
        $name = Validator::sanitizeString($name, 120);
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => __('auth.invalid_email')];
        }
        if (Database::value('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?', [$email], 0) > 0) {
            return ['ok' => false, 'error' => __('auth.email_taken')];
        }
        $now = now();
        try {
            $userId = Database::insert('users', [
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'user',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            self::ensureDefaults($userId, $locale);
        } catch (\Throwable $e) {
            Logger::error('Registration failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'error' => __('errors.generic_try_again')];
        }

        Audit::log($userId, 'auth.registered', 'user', $userId);
        NotificationService::notify($userId, 'system', __('notifications.welcome_title'), __('notifications.welcome_body'), '/profile');

        $verification = SystemService::emailVerificationRequired() ? self::createVerification($userId) : null;
        if ($verification !== null) {
            self::sendVerificationEmail($userId, $email, $name, $verification);
        }
        return ['ok' => true, 'user_id' => $userId, 'verification' => $verification];
    }

    public static function ensureDefaults(int $userId, string $locale = 'en'): void
    {
        $locale = in_array($locale, ['en', 'ar'], true) ? $locale : 'en';
        Database::upsert('user_settings', [
            'user_id' => $userId,
            'locale' => $locale,
            'theme' => 'system',
            'email_notifications' => 1,
            'notify_new_matches' => 1,
            'notify_application_status' => 1,
            'timezone' => 'UTC',
            'created_at' => now(),
            'updated_at' => now(),
        ], ['user_id']);
        ProfileService::ensure($userId);
        Database::upsert('user_ai_settings', [
            'user_id' => $userId,
            'enabled' => 0,
            'provider_slug' => 'local',
            'consent_share_data' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], ['user_id']);
        Database::upsert('auto_apply_settings', [
            'user_id' => $userId,
            'enabled' => 0,
            'mode' => 'assisted',
            'min_match_score' => 75,
            'max_per_day' => SystemService::maxApplicationsPerDay(),
            'auto_generate_cv' => 1,
            'auto_generate_cover_letter' => 1,
            'auto_submit' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], ['user_id']);
    }

    /** @return array{token:string,url:string,expires_at:string} */
    public static function createVerification(int $userId): array
    {
        $token = Crypto::randomToken(32);
        $expires = gmdate('Y-m-d H:i:s', time() + 48 * 3600);
        Database::insert('email_verifications', [
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expires,
            'created_at' => now(),
        ]);
        return [
            'token' => $token,
            'url' => url('account/verify/' . $token),
            'expires_at' => $expires,
        ];
    }

    private static function sendVerificationEmail(int $userId, string $email, string $name, array $verification): void
    {
        $html = '<div style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;line-height:1.6;color:#0f1c1a">'
            . '<h2 style="color:#0f766e">' . e(__('auth.verify_email_subject')) . '</h2>'
            . '<p>' . e(__('auth.verify_email_greeting', ['name' => $name])) . '</p>'
            . '<p>' . e(__('auth.verify_email_body')) . '</p>'
            . '<p><a href="' . e($verification['url']) . '" style="display:inline-block;background:#0f766e;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">' . e(__('auth.verify_button')) . '</a></p>'
            . '<p style="color:#5b6f6b;font-size:12px">' . e(__('auth.verify_link_fallback')) . '<br>' . e($verification['url']) . '</p></div>';
        $result = Mailer::send($email, __('auth.verify_email_subject'), $html, __('auth.verify_email_body') . "\n" . $verification['url']);
        if (!$result['ok']) {
            Logger::warning('Verification email failed', ['user_id' => $userId, 'error' => $result['error']]);
        }
    }

    /** @return array{ok:bool,error?:string,user_id?:int} */
    public static function verify(string $token): array
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[a-f0-9]{32,128}$/i', $token)) {
            return ['ok' => false, 'error' => 'invalid_token'];
        }
        $row = Database::first('SELECT * FROM email_verifications WHERE token_hash = ? LIMIT 1', [hash('sha256', $token)]);
        if (!$row) {
            return ['ok' => false, 'error' => 'invalid_token'];
        }
        if (!empty($row['used_at'])) {
            return ['ok' => false, 'error' => 'already_used'];
        }
        if (strtotime((string) $row['expires_at']) !== false && strtotime((string) $row['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'expired_token'];
        }
        $userId = (int) $row['user_id'];
        Database::update('email_verifications', ['used_at' => now()], 'id = ?', [$row['id']]);
        Database::update('users', ['email_verified_at' => now(), 'updated_at' => now()], 'id = ?', [$userId]);
        Audit::log($userId, 'auth.email_verified', 'user', $userId);
        return ['ok' => true, 'user_id' => $userId];
    }

    /** @return array{ok:bool,error?:string,user_id?:int} */
    public static function resendVerification(int $userId): array
    {
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (!empty($user['email_verified_at'])) {
            return ['ok' => false, 'error' => 'already_verified'];
        }
        $verification = self::createVerification($userId);
        self::sendVerificationEmail($userId, (string) $user['email'], (string) $user['name'], $verification);
        return ['ok' => true, 'user_id' => $userId, 'verification' => $verification];
    }

    /**
     * Creates a reset token when the account exists. Callers must always show
     * the same generic response to avoid account enumeration.
     * @return array{token:string,url:string,user_id:int}|null
     */
    public static function createReset(string $email): ?array
    {
        $email = mb_strtolower(trim($email));
        $user = Database::first('SELECT id, name, email FROM users WHERE LOWER(email) = ? AND status = ? LIMIT 1', [$email, 'active']);
        if (!$user) {
            return null;
        }
        $token = Crypto::randomToken(32);
        Database::insert('password_resets', [
            'user_id' => $user['id'],
            'token_hash' => hash('sha256', $token),
            'ip_address' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
            'created_at' => now(),
        ]);
        $url = url('password/reset/' . $token);
        $html = '<div style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;line-height:1.6;color:#0f1c1a">'
            . '<h2 style="color:#0f766e">' . e(__('auth.reset_subject')) . '</h2>'
            . '<p>' . e(__('auth.reset_body')) . '</p>'
            . '<p><a href="' . e($url) . '" style="display:inline-block;background:#0f766e;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">' . e(__('auth.reset_button')) . '</a></p>'
            . '<p style="color:#5b6f6b;font-size:12px">' . e(__('auth.reset_expiry')) . '</p></div>';
        Mailer::send((string) $user['email'], __('auth.reset_subject'), $html, __('auth.reset_body') . "\n" . $url);
        Audit::log((int) $user['id'], 'auth.password_reset_requested', 'user', $user['id']);
        return ['token' => $token, 'url' => $url, 'user_id' => (int) $user['id']];
    }

    /** @return array{ok:bool,error?:string,user_id?:int} */
    public static function resetPassword(string $token, string $password): array
    {
        $row = Database::first('SELECT * FROM password_resets WHERE token_hash = ? LIMIT 1', [hash('sha256', trim($token))]);
        if (!$row) {
            return ['ok' => false, 'error' => 'invalid_token'];
        }
        if (!empty($row['used_at'])) {
            return ['ok' => false, 'error' => 'already_used'];
        }
        if (strtotime((string) $row['expires_at']) !== false && strtotime((string) $row['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'expired_token'];
        }
        $userId = (int) $row['user_id'];
        Database::update('users', [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'sessions_version' => (int) Database::value('SELECT sessions_version FROM users WHERE id = ?', [$userId], 1) + 1,
            'updated_at' => now(),
        ], 'id = ?', [$userId]);
        Database::update('password_resets', ['used_at' => now()], 'id = ?', [$row['id']]);
        Database::delete('password_resets', 'user_id = ? AND id != ?', [$userId, $row['id']]);
        Database::delete('user_sessions', 'user_id = ?', [$userId]);
        Audit::log($userId, 'auth.password_reset_completed', 'user', $userId);
        return ['ok' => true, 'user_id' => $userId];
    }

    /** @return array<string,mixed> */
    public static function settings(int $userId): array
    {
        $row = Database::first('SELECT * FROM user_settings WHERE user_id = ? LIMIT 1', [$userId]);
        if ($row) {
            return $row;
        }
        self::ensureDefaults($userId);
        return (array) Database::first('SELECT * FROM user_settings WHERE user_id = ?', [$userId]);
    }

    /** @return array<string,mixed> */
    public static function autoApplySettings(int $userId): array
    {
        $row = Database::first('SELECT * FROM auto_apply_settings WHERE user_id = ? LIMIT 1', [$userId]);
        if ($row) {
            return $row;
        }
        self::ensureDefaults($userId);
        return (array) Database::first('SELECT * FROM auto_apply_settings WHERE user_id = ?', [$userId]);
    }

    public static function exportData(int $userId): array
    {
        $user = Database::first('SELECT id, name, email, role, email_verified_at, created_at, last_login_at FROM users WHERE id = ?', [$userId]);
        $tables = [
            'profile' => 'user_profiles',
            'experiences' => 'user_experiences',
            'education' => 'user_education',
            'skills' => 'user_skills',
            'languages' => 'user_languages',
            'projects' => 'user_projects',
            'certifications' => 'user_certifications',
            'resumes' => 'user_resumes',
            'applications' => 'applications',
            'notifications' => 'notifications',
            'job_filters' => 'job_filters',
        ];
        $data = [
            'exported_at' => gmdate('c'),
            'platform' => 'AI Job Hunter by Code Elta6ur',
            'version' => APP_VERSION,
            'account' => $user,
        ];
        foreach ($tables as $key => $table) {
            $rows = Database::select('SELECT * FROM ' . $table . ' WHERE user_id = ?', [$userId]);
            foreach ($rows as &$row) {
                unset($row['password_hash'], $row['api_key_encrypted'], $row['sessions_version']);
            }
            unset($row);
            $data[$key] = $rows;
        }
        $data['settings'] = self::settings($userId);
        $data['ai_settings'] = Database::first('SELECT enabled, provider_slug, base_url, model, consent_share_data, last_test_at, last_test_status FROM user_ai_settings WHERE user_id = ?', [$userId]);
        $data['auto_apply_settings'] = self::autoApplySettings($userId);
        unset($data['auto_apply_settings']['user_id']);
        Audit::log($userId, 'account.exported', 'user', $userId);
        return $data;
    }

    public static function deleteAccount(int $userId): bool
    {
        $user = Database::first('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return false;
        }
        // Remove private documents before the database rows disappear.
        self::deleteDirectory(STORAGE_PATH . '/private/resumes/' . $userId);
        self::deleteDirectory(STORAGE_PATH . '/private/applications/' . $userId);
        Audit::log($userId, 'account.deleted', 'user', $userId, ['email_hash' => hash('sha256', (string) $user['email'])]);
        Database::delete('users', 'id = ?', [$userId]);
        return true;
    }

    private static function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
