<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Queue;
use App\Core\RateLimiter;
use App\Core\Schema;

/**
 * Scheduled work for shared hosting: every task is short, locked against
 * overlap, and safe to run from either the CLI or a secured HTTP cron URL.
 */
final class CronRunner
{
    private const TASKS = ['maintenance', 'sources', 'verify', 'matches', 'emails', 'queue', 'autoapply', 'digest', 'reminders', 'alerts'];

    /** @return string[] */
    public static function tasks(): array
    {
        return self::TASKS;
    }

    /**
     * @return array<string,array{ok:bool,processed:int,message:string,skipped?:bool}>
     */
    public static function run(?string $only = null): array
    {
        if ($only !== null && $only !== 'all' && !in_array($only, self::TASKS, true)) {
            return [$only => ['ok' => false, 'processed' => 0, 'message' => 'unknown_task']];
        }
        if (!self::acquire('cron:master', 1200)) {
            return ['all' => ['ok' => true, 'processed' => 0, 'message' => 'already_running', 'skipped' => true]];
        }

        $run = ($only === null || $only === 'all') ? self::TASKS : [$only];
        $results = [];
        foreach ($run as $task) {
            if (!self::acquire('cron:' . $task, 900)) {
                $results[$task] = ['ok' => true, 'processed' => 0, 'message' => 'locked', 'skipped' => true];
                continue;
            }
            $started = now();
            $logId = 0;
            try {
                $logId = (int) Database::insert('cron_logs', [
                    'task' => $task,
                    'status' => 'running',
                    'processed' => 0,
                    'started_at' => $started,
                ]);
            } catch (\Throwable) {
                // Logging is optional; the task still runs.
            }
            try {
                [$processed, $message] = self::execute($task);
                if ($logId > 0) {
                    Database::update('cron_logs', [
                        'status' => 'success',
                        'processed' => $processed,
                        'message' => mb_substr($message, 0, 2000),
                        'finished_at' => now(),
                    ], 'id = ?', [$logId]);
                }
                $results[$task] = ['ok' => true, 'processed' => $processed, 'message' => $message];
            } catch (\Throwable $e) {
                $message = mb_substr($e->getMessage(), 0, 1500);
                if ($logId > 0) {
                    try {
                        Database::update('cron_logs', [
                            'status' => 'failed',
                            'message' => $message,
                            'finished_at' => now(),
                        ], 'id = ?', [$logId]);
                    } catch (\Throwable) {
                        // ignore
                    }
                }
                Logger::error('Cron task failed', ['task' => $task, 'error' => $message]);
                $results[$task] = ['ok' => false, 'processed' => 0, 'message' => $message];
            } finally {
                self::release('cron:' . $task);
            }
        }
        self::release('cron:master');
        return $results;
    }

    /** @return array{0:int,1:string} */
    private static function execute(string $task): array
    {
        return match ($task) {
            'maintenance' => self::maintenance(),
            'sources' => self::sources(),
            'verify' => self::verify(),
            'matches' => self::matches(),
            'emails' => self::emails(),
            'queue' => self::queue(),
            'autoapply' => self::autoapply(),
            'digest' => self::digest(),
            'reminders' => self::reminders(),
            'alerts' => self::alerts(),
            default => throw new \RuntimeException('Unknown task'),
        };
    }

    /** @return array{0:int,1:string} */
    private static function sources(): array
    {
        $result = JobIngestionService::runDue(3, 15);
        return [
            $result['inserted'] + $result['updated'],
            sprintf('sources=%d inserted=%d updated=%d errors=%d', $result['sources'], $result['inserted'], $result['updated'], $result['errors']),
        ];
    }

    /** @return array{0:int,1:string} */
    private static function verify(): array
    {
        $result = JobVerificationService::verifyBatch(8);
        return [$result['checked'], sprintf('checked=%d closed=%d inconclusive=%d', $result['checked'], $result['closed'], $result['failed'])];
    }

    /** @return array{0:int,1:string} */
    private static function matches(): array
    {
        $result = MatchService::recomputeStale(15);
        return [$result['computed'], sprintf('users=%d computed=%d', $result['users'], $result['computed'])];
    }

