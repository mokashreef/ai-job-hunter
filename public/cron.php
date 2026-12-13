<?php
declare(strict_types=1);

/**
 * AI Job Hunter — secured HTTP cron endpoint.
 *
 * Call it from any external scheduler:
 *   https://example.com/cron.php?secret=YOUR_CRON_SECRET
 *   https://example.com/cron.php?secret=YOUR_CRON_SECRET&task=sources
 *
 * The secret must match config/config.php (cron.secret). Requests without a
 * valid secret receive 403 and run nothing. Output is JSON so uptime monitors
 * can assert on {"ok":true}.
 *
 * Part of the Code Elta6ur ecosystem. Developed by Mohammad Abu Khashreef.
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Logger;
use App\Services\CronRunner;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$respond = static function (array $payload, int $status): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!Config::isInstalled()) {
    $respond(['ok' => false, 'error' => 'not_installed'], 503);
}

$expected = trim((string) Config::get('cron.secret', ''));
if ($expected === '' || $expected === 'CHANGE_ME_CRON_SECRET') {
    $respond(['ok' => false, 'error' => 'cron_secret_not_configured'], 503);
}

$provided = (string) ($_GET['secret'] ?? $_POST['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '');
if ($provided === '' || !hash_equals($expected, $provided)) {
    // Do not reveal whether the endpoint is configured.
    Logger::warning('Cron HTTP request rejected', ['ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
    $respond(['ok' => false, 'error' => 'forbidden'], 403);
}

$task = isset($_GET['task']) ? trim((string) $_GET['task']) : null;
if ($task === '' || $task === 'all') {
    $task = null;
}

@set_time_limit(1200);
@ignore_user_abort(true);
@ini_set('memory_limit', '256M');

$startedAt = microtime(true);
try {
    $results = CronRunner::run($task);
} catch (\Throwable $e) {
    Logger::error('Cron HTTP run failed', ['error' => $e->getMessage()]);
    $respond(['ok' => false, 'error' => 'cron_failed'], 500);
}

$failed = 0;
foreach ($results as $result) {
    if (empty($result['ok'])) {
        $failed++;
    }
}

$respond([
    'ok' => $failed === 0,
    'elapsed' => round(microtime(true) - $startedAt, 2),
    'task' => $task ?? 'all',
    'results' => $results,
], $failed === 0 ? 200 : 500);
