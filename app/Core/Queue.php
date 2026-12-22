<?php
declare(strict_types=1);

namespace App\Core;

final class Queue
{
    public const DEFAULT = 'default';

    public static function push(string $type, array $payload = [], int $delaySeconds = 0, string $queue = self::DEFAULT): int
    {
        $now = now();
        return Database::insert('queue_jobs', [
            'queue'        => $queue,
            'type'         => $type,
            'payload'      => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'available_at' => $delaySeconds > 0 ? gmdate('Y-m-d H:i:s', time() + $delaySeconds) : $now,
            'attempts'     => 0,
            'max_attempts' => 3,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
    }

    public static function reserve(string $queue = self::DEFAULT, int $staleAfter = 900): ?array
    {
        $now = now();
        $stale = gmdate('Y-m-d H:i:s', time() - $staleAfter);
        $row = Database::first(
            'SELECT * FROM queue_jobs WHERE queue = ? AND available_at <= ? AND (reserved_at IS NULL OR reserved_at < ?) ORDER BY id ASC LIMIT 1',
            [$queue, $now, $stale]
        );
        if ($row === null) {
            return null;
        }
        $updated = Database::execute(
            'UPDATE queue_jobs SET reserved_at = ?, attempts = attempts + 1, updated_at = ? WHERE id = ? AND (reserved_at IS NULL OR reserved_at < ?)',
            [$now, $now, $row['id'], $stale]
        );
        if ($updated !== 1) {
            return null;
        }
        $row['attempts'] = (int) $row['attempts'] + 1;
        return $row;
    }

    public static function complete(int $id): void
    {
        Database::delete('queue_jobs', 'id = ?', [$id]);
    }

    public static function release(int $id, int $delaySeconds = 60): void
    {
        Database::update('queue_jobs', [
            'reserved_at'  => null,
            'available_at' => gmdate('Y-m-d H:i:s', time() + $delaySeconds),
            'updated_at'   => now(),
        ], 'id = ?', [$id]);
    }

    public static function fail(array $job, string $error): void
    {
        $attempts = (int) ($job['attempts'] ?? 1);
        $max = (int) ($job['max_attempts'] ?? 3);
        if ($attempts < $max) {
            Database::update('queue_jobs', [
                'reserved_at'  => null,
                'last_error'   => mb_substr($error, 0, 2000),
                'available_at' => gmdate('Y-m-d H:i:s', time() + min(900, 30 * (2 ** $attempts))),
                'updated_at'   => now(),
            ], 'id = ?', [$job['id']]);
            return;
        }
        Database::insert('failed_jobs', [
            'queue'      => (string) $job['queue'],
            'type'       => (string) $job['type'],
            'payload'    => (string) $job['payload'],
            'error'      => mb_substr($error, 0, 4000),
            'attempts'   => $attempts,
            'failed_at'  => now(),
            'created_at' => now(),
        ]);
        Database::delete('queue_jobs', 'id = ?', [$job['id']]);
    }

    public static function retryFailed(int $limit = 50): int
    {
        $limit = max(1, min(200, $limit));
        $rows = Database::select('SELECT * FROM failed_jobs ORDER BY id ASC LIMIT ' . $limit);
        $count = 0;
        foreach ($rows as $row) {
            $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
            self::push(
                (string) $row['type'],
                is_array($payload) ? $payload : [],
                0,
                (string) ($row['queue'] ?? self::DEFAULT)
            );
            Database::delete('failed_jobs', 'id = ?', [(int) $row['id']]);
            $count++;
        }
        return $count;
    }

    public static function size(string $queue = self::DEFAULT): int
    {
        return Database::count('queue_jobs', 'queue = ?', [$queue]);
    }

    public static function cleanup(int $days = 14): int
    {
        return Database::execute('DELETE FROM queue_jobs WHERE available_at < ?', [gmdate('Y-m-d H:i:s', time() - $days * 86400)]);
    }
}
