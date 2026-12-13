<?php
declare(strict_types=1);

namespace App\Core;

final class Config
{
    private static array $items = [];
    private static bool $hasConfigFile = false;
    private static bool $installed = false;

    public static function load(string $configFile, string $exampleFile): void
    {
        self::$hasConfigFile = is_file($configFile);
        $config = [];
        if (is_file($exampleFile)) {
            $config = require $exampleFile;
        }
        if (self::$hasConfigFile) {
            $local = require $configFile;
            if (is_array($local)) {
                $config = self::merge($config, $local);
            }
        } else {
            // Fall back to environment variables so the app can boot in CI.
            $config = self::merge($config, [
                'app' => [
                    'url'   => getenv('APP_URL') ?: 'http://localhost:8000',
                    'debug' => getenv('APP_DEBUG') === '1',
                    'key'   => getenv('APP_KEY') ?: 'insecure-development-key',
                ],
                'db' => [
                    'driver'   => getenv('DB_DRIVER') ?: 'sqlite',
                    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
                    'database' => getenv('DB_DATABASE') ?: 'ai_job_hunter',
                    'username' => getenv('DB_USERNAME') ?: 'root',
                    'password' => getenv('DB_PASSWORD') ?: '',
                    'sqlite_path' => getenv('DB_SQLITE_PATH') ?: STORAGE_PATH . '/database.sqlite',
                ],
                'cron' => ['secret' => getenv('CRON_SECRET') ?: 'dev-cron-secret'],
            ]);
        }
        self::$items = $config;
        self::$installed = self::$hasConfigFile && is_file(STORAGE_PATH . '/installed.lock');
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::$items;
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $ref = &self::$items;
        foreach ($segments as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    public static function hasConfigFile(): bool
    {
        return self::$hasConfigFile;
    }

    public static function isInstalled(): bool
    {
        return self::$installed;
    }

    public static function markInstalled(): void
    {
        // The installer writes config/config.php during this request, so reload
        // the values instead of continuing with the pre-install placeholders.
        if (is_file(BASE_PATH . '/config/config.php')) {
            self::load(BASE_PATH . '/config/config.php', BASE_PATH . '/config/config.example.php');
            return;
        }
        self::$installed = true;
    }

    private static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }
}
