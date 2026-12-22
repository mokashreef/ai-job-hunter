<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Lang;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Services\AI\AiManager;
use App\Services\AccountService;
use App\Services\SystemService;

final class SettingsController extends Controller
{
    public function index(): void
    {
        $userId = $this->userId();
        $user = $this->user();
        $settings = AccountService::settings($userId);
        $ai = AiManager::settings($userId);
        $ai['api_key_masked'] = !empty($ai['api_key_encrypted']) ? Crypto::mask((string) $ai['api_key_encrypted'], 4) : '';
        unset($ai['api_key_encrypted']);
        $sessions = Database::select(
            'SELECT * FROM user_sessions WHERE user_id = ? ORDER BY last_seen_at DESC LIMIT 20',
            [$userId]
        );
        $currentSessionHash = Auth::sessionHash();
        $this->view('settings/index', [
            'title' => __('settings.title'),
            'user' => $user,
            'settings' => $settings,
            'ai' => $ai,
            'providers' => AiManager::providers(),
            'autoApply' => AccountService::autoApplySettings($userId),
            'sessions' => $sessions,
            'currentSessionHash' => $currentSessionHash,
            'timezones' => \DateTimeZone::listIdentifiers(),
            'mailDev' => Mailer::devMode(),
            'aiCloud' => AiManager::isCloudEnabled($userId),
            'maxApplications' => SystemService::maxApplicationsPerDay(),
        ], 'layouts/app');
    }

    public function updateAccount(Request $request): never
    {
        $userId = $this->userId();
        $user = $this->user();
        $data = $this->validate($request, [
            'name' => 'required|min:2|max:120',
            'email' => 'required|email|max:190',
        ], '/settings#account');
        $email = mb_strtolower(trim((string) $data['email']));
        $existing = Database::value('SELECT id FROM users WHERE LOWER(email) = ? AND id != ?', [$email, $userId]);
        if ($existing !== null) {
            $this->fail(__('auth.email_taken'), '/settings#account');
        }
        $changedEmail = $email !== mb_strtolower((string) $user['email']);
        $update = [
            'name' => Validator::sanitizeString($data['name'], 120),
            'email' => $email,
            'updated_at' => now(),
        ];
        if ($changedEmail) {
            $update['email_verified_at'] = null;
        }
        Database::update('users', $update, 'id = ?', [$userId]);
        Database::update('user_profiles', ['full_name' => $update['name'], 'email' => $email, 'updated_at' => now()], 'user_id = ?', [$userId]);
        if ($changedEmail) {
            $verification = AccountService::createVerification($userId);
            $html = '<p>' . e(__('auth.verify_email_body')) . '</p><p><a href="' . e($verification['url']) . '">' . e($verification['url']) . '</a></p>';
            Mailer::send($email, __('auth.verify_email_subject'), $html, $verification['url']);
            if (Mailer::devMode()) {
                Session::flash('dev_verify_url', $verification['url']);
            }
            Audit::log($userId, 'account.email_changed', 'user', $userId);
            Session::flash('info', __('settings.email_verification_sent'));
        }
        $this->success(__('settings.account_updated'), '/settings#account');
    }

    public function updatePassword(Request $request): never
    {
        $userId = $this->userId();
        $user = $this->user();
        $data = $this->validate($request, [
            'current_password' => 'required',
            'password' => 'required|password|confirmed',
        ], '/settings#security');
        if (!password_verify((string) $data['current_password'], (string) $user['password_hash'])) {
            $this->fail(__('settings.wrong_password'), '/settings#security');
        }
        Database::update('users', [
            'password_hash' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
            'sessions_version' => (int) $user['sessions_version'] + 1,
            'updated_at' => now(),
        ], 'id = ?', [$userId]);
        Auth::revokeOtherSessions($userId);
        Audit::log($userId, 'account.password_changed', 'user', $userId);
        $this->success(__('settings.password_updated'), '/settings#security');
    }

