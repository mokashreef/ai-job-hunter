<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Runs the shipped MySQL schema on MySQL/MariaDB or converts it to a SQLite
 * compatible dialect for local evaluation and the automated test suite.
 */
final class Schema
{
    /** Bump when indexes or other additive schema objects change. */
    public const VERSION = 3;

    /** Built-in sources added after the original release; inserted on upgrade. */
    private const LATE_SOURCES = [
        [
            'slug' => 'jobicy',
            'name' => 'Jobicy',
            'type' => 'api',
            'adapter' => 'JobicyAdapter',
            'base_url' => 'https://jobicy.com/api/v2/remote-jobs',
            'enabled' => 1,
            'config_json' => '{"count":50,"attribution":"https://jobicy.com"}',
        ],
        [
            'slug' => 'weworkremotely',
            'name' => 'We Work Remotely (RSS)',
            'type' => 'rss',
            'adapter' => 'RssAdapter',
            'base_url' => 'https://weworkremotely.com/remote-jobs.rss',
            'enabled' => 1,
            'config_json' => '{"url":"https://weworkremotely.com/remote-jobs.rss","limit":100,"attribution":"https://weworkremotely.com"}',
        ],
    ];

    /** @var array<string,array<string,string[]>> table => index name => columns */
    private const INDEXES = [
        'job_sources' => [
            'idx_sources_due' => ['enabled', 'last_run_at'],
        ],
        'jobs' => [
            'idx_jobs_status_published' => ['status', 'published_at'],
            'idx_jobs_status_collected' => ['status', 'collected_at'],
            'idx_jobs_status_remote' => ['status', 'is_remote'],
            'idx_jobs_status_country' => ['status', 'country'],
            'idx_jobs_status_expires' => ['status', 'expires_at'],
            'idx_jobs_status_id' => ['status', 'id'],
            'idx_jobs_type' => ['employment_type'],
            'idx_jobs_level' => ['experience_level'],
            'idx_jobs_source_status' => ['source_id', 'status'],
        ],
        'job_match_results' => [
            'idx_match_user_computed' => ['user_id', 'computed_at'],
        ],
        'job_filters' => [
            'idx_job_filters_user' => ['user_id', 'created_at'],
        ],
        'applications' => [
            'idx_applications_user_updated' => ['user_id', 'updated_at'],
        ],
        'notifications' => [
            'idx_notifications_user_created' => ['user_id', 'created_at'],
            'idx_notifications_user_type' => ['user_id', 'type', 'created_at'],
        ],
        'cron_logs' => [
            'idx_cron_logs_status' => ['status', 'started_at'],
        ],
    ];

    public static function path(): string
    {
        return BASE_PATH . '/database/schema.mysql.sql';
    }

    public static function seedPath(): string
    {
        return BASE_PATH . '/database/seed.sql';
    }

    public static function run(\PDO $pdo, string $driver): array
    {
        $schema = (string) file_get_contents(self::path());
        $seed = (string) file_get_contents(self::seedPath());
        $count = 0;
        foreach (self::splitStatements($schema) as $statement) {
            $pdo->exec($statement);
            $count++;
        }
        return ['tables' => $count];
    }

    public static function seed(\PDO $pdo): int
    {
        $seed = (string) file_get_contents(self::seedPath());
        $count = 0;
        foreach (self::splitStatements($seed) as $statement) {
            $pdo->exec($statement);
            $count++;
        }
        return $count;
    }

    /** @return string[] */
    public static function splitStatements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }

    public static function toSqlite(string $sql): string
    {
        // Primary key + autoincrement has a special form in SQLite.
        $sql = preg_replace('/`?id`?\s+INT\s+UNSIGNED\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY/i', 'id INTEGER PRIMARY KEY AUTOINCREMENT', $sql) ?? $sql;
        // ENUM becomes a text column with a CHECK-free definition (validation lives in PHP).
        $sql = preg_replace('/\bENUM\s*\([^)]*\)/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bTINYINT\s*\(\s*1\s*\)/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\b(TINYINT|SMALLINT|MEDIUMINT|BIGINT|INT)\s+UNSIGNED/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\bTINYINT\b/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\bINT\b/i', 'INTEGER', $sql) ?? $sql;
        $sql = preg_replace('/\b(?:VAR)?CHAR\s*\(\s*\d+\s*\)/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\b(?:LONG|MEDIUM|TINY)?TEXT\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bJSON\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDATETIME\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDATE\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bDECIMAL\s*\(\s*\d+\s*,\s*\d+\s*\)/i', 'REAL', $sql) ?? $sql;
        $sql = preg_replace('/\bDOUBLE\b/i', 'REAL', $sql) ?? $sql;
        $sql = preg_replace('/\bUNSIGNED\b/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\)\s*ENGINE\s*=\s*\w+\s*(?:DEFAULT\s+)?CHARSET\s*=\s*\w+\s*(?:COLLATE\s*=\s*\w+)?/i', ')', $sql) ?? $sql;
        $sql = preg_replace('/\s*ENGINE\s*=\s*\w+/i', '', $sql) ?? $sql;
        return $sql;
    }

    /**
     * Add indexes introduced after an installation was created. Safe to run
     * repeatedly: existing indexes are detected first for both SQLite and
     * MySQL/MariaDB.
     *
     * @return int number of indexes created
     */
    public static function upgrade(\PDO $pdo, string $driver): int
    {
        $installed = [];
        if ($driver === 'sqlite') {
            $names = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'index'")->fetchAll(\PDO::FETCH_COLUMN);
        } else {
            $names = $pdo->query(
                'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchAll(\PDO::FETCH_COLUMN);
        }
        foreach ($names as $name) {
            $installed[strtolower((string) $name)] = true;
        }

        $created = 0;
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (isset($installed[strtolower($name)])) {
                    continue;
                }
                $pdo->exec(
                    'CREATE INDEX `' . $name . '` ON `' . $table . '` (' . implode(', ', $columns) . ')'
                );
                $created++;
            }
        }

        $exists = $pdo->prepare('SELECT COUNT(*) FROM job_sources WHERE slug = ?');
        $insert = $pdo->prepare(
            'INSERT INTO job_sources (slug, name, type, adapter, base_url, enabled, config_json, last_status, created_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (self::LATE_SOURCES as $source) {
            $exists->execute([$source['slug']]);
            if ((int) $exists->fetchColumn() > 0) {
                continue;
            }
            $insert->execute([
                $source['slug'],
                $source['name'],
                $source['type'],
                $source['adapter'],
                $source['base_url'],
                $source['enabled'],
                $source['config_json'],
                'never',
                gmdate('Y-m-d H:i:s'),
            ]);
            $created++;
        }
        return $created;
    }

    public static function migrateSqlite(\PDO $pdo): int
    {
        $schema = self::toSqlite((string) file_get_contents(self::path()));
        $count = 0;
        $pdo->exec('PRAGMA foreign_keys = OFF');
        foreach (self::splitStatements($schema) as $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
            $count++;
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $count;
    }
}
