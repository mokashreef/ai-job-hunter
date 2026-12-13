<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Session;
use App\Services\InstallerService;

final class InstallController extends Controller
{
    public function index(Request $request): void
    {
        if (Config::isInstalled()) {
            redirect('/login');
        }
        $step = max(1, min(3, (int) $request->input('step', 1)));
        $data = (array) Session::get('install_data', []);
        if ($step === 3 && $data === []) {
            redirect('/install?step=2');
        }
        $defaultUrl = is_https() ? 'https://' : 'http://';
        $defaultUrl .= $_SERVER['HTTP_HOST'] ?? 'localhost';
        $basePath = trim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
        if ($basePath !== '' && $basePath !== '.') {
            $defaultUrl .= '/' . $basePath;
        }
        $this->view('install/index', [
            'title' => __('install.title'),
            'step' => $step,
            'checks' => InstallerService::requirements(),
            'passed' => InstallerService::requirementsPassed(),
            'data' => $data,
            'defaultUrl' => $defaultUrl,
            'allowSqlite' => getenv('AIJH_ALLOW_SQLITE_INSTALL') === '1',
        ], 'layouts/install');
    }

    public function database(Request $request): never
    {
        if (Config::isInstalled()) {
            redirect('/login');
        }
        $errors = [];
        $siteUrl = rtrim(trim((string) $request->input('site_url', '')), '/');
        if (!filter_var($siteUrl, FILTER_VALIDATE_URL)) {
            $errors['site_url'] = __('install.error_url');
        }
        $driver = (string) $request->input('db_driver', 'mysql');
        $data = [
            'site_name' => trim((string) $request->input('site_name', 'AI Job Hunter')),
            'site_url' => $siteUrl,
            'locale' => (string) $request->input('locale', 'en') === 'ar' ? 'ar' : 'en',
            'db_driver' => $driver === 'sqlite' && getenv('AIJH_ALLOW_SQLITE_INSTALL') === '1' ? 'sqlite' : 'mysql',
            'db_host' => trim((string) $request->input('db_host', 'localhost')),
            'db_port' => (int) $request->input('db_port', 3306),
            'db_name' => trim((string) $request->input('db_name', '')),
            'db_user' => trim((string) $request->input('db_user', '')),
            'db_pass' => (string) $request->input('db_pass', ''),
        ];
        if ($data['db_driver'] === 'mysql') {
            if ($data['db_name'] === '') {
                $errors['db_name'] = __('install.error_db_name');
            }
            if ($data['db_user'] === '') {
                $errors['db_user'] = __('install.error_db_user');
            }
        }
        if ($errors === [] && $data['db_driver'] === 'mysql') {
            try {
                $dsn = 'mysql:host=' . $data['db_host'] . ';port=' . ($data['db_port'] ?: 3306) . ';dbname=' . $data['db_name'] . ';charset=utf8mb4';
                $pdo = new \PDO($dsn, $data['db_user'], $data['db_pass'], [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_TIMEOUT => 8,
                ]);
                $hasUsers = false;
                try {
                    $hasUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
                } catch (\Throwable) {
                    $hasUsers = false;
                }
                if ($hasUsers) {
                    $errors['db_name'] = __('install.error_db_not_empty');
                }
            } catch (\Throwable $e) {
                $errors['db_host'] = __('install.error_db_connect') . ' ' . mb_substr($e->getMessage(), 0, 180);
            }
        }
        if ($errors !== []) {
            Session::withErrors($errors, $data);
            redirect('/install?step=2');
        }
        Session::set('install_data', $data);
        redirect('/install?step=3');
    }

    public function run(Request $request): never
    {
        if (Config::isInstalled()) {
            redirect('/login');
        }
        $stored = (array) Session::get('install_data', []);
        if ($stored === []) {
            redirect('/install?step=2');
        }
        $adminName = trim((string) $request->input('admin_name', ''));
        $adminEmail = mb_strtolower(trim((string) $request->input('admin_email', '')));
        $adminPassword = (string) $request->input('admin_password', '');
        $errors = [];
        if ($adminName === '') {
            $errors['admin_name'] = __('validation.required', ['field' => __('field.admin_name')]);
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = __('validation.email', ['field' => __('field.admin_email')]);
        }
        $passwordError = \App\Core\Validator::password($adminPassword);
        if ($passwordError !== null) {
            $errors['admin_password'] = $passwordError;
        }
        if ($adminPassword !== (string) $request->input('admin_password_confirmation', '')) {
            $errors['admin_password'] = __('validation.confirmed', ['field' => __('field.admin_password')]);
        }
        if ($errors !== []) {
            Session::withErrors($errors, [
                'admin_name' => $adminName,
                'admin_email' => $adminEmail,
                'mail_driver' => (string) $request->input('mail_driver', 'log'),
                'mail_host' => (string) $request->input('mail_host', ''),
                'mail_port' => (string) $request->input('mail_port', '587'),
                'mail_username' => (string) $request->input('mail_username', ''),
                'mail_from_email' => (string) $request->input('mail_from_email', ''),
            ]);
            redirect('/install?step=3');
        }

        $input = array_merge($stored, [
            'admin_name' => $adminName,
            'admin_email' => $adminEmail,
            'admin_password' => $adminPassword,
            'mail_driver' => (string) $request->input('mail_driver', 'log'),
            'mail_host' => trim((string) $request->input('mail_host', '')),
            'mail_port' => (int) $request->input('mail_port', 587),
            'mail_username' => trim((string) $request->input('mail_username', '')),
            'mail_password' => (string) $request->input('mail_password', ''),
            'mail_encryption' => (string) $request->input('mail_encryption', 'tls'),
            'mail_from_email' => trim((string) $request->input('mail_from_email', '')),
        ]);
        $result = InstallerService::install($input);
        if (!$result['ok']) {
            $message = (string) ($result['error'] ?? 'unknown');
            $messages = [
                'already_installed' => __('install.error_already'),
                'requirements_failed' => __('install.error_requirements'),
                'database_not_empty' => __('install.error_db_not_empty'),
                'invalid_site_url' => __('install.error_url'),
                'weak_password' => __('install.error_weak_password'),
            ];
            Session::flash('error', $messages[$message] ?? __('install.error_generic') . ' ' . $message);
            redirect('/install?step=' . (str_starts_with($message, 'db') || str_starts_with($message, 'database') ? 2 : 3));
        }

        Session::forget('install_data');
        Session::set('install_completed', [
            'admin_email' => $result['admin_email'] ?? $adminEmail,
            'cron_secret' => $result['cron_secret'] ?? '',
            'site_url' => $stored['site_url'] ?? '',
        ]);
        Config::markInstalled();
        redirect('/install/finish');
    }

    public function finish(): void
    {
        $completed = Session::get('install_completed');
        if (!is_array($completed) || $completed === []) {
            redirect(Config::isInstalled() ? '/login' : '/install');
        }
        $this->view('install/finish', [
            'title' => __('install.finish_title'),
            'completed' => $completed,
        ], 'layouts/install');
    }
}