    /** @return array{0:int,1:string} */
    private static function emails(): array
    {
        if (Mailer::driver() === 'log') {
            return [0, 'mail driver is log; queued email left untouched'];
        }
        $rows = Database::select("SELECT * FROM email_queue WHERE status = 'pending' ORDER BY id ASC LIMIT 20");
        $sent = 0;
        foreach ($rows as $row) {
            $result = Mailer::send(
                (string) $row['to_email'],
                (string) $row['subject'],
                (string) ($row['body_html'] ?? ''),
                $row['body_text'] !== null ? (string) $row['body_text'] : null
            );
            if ($result['ok']) {
                $sent++;
                Database::update('email_queue', [
                    'status' => 'sent',
                    'attempts' => (int) $row['attempts'] + 1,
                    'sent_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ], 'id = ?', [$row['id']]);
            } else {
                $attempts = (int) $row['attempts'] + 1;
                Database::update('email_queue', [
                    'status' => $attempts >= 3 ? 'failed' : 'pending',
                    'attempts' => $attempts,
                    'last_error' => mb_substr((string) $result['error'], 0, 1000),
                    'updated_at' => now(),
                ], 'id = ?', [$row['id']]);
            }
        }
        return [$sent, sprintf('queued=%d sent=%d', count($rows), $sent)];
    }

    /** @return array{0:int,1:string} */
    private static function queue(): array
    {
        $processed = 0;
        for ($i = 0; $i < 15; $i++) {
            $job = Queue::reserve();
            if ($job === null) {
                break;
            }
            $payload = json_decode((string) ($job['payload'] ?? '{}'), true);
            $payload = is_array($payload) ? $payload : [];
            try {
                switch ((string) $job['type']) {
                    case 'application.generate':
                        $result = ApplicationService::generatePackage((int) ($payload['application_id'] ?? 0), (int) ($payload['user_id'] ?? 0));
                        if (!$result['ok']) {
                            throw new \RuntimeException((string) $result['error']);
                        }
                        break;
                    case 'application.submit':
                        $result = ApplicationService::submit((int) ($payload['application_id'] ?? 0), (int) ($payload['user_id'] ?? 0), true);
                        if (!$result['ok'] && ($result['error'] ?? '') === 'send_failed') {
                            throw new \RuntimeException('send_failed');
                        }
                        break;
                    case 'matches.recompute':
                        MatchService::recomputeForUser((int) ($payload['user_id'] ?? 0), (int) ($payload['limit'] ?? 200), true);
                        break;
                    default:
                        throw new \RuntimeException('Unknown queue type: ' . $job['type']);
                }
                Queue::complete((int) $job['id']);
                $processed++;
            } catch (\Throwable $e) {
                Queue::fail($job, $e->getMessage());
            }
        }
        return [$processed, sprintf('processed=%d queued=%d', $processed, Queue::size())];
    }

    /** @return array{0:int,1:string} */
    private static function autoapply(): array
    {
        $result = AutoApplyService::run(3);
        return [
            $result['prepared'] + $result['submitted'],
            sprintf('users=%d prepared=%d submitted=%d', $result['users'], $result['prepared'], $result['submitted']),
        ];
    }

    /** @return array{0:int,1:string} */
    private static function digest(): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - 86400);
        $rows = Database::select(
            "SELECT m.user_id, COUNT(*) AS total, MAX(m.score) AS best"
            . ' FROM job_match_results m JOIN users u ON u.id = m.user_id'
            . " WHERE m.computed_at >= ? AND m.score >= 80 AND u.status = 'active'"
            . ' GROUP BY m.user_id ORDER BY best DESC LIMIT 30',
            [$since]
        );
        $previous = Lang::locale();
        $created = 0;
        foreach ($rows as $row) {
            $userId = (int) $row['user_id'];
            $already = Database::value(
                "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'match' AND created_at >= ?",
                [$userId, gmdate('Y-m-d H:i:s', time() - 20 * 3600)],
                0
            );
            if ((int) $already > 0) {
                continue;
            }
            $locale = (string) Database::value('SELECT locale FROM user_settings WHERE user_id = ?', [$userId], 'en');
            Lang::load($locale !== '' ? $locale : 'en', false);
            $best = Database::first(
                "SELECT j.title, j.company, j.id FROM job_match_results m JOIN jobs j ON j.id = m.job_id"
                . " WHERE m.user_id = ? AND m.score >= 80 AND j.status = 'active'"
                . ' ORDER BY m.score DESC LIMIT 1',
                [$userId]
            );
            if ($best) {
                NotificationService::notify(
                    $userId,
                    'match',
                    __('notifications.digest_title', ['count' => (string) $row['total']]),
                    __('notifications.digest_body', ['title' => (string) $best['title'], 'company' => (string) $best['company']]),
                    '/jobs/' . $best['id'],
                    true
                );
                $created++;
            }
        }
        Lang::load($previous, false);
        return [$created, sprintf('notified=%d candidates=%d', $created, count($rows))];
    }

