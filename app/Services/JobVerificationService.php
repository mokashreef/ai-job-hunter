<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Http;
use App\Core\Logger;

final class JobVerificationService
{
    /**
     * Check that sampled active listings still resolve. A 404/410 closes the
     * job; 401/403/429/5xx are treated as inconclusive (we never close a job
     * because a site blocks bots).
     * @return array{checked:int,closed:int,failed:int}
     */
    public static function verifyBatch(int $limit = 25): array
    {
        $jobs = Database::select(
            "SELECT id, original_url, expires_at FROM jobs WHERE status = 'active' AND original_url IS NOT NULL ORDER BY COALESCE(last_verified_at, collected_at) ASC LIMIT ?",
            [$limit]
        );
        $checked = 0;
        $closed = 0;
        $failed = 0;
        $now = now();
        foreach ($jobs as $job) {
            if (!empty($job['expires_at']) && strtotime((string) $job['expires_at']) !== false && strtotime((string) $job['expires_at']) < time()) {
                Database::update('jobs', ['status' => 'expired', 'last_verified_at' => $now, 'updated_at' => $now], 'id = ?', [$job['id']]);
                $closed++;
                continue;
            }
            $response = Http::request('GET', (string) $job['original_url'], [
                'timeout' => 12,
                'headers' => ['Range: bytes=0-2048', 'Accept: text/html,*/*'],
                'follow' => true,
            ]);
            $checked++;
            $status = (int) $response['status'];
            if (in_array($status, [404, 410], true) && $response['error'] !== 'Request failed') {
                Database::update('jobs', ['status' => 'closed', 'last_verified_at' => $now, 'updated_at' => $now], 'id = ?', [$job['id']]);
                $closed++;
            } elseif ($status >= 200 && $status < 400) {
                Database::update('jobs', ['last_verified_at' => $now, 'updated_at' => $now], 'id = ?', [$job['id']]);
            } else {
                // Inconclusive: keep the listing but record the attempt.
                Database::update('jobs', ['last_verified_at' => $now], 'id = ?', [$job['id']]);
                $failed++;
            }
            usleep(200000);
        }
        Logger::info('Job verification batch complete', ['checked' => $checked, 'closed' => $closed, 'failed' => $failed]);
        return ['checked' => $checked, 'closed' => $closed, 'failed' => $failed];
    }
}
