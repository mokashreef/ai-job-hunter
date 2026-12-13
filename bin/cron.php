<?php
declare(strict_types=1);

/**
 * AI Job Hunter — CLI cron entry point.
 *
 * Usage (shared hosting control panel):
 *   php /home/USER/domains/example.com/public_html/bin/cron.php
 *   php bin/cron.php --task=sources
 *
 * Every task is locked against overlap. Exit code 0 means the run completed
 * (individual task failures are reported in the output and the cron log).
 *
 * Part of the Code Elta6ur ecosystem. Developed by Mohammad Abu Khashreef.
 */

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\CronRunner;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "This entry point is CLI only. Use /cron.php with the secret for HTTP cron.\n";
    exit(1);
}

if (!Config::isInstalled()) {
    fwrite(STDERR, "AI Job Hunter is not installed yet. Open /install first.\n");
    exit(1);
}

$task = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--task=')) {
        $task = substr($arg, 7);
    } elseif ($arg !== '' && $arg[0] !== '-') {
        $task = $arg;
    }
}
$task = ($task === null || $task === '' || $task === 'all') ? null : $task;

@set_time_limit(1200);
@ini_set('memory_limit', '256M');

$startedAt = microtime(true);
try {
    $results = CronRunner::run($task);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Cron run failed: ' . $e->getMessage() . "\n");
    exit(1);
}
$elapsed = round(microtime(true) - $startedAt, 2);

$failed = 0;
foreach ($results as $name => $result) {
    if (empty($result['ok'])) {
        $failed++;
    }
    $status = empty($result['ok']) ? 'FAIL' : (empty($result['skipped']) ? 'ok' : 'skip');
    $line = sprintf('[%s] %-12s processed=%d %s', $status, $name, (int) ($result['processed'] ?? 0), (string) ($result['message'] ?? ''));
    echo $line . PHP_EOL;
}
echo sprintf('Done in %ss. Tasks: %d, failed: %d.' . PHP_EOL, $elapsed, count($results), $failed);

exit($failed > 0 ? 2 : 0);
