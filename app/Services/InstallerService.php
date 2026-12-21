<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Schema;

/**
 * Installer engine: verifies the server, creates the schema, seeds data,
 * creates the administrator, writes config/config.php and finally drops
 * storage/installed.lock. No credentials are written before every check passes.
 */
final class InstallerService
{
    /** @return array<int,array{label:string,ok:bool,detail:string,required:bool}> */
    public static function requirements(): array
    {
        $checks = [];
        $checks[] = [
            'label' => 'PHP version',
            'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'detail' => PHP_VERSION . ' (8.3+ recommended)',
            'required' => true,
        ];
        foreach (['pdo' => 'PDO', 'curl' => 'cURL', 'mbstring' => 'Multibyte', 'openssl' => 'OpenSSL', 'json' => 'JSON', 'zip' => 'ZipArchive (DOCX support)'] as $ext => $label) {
            $checks[] = [
                'label' => $label,
                'ok' => extension_loaded($ext) || ($ext === 'zip' && class_exists(\ZipArchive::class)),
                'detail' => extension_loaded($ext) || ($ext === 'zip' && class_exists(\ZipArchive::class)) ? 'loaded' : 'missing',
                'required' => $ext !== 'zip',
            ];
        }
        $checks[] = [
            'label' => 'PDO MySQL driver',
            'ok' => extension_loaded('pdo_mysql'),
            'detail' => extension_loaded('pdo_mysql') ? 'loaded' : 'missing (needed for production MySQL)',
            'required' => false,
        ];
        $checks[] = [
            'label' => 'PDO SQLite driver (local demo only)',
            'ok' => extension_loaded('pdo_sqlite'),
            'detail' => extension_loaded('pdo_sqlite') ? 'loaded' : 'missing',
            'required' => false,
        ];
        $paths = [
            'config/' => BASE_PATH . '/config',
            'storage/' => STORAGE_PATH,
            'storage/logs/' => STORAGE_PATH . '/logs',
            'storage/private/' => STORAGE_PATH . '/private',
            'storage/tmp/' => STORAGE_PATH . '/tmp',
        ];
        foreach ($paths as $label => $path) {
            if (!is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            $checks[] = [
                'label' => $label . ' writable',
                'ok' => is_dir($path) && is_writable($path),
                'detail' => is_dir($path) ? (is_writable($path) ? 'writable' : 'not writable') : 'missing',
                'required' => true,
            ];
        }
        return $checks;
    }

    public static function requirementsPassed(): bool
    {
        foreach (self::requirements() as $check) {
            if ($check['required'] && !$check['ok']) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,error:?string,admin_email?:string,cron_secret?:string}
     */
    public static function install(array $input): array
    {
        if (Config::isInstalled() || is_file(STORAGE_PATH . '/installed.lock')) {
            return ['ok' => false, 'error' => 'already_installed'];
        }
        if (!self::requirementsPassed()) {
            return ['ok' => false, 'error' => 'requirements_failed'];
        }

        $driver = ($input['db_driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $siteUrl = rtrim(trim((string) ($input['site_url'] ?? '')), '/');
        if (!filter_var($siteUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'invalid_site_url'];
        }
        $adminName = trim((string) ($input['admin_name'] ?? ''));
        $adminEmail = mb_strtolower(trim((string) ($input['admin_email'] ?? '')));
        $adminPassword = (string) ($input['admin_password'] ?? '');
        if ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'invalid_admin'];
        }
        if (\App\Core\Validator::password($adminPassword) !== null) {
            return ['ok' => false, 'error' => 'weak_password'];
        }

        $appKey = Crypto::randomToken(32);
        $cronSecret = Crypto::randomToken(24);

        if ($driver === 'sqlite') {
            $sqlitePath = STORAGE_PATH . '/database.sqlite';
            $dbConfig = ['driver' => 'sqlite', 'sqlite_path' => $sqlitePath, 'database' => 'ai_job_hunter'];
        } else {
            $host = trim((string) ($input['db_host'] ?? 'localhost')) ?: 'localhost';
            $port = (int) ($input['db_port'] ?? 3306) ?: 3306;
            $database = trim((string) ($input['db_name'] ?? ''));
            $username = trim((string) ($input['db_user'] ?? ''));
            $password = (string) ($input['db_pass'] ?? '');
            if ($database === '' || $username === '') {
                return ['ok' => false, 'error' => 'invalid_database'];
            }
            $dbConfig = [
                'driver' => 'mysql',
                'host' => $host,
                'port' => $port,
                'database' => $database,
                'username' => $username,
                'password' => $password,
                'charset' => 'utf8mb4',
                'sqlite_path' => null,
            ];
        }

        try {
            if ($driver === 'sqlite') {
                if (is_file($sqlitePath)) {
                    // Refuse to overwrite a database that already has our tables.
                    $probe = new \PDO('sqlite:' . $sqlitePath);
                    $probe->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                    $exists = $probe->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
                    if ($exists) {
                        return ['ok' => false, 'error' => 'database_not_empty'];
                    }
                }
                $pdo = new \PDO('sqlite:' . $sqlitePath);
                $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                $pdo->exec('PRAGMA foreign_keys = OFF');
                Schema::migrateSqlite($pdo);
                $pdo->exec('PRAGMA foreign_keys = ON');
            } else {
                $dsn = 'mysql:host=' . $dbConfig['host'] . ';port=' . $dbConfig['port'] . ';dbname=' . $dbConfig['database'] . ';charset=utf8mb4';
                $pdo = new \PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]);
                try {
                    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                        return ['ok' => false, 'error' => 'database_not_empty'];
                    }
                } catch (\Throwable) {
                    // Empty database: table does not exist yet.
                }
                Schema::run($pdo, 'mysql');
            }
            Schema::seed($pdo);
            Schema::upgrade($pdo, $driver);
            $version = $pdo->prepare('INSERT INTO system_settings (setting_key, value, updated_at) VALUES (?, ?, ?)');
            $version->execute(['schema_version', (string) Schema::VERSION, gmdate('Y-m-d H:i:s')]);
            self::createAdmin($pdo, $adminName, $adminEmail, $adminPassword);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'database_error: ' . $e->getMessage()];
        }

        $mailDriver = (string) ($input['mail_driver'] ?? 'log');
        if (!in_array($mailDriver, ['smtp', 'mail', 'log'], true)) {
            $mailDriver = 'log';
        }
        $config = [
            'app' => [
                'name' => trim((string) ($input['site_name'] ?? 'AI Job Hunter')) ?: 'AI Job Hunter',
                'name_ar' => 'صيّاد الوظائف الذكي',
                'url' => $siteUrl,
                'env' => $mailDriver === 'log' ? 'local' : 'production',
                'debug' => false,
                'key' => $appKey,
                'timezone' => 'UTC',
                'locale' => ($input['locale'] ?? 'en') === 'ar' ? 'ar' : 'en',
                'require_email_verification' => true,
                'registration_open' => true,
                'trust_proxy' => false,
            ],
            'db' => $dbConfig,
            'mail' => [
                'driver' => $mailDriver,
                'host' => trim((string) ($input['mail_host'] ?? '')),
                'port' => (int) ($input['mail_port'] ?? 587) ?: 587,
                'username' => trim((string) ($input['mail_username'] ?? '')),
                'password' => (string) ($input['mail_password'] ?? ''),
                'encryption' => (string) ($input['mail_encryption'] ?? 'tls'),
                'from_email' => trim((string) ($input['mail_from_email'] ?? '')) ?: 'no-reply@' . (parse_url($siteUrl, PHP_URL_HOST) ?: 'localhost'),
                'from_name' => trim((string) ($input['site_name'] ?? 'AI Job Hunter')) ?: 'AI Job Hunter',
                'timeout' => 20,
            ],
            'cron' => ['secret' => $cronSecret],
            'uploads' => ['max_bytes' => 5 * 1024 * 1024, 'allowed' => ['pdf', 'docx', 'txt']],
            'ai' => ['timeout' => 60, 'max_output_chars' => 20000],
        ];

        $configDir = BASE_PATH . '/config';
        if (!is_dir($configDir) && !@mkdir($configDir, 0775, true)) {
            return ['ok' => false, 'error' => 'config_not_writable'];
        }
        $configPath = $configDir . '/config.php';
        $php = "<?php\n/**\n * AI Job Hunter configuration — generated by the installer.\n * Do not commit this file. Part of the Code Elta6ur ecosystem.\n */\nreturn "
            . var_export($config, true) . ";\n";
        if (@file_put_contents($configPath, $php, LOCK_EX) === false) {
            return ['ok' => false, 'error' => 'config_write_failed'];
        }
        @chmod($configPath, 0640);

        $lock = "installed_at=" . gmdate('c') . "\nversion=" . APP_VERSION . "\nadmin=" . $adminEmail . "\n";
        if (@file_put_contents(STORAGE_PATH . '/installed.lock', $lock, LOCK_EX) === false) {
            return ['ok' => false, 'error' => 'lock_write_failed'];
        }
        return ['ok' => true, 'error' => null, 'admin_email' => $adminEmail, 'cron_secret' => $cronSecret];
    }

    private static function createAdmin(\PDO $pdo, string $name, string $email, string $password): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status, email_verified_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'admin', 'active', $now, $now, $now]);
        $userId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare('INSERT INTO user_settings (user_id, locale, theme, email_notifications, notify_new_matches, notify_application_status, timezone, created_at, updated_at) VALUES (?, ?, ?, 1, 1, 1, ?, ?, ?)');
        $stmt->execute([$userId, 'en', 'system', 'UTC', $now, $now]);

        $stmt = $pdo->prepare('INSERT INTO user_profiles (user_id, full_name, email, work_types, contract_types, work_countries, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $name, $email, '["full_time"]', '["full_time"]', '[]', $now, $now]);

        $stmt = $pdo->prepare('INSERT INTO user_ai_settings (user_id, enabled, provider_slug, consent_share_data, created_at, updated_at) VALUES (?, 0, ?, 0, ?, ?)');
        $stmt->execute([$userId, 'local', $now, $now]);

        $stmt = $pdo->prepare('INSERT INTO auto_apply_settings (user_id, enabled, mode, min_match_score, max_per_day, auto_generate_cv, auto_generate_cover_letter, auto_submit, created_at, updated_at) VALUES (?, 0, ?, 75, 5, 1, 1, 0, ?, ?)');
        $stmt->execute([$userId, 'assisted', $now, $now]);
    }
}