    /** @return array{0:int,1:string} */
    private static function reminders(): array
    {
        $today = gmdate('Y-m-d');
        $rows = Database::select(
            "SELECT a.id, a.user_id, a.follow_up_at, j.title, j.company"
            . ' FROM applications a'
            . ' JOIN jobs j ON j.id = a.job_id'
            . ' JOIN users u ON u.id = a.user_id'
            . " WHERE a.follow_up_at IS NOT NULL AND a.follow_up_at <= ?"
            . " AND a.status NOT IN ('rejected','withdrawn')"
            . " AND u.status = 'active'"
            . ' ORDER BY a.follow_up_at ASC LIMIT 100',
            [$today]
        );
        $previous = Lang::locale();
        $created = 0;
        foreach ($rows as $row) {
            $userId = (int) $row['user_id'];
            $link = '/applications/' . (int) $row['id'];
            $locale = (string) Database::value('SELECT locale FROM user_settings WHERE user_id = ?', [$userId], 'en');
            Lang::load($locale !== '' ? $locale : 'en', false);
            $createdThis = NotificationService::notifyOnce(
                $userId,
                'follow_up',
                __('notifications.follow_up_title'),
                __('notifications.follow_up_body', ['job' => (string) $row['title'] . ' — ' . (string) $row['company']]),
                $link,
                24
            );
            if ($createdThis) {
                $created++;
            }
        }
        Lang::load($previous, false);
        return [$created, sprintf('notified=%d due=%d', $created, count($rows))];
    }

    /** @return array{0:int,1:string} */
    private static function alerts(): array
    {
        $result = JobAlertService::run();
        return [$result['notified'], sprintf('notified=%d matches=%d', $result['notified'], $result['matches'])];
    }

    /** @return array{0:int,1:string} */
    private static function maintenance(): array
    {
        $now = now();
        $processed = 0;
        if ((int) SystemService::get('schema_version', 0) < Schema::VERSION) {
            $processed += Schema::upgrade(Database::connection(), Database::driver());
            SystemService::set('schema_version', Schema::VERSION);
        }
        $processed += Database::execute(
            "UPDATE jobs SET status = 'expired', updated_at = ? WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < ?",
            [$now, $now]
        );
        $retention = (int) Database::value('SELECT value FROM system_settings WHERE setting_key = ?', ['job_retention_days'], 60);
        if ($retention > 0) {
            $cutoff = gmdate('Y-m-d H:i:s', time() - $retention * 86400);
            $processed += Database::execute(
                "DELETE FROM jobs WHERE status IN ('closed','expired') AND updated_at IS NOT NULL AND updated_at < ?",
                [$cutoff]
            );
        }
        $processed += Database::execute('DELETE FROM email_verifications WHERE expires_at < ? AND used_at IS NOT NULL', [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
        $processed += Database::execute('DELETE FROM password_resets WHERE expires_at < ?', [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
        $processed += Database::execute('DELETE FROM task_locks WHERE expires_at < ?', [$now]);
        $processed += Database::execute('DELETE FROM cron_logs WHERE started_at < ?', [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]);
        $processed += Database::execute("DELETE FROM email_queue WHERE status IN ('sent','failed') AND created_at < ?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        $processed += RateLimiter::cleanup(86400);
        $processed += Queue::cleanup(14);
        return [$processed, 'housekeeping complete'];
    }

    public static function acquire(string $lockName, int $ttlSeconds): bool
    {
        $now = now();
        try {
            Database::delete('task_locks', 'expires_at < ?', [$now]);
        } catch (\Throwable) {
            return true;
        }
        try {
            Database::insert('task_locks', [
                'lock_name' => mb_substr($lockName, 0, 80),
                'owner' => mb_substr((gethostname() ?: 'host') . ':' . getmypid(), 0, 120),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + max(30, $ttlSeconds)),
                'created_at' => $now,
            ]);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function release(string $lockName): void
    {
        try {
            Database::delete('task_locks', 'lock_name = ?', [$lockName]);
        } catch (\Throwable) {
            // ignore
        }
    }
}