    public function updatePreferences(Request $request): never
    {
        $userId = $this->userId();
        $locale = (string) $request->input('locale', 'en') === 'ar' ? 'ar' : 'en';
        $theme = \App\Support\Theme::normalize((string) $request->input('theme', 'light'));
        $timezone = (string) $request->input('timezone', 'UTC');
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $timezone = 'UTC';
        }
        Database::update('user_settings', [
            'locale' => $locale,
            'theme' => $theme,
            'email_notifications' => $request->boolean('email_notifications') ? 1 : 0,
            'notify_new_matches' => $request->boolean('notify_new_matches') ? 1 : 0,
            'notify_application_status' => $request->boolean('notify_application_status') ? 1 : 0,
            'timezone' => $timezone,
            'updated_at' => now(),
        ], 'user_id = ?', [$userId]);
        Lang::load($locale);
        setcookie('aiih_theme', $theme, [
            'expires' => time() + 31536000,
            'path' => '/',
            'samesite' => 'Lax',
            'secure' => is_https(),
            'httponly' => false,
        ]);
        $this->success(__('settings.preferences_updated'), '/settings#preferences');
    }

    public function updateAi(Request $request): never
    {
        $userId = $this->userId();
        $current = AiManager::settings($userId);
        $providerSlug = (string) $request->input('provider_slug', 'local');
        $provider = AiManager::provider($providerSlug);
        if ($provider === null) {
            $this->fail(__('settings.ai_unknown_provider'), '/settings#ai');
        }
        $baseUrl = trim((string) $request->input('base_url', ''));
        if ($baseUrl !== '' && !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            $this->fail(__('settings.ai_bad_url'), '/settings#ai');
        }
        $model = Validator::sanitizeString((string) $request->input('model', ''), 120);
        $enabled = $request->boolean('enabled') && $providerSlug !== 'local';
        $consent = $request->boolean('consent_share_data') ? 1 : 0;
        if ($enabled && !$consent) {
            $this->fail(__('settings.ai_consent_required'), '/settings#ai');
        }
        $encrypted = (string) ($current['api_key_encrypted'] ?? '');
        $newKey = trim((string) $request->input('api_key', ''));
        if ($newKey !== '') {
            $encrypted = Crypto::encrypt(mb_substr($newKey, 0, 500));
        }
        if ($request->boolean('clear_key')) {
            $encrypted = '';
        }
        if ($enabled && $encrypted === '') {
            $this->fail(__('settings.ai_key_required'), '/settings#ai');
        }
        Database::upsert('user_ai_settings', [
            'user_id' => $userId,
            'enabled' => $enabled ? 1 : 0,
            'provider_slug' => $providerSlug,
            'base_url' => $baseUrl !== '' ? $baseUrl : null,
            'model' => $model !== '' ? $model : null,
            'api_key_encrypted' => $encrypted !== '' ? $encrypted : null,
            'consent_share_data' => $consent,
            'updated_at' => now(),
        ], ['user_id']);
        Audit::log($userId, 'settings.ai_updated', 'user', $userId, ['provider' => $providerSlug, 'enabled' => $enabled]);
        $this->success(__('settings.ai_saved'), '/settings#ai');
    }

    public function testAi(Request $request): never
    {
        $userId = $this->userId();
        $result = AiManager::test($userId);
        if ($result['ok']) {
            Session::flash('success', __('settings.ai_test_ok', ['provider' => (string) ($result['provider'] ?? '')]));
        } else {
            Session::flash('error', __('settings.ai_test_failed') . ' ' . (string) ($result['error'] ?? ''));
        }
        redirect('/settings#ai');
    }

    public function updateAutoApply(Request $request): never
    {
        $userId = $this->userId();
        $max = SystemService::maxApplicationsPerDay();
        $minScore = max(0, min(100, (int) $request->input('min_match_score', 75)));
        $maxPerDay = max(1, min($max, (int) $request->input('max_per_day', 5)));
        $mode = (string) $request->input('mode', 'assisted') === 'automatic' ? 'automatic' : 'assisted';
        $autoSubmit = $request->boolean('auto_submit') && $mode === 'automatic';
        $minSalary = trim((string) $request->input('min_salary', ''));
        Database::upsert('auto_apply_settings', [
            'user_id' => $userId,
            'enabled' => $request->boolean('enabled') ? 1 : 0,
            'mode' => $mode,
            'min_match_score' => $minScore,
            'allowed_job_types' => json_encode($this->parseList((string) $request->input('allowed_job_types', '')), JSON_UNESCAPED_UNICODE),
            'allowed_countries' => json_encode($this->parseList((string) $request->input('allowed_countries', '')), JSON_UNESCAPED_UNICODE),
            'max_per_day' => $maxPerDay,
            'excluded_companies' => json_encode($this->parseList((string) $request->input('excluded_companies', '')), JSON_UNESCAPED_UNICODE),
            'excluded_sources' => json_encode($this->parseList((string) $request->input('excluded_sources', '')), JSON_UNESCAPED_UNICODE),
            'min_salary' => $minSalary !== '' && is_numeric($minSalary) ? (float) $minSalary : null,
            'only_verified_remote' => $request->boolean('only_verified_remote') ? 1 : 0,
            'auto_generate_cv' => $request->boolean('auto_generate_cv') ? 1 : 0,
            'auto_generate_cover_letter' => $request->boolean('auto_generate_cover_letter') ? 1 : 0,
            'auto_submit' => $autoSubmit ? 1 : 0,
            'updated_at' => now(),
        ], ['user_id']);
        Audit::log($userId, 'settings.autoapply_updated', 'user', $userId, ['enabled' => $request->boolean('enabled'), 'mode' => $mode]);
        $this->success(__('settings.autoapply_saved'), '/settings#autoapply');
    }

    public function revokeSessions(): never
    {
        Auth::revokeOtherSessions($this->userId());
        $this->success(__('settings.sessions_revoked'), '/settings#security');
    }

    public function revokeSession(Request $request, string $id): never
    {
        $userId = $this->userId();
        if (!Auth::revokeSession($userId, (int) $id)) {
            $this->fail(__('settings.session_not_found'), '/settings#sessions');
        }
        Audit::log($userId, 'account.session_revoked', 'user', $userId, ['session_id' => (int) $id]);
        $this->success(__('settings.session_revoked'), '/settings#sessions');
    }

    public function export(): never
    {
        $userId = $this->userId();
        $data = AccountService::exportData($userId);
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ai-job-hunter-data-' . gmdate('Y-m-d') . '.json"');
        header('Content-Length: ' . strlen((string) $json));
        header('Cache-Control: private, no-store');
        echo $json;
        exit;
    }

    public function deleteAccount(Request $request): never
    {
        $userId = $this->userId();
        $user = $this->user();
        $password = (string) $request->input('password', '');
        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->fail(__('settings.wrong_password'), '/settings#danger');
        }
        if ((string) $request->input('confirm', '') !== 'DELETE') {
            $this->fail(__('settings.delete_confirm_required'), '/settings#danger');
        }
        AccountService::deleteAccount($userId);
        Auth::logout();
        Session::flash('success', __('settings.account_deleted'));
        redirect('/');
    }

    /** @return string[] */
    private function parseList(string $value): array
    {
        $parts = preg_split('/[,;\n]+/', $value) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = Validator::sanitizeString($part, 80);
            if ($part !== '') {
                $out[$part] = $part;
            }
        }
        return array_values($out);
    }
}
