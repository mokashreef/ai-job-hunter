<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    /** @return array{allowed:bool,remaining:int,retry_after:int} */
    public static function hit(string $key, int $maxAttempts, int $windowSeconds): array
    {
        $hash = hash('sha256', $key);
        $now = time();
        $row = null;
        try {
            $row = Database::first('SELECT * FROM rate_limits WHERE key_hash = ? LIMIT 1', [$hash]);
        } catch (\Throwable) {
            // If the table is unavailable, fail open rather than blocking the app.
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }

        if ($row === null) {
            try {
                Database::insert('rate_limits', [
                    'key_hash'     => $hash,
                    'attempts'     => 1,
                    'window_start' => $now,
                    'created_at'   => now(),
                ]);
            } catch (\Throwable) {
                // Race: another request created the row; treat as allowed.
            }
            return ['allowed' => true, 'remaining' => max(0, $maxAttempts - 1), 'retry_after' => 0];
        }

        $windowStart = (int) $row['window_start'];
        if (($now - $windowStart) >= $windowSeconds) {
            Database::update('rate_limits', ['attempts' => 1, 'window_start' => $now], 'key_hash = ?', [$hash]);
            return ['allowed' => true, 'remaining' => max(0, $maxAttempts - 1), 'retry_after' => 0];
        }

        $attempts = (int) $row['attempts'];
        if ($attempts >= $maxAttempts) {
            return ['allowed' => false, 'remaining' => 0, 'retry_after' => max(1, $windowSeconds - ($now - $windowStart))];
        }

        Database::update('rate_limits', ['attempts' => $attempts + 1], 'key_hash = ?', [$hash]);
        return ['allowed' => true, 'remaining' => max(0, $maxAttempts - $attempts - 1), 'retry_after' => 0];
    }

    public static function clear(string $key): void
    {
        try {
            Database::delete('rate_limits', 'key_hash = ?', [hash('sha256', $key)]);
        } catch (\Throwable) {
            // ignore
        }
    }

    public static function cleanup(int $olderThanSeconds = 86400): int
    {
        $cutoff = time() - $olderThanSeconds;
        return Database::execute('DELETE FROM rate_limits WHERE window_start < ?', [$cutoff]);
    }
}
