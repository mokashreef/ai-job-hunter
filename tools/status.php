#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;

/**
 * Read-only operational summary: environment, mail, cron secret state,
 * admins, AI providers and queue sizes. Never prints a secret value.
 *
 *   php tools/status.php
 *
 * CLI only: a web request gets a 404 and nothing runs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$flag = static fn (mixed $value): string => ((string) ($value ?? '')) === '' ? 'empty' : 'set';

$mail = (array) Config::get('mail', []);
printf("app.env=%s debug=%s url=%s\n", (string) Config::get('app.env'), Config::get('app.debug') ? 'on' : 'off', (string) Config::get('app.url'));
printf(
    "mail.driver=%s host=%s:%s user=%s from=%s password=%s\n",
    (string) ($mail['driver'] ?? ''),
    (string) ($mail['host'] ?? ''),
    (string) ($mail['port'] ?? ''),
    (string) ($mail['username'] ?? ''),
    (string) ($mail['from_email'] ?? ''),
    $flag($mail['password'] ?? '')
);
printf("cron.secret=%s\n", $flag(Config::get('cron.secret')));

try {
    $admins = Database::select("SELECT id, email, last_login_at FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id");
    printf("admins=%d\n", count($admins));
    foreach ($admins as $admin) {
        printf("  admin %s last_login=%s\n", (string) $admin['email'], (string) ($admin['last_login_at'] ?? 'never'));
    }
    $enabled = array_map(
        static fn (array $row): string => (string) $row['slug'],
        Database::select('SELECT slug FROM ai_providers WHERE enabled = 1 ORDER BY slug')
    );
    printf("ai.providers=%s\n", $enabled === [] ? 'none' : implode(',', $enabled));
    printf(
        "ai.user_keys=%d\n",
        Database::count('user_ai_settings', "enabled = 1 AND api_key_encrypted IS NOT NULL AND api_key_encrypted <> ''")
    );
    printf(
        "data jobs=%d applications=%d users=%d queue=%d\n",
        Database::count('jobs'),
        Database::count('applications'),
        Database::count('users'),
        Database::count('queue_jobs')
    );
    printf("installed.version=%s\n", (string) Database::value('SELECT value FROM system_settings WHERE setting_key = ?', ['installed_version'], 'unknown'));
} catch (\Throwable $e) {
    fwrite(STDERR, 'status query failed: ' . $e->getMessage() . "\n");
    exit(1);
}

exit(0);
