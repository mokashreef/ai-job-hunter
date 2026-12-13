<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Persists deterministic match results so the dashboard and job board can sort
 * without recomputing every posting on every request. Job detail pages always
 * recompute live so the explanation matches what the user sees.
 */
final class MatchService
{
    /** @return array<string,mixed> */
    public static function computeForJob(array $job, array $bundle): array
    {
        foreach (['required_skills', 'tags'] as $field) {
            if (isset($job[$field]) && is_string($job[$field])) {
                $decoded = json_decode((string) $job[$field], true);
                $job[$field] = is_array($decoded) ? $decoded : [];
            }
        }
        return MatchingEngine::compute(
            $job,
            $bundle['profile'] ?? [],
            $bundle['skills'] ?? [],
            $bundle['languages'] ?? [],
            $bundle['experiences'] ?? [],
            $bundle['education'] ?? []
        );
    }

    public static function store(int $userId, int $jobId, array $result): void
    {
        $payload = [
            'breakdown'   => $result['breakdown'] ?? [],
            'strengths'   => $result['strengths'] ?? [],
            'eligibility' => $result['eligibility'] ?? null,
        ];
        Database::upsert('job_match_results', [
            'user_id'        => $userId,
            'job_id'         => $jobId,
            'score'          => (int) ($result['score'] ?? 0),
            'breakdown_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'matched_skills' => json_encode($result['matched_skills'] ?? [], JSON_UNESCAPED_UNICODE),
            'missing_skills' => json_encode($result['missing_skills'] ?? [], JSON_UNESCAPED_UNICODE),
            'disqualifiers'  => json_encode($result['disqualifiers'] ?? [], JSON_UNESCAPED_UNICODE),
            'engine'         => (string) ($result['engine'] ?? 'local'),
            'computed_at'    => now(),
        ], ['user_id', 'job_id']);
    }

    /** Rebuild a stored match row into the shape views expect. */
    public static function decode(array $row): array
    {
        $payload = json_decode((string) ($row['breakdown_json'] ?? '{}'), true) ?: [];
        return [
            'score'          => (int) ($row['score'] ?? 0),
            'breakdown'      => $payload['breakdown'] ?? [],
            'strengths'      => $payload['strengths'] ?? [],
            'eligibility'    => $payload['eligibility'] ?? null,
            'matched_skills' => json_decode((string) ($row['matched_skills'] ?? '[]'), true) ?: [],
            'missing_skills' => json_decode((string) ($row['missing_skills'] ?? '[]'), true) ?: [],
            'disqualifiers'  => json_decode((string) ($row['disqualifiers'] ?? '[]'), true) ?: [],
            'engine'         => (string) ($row['engine'] ?? 'local'),
            'computed_at'    => (string) ($row['computed_at'] ?? ''),
        ];
    }

    public static function forJob(int $userId, array $job, bool $store = true): array
    {
        $bundle = ProfileService::load($userId);
        $result = self::computeForJob($job, $bundle);
        if ($store) {
            self::store($userId, (int) $job['id'], $result);
        }
        return $result;
    }

    public static function cachedFor(int $userId, int $jobId): ?array
    {
        $row = Database::first('SELECT * FROM job_match_results WHERE user_id = ? AND job_id = ? LIMIT 1', [$userId, $jobId]);
        return $row ? self::decode($row) : null;
    }

    /**
     * Compute matches for the newest active jobs. Existing fresh results are
     * reused unless $force is set.
     * @return array{computed:int,skipped:int}
     */
    public static function recomputeForUser(int $userId, int $limit = 300, bool $force = false): array
    {
        $bundle = ProfileService::load($userId);
        if (!ProfileService::hasMinimumProfile($bundle)) {
            return ['computed' => 0, 'skipped' => 0];
        }
        $limit = max(1, min(1000, $limit));
        $jobs = Database::select(
            "SELECT * FROM jobs WHERE status = 'active' ORDER BY COALESCE(published_at, collected_at) DESC LIMIT " . $limit
        );
        $fresh = [];
        if (!$force) {
            $cutoff = gmdate('Y-m-d H:i:s', time() - 12 * 3600);
            foreach (Database::select('SELECT job_id, computed_at FROM job_match_results WHERE user_id = ?', [$userId]) as $row) {
                if ((string) $row['computed_at'] >= $cutoff) {
                    $fresh[(int) $row['job_id']] = true;
                }
            }
        }
        $computed = 0;
        $skipped = 0;
        foreach ($jobs as $job) {
            if (isset($fresh[(int) $job['id']])) {
                $skipped++;
                continue;
            }
            $result = self::computeForJob($job, $bundle);
            self::store($userId, (int) $job['id'], $result);
            $computed++;
        }
        return ['computed' => $computed, 'skipped' => $skipped];
    }

    /**
     * @return array<int,array<string,mixed>> jobs with 'match' key
     */
    public static function top(int $userId, int $limit = 20, ?int $minScore = null): array
    {
        $limit = max(1, min(100, $limit));
        $sql = 'SELECT j.*, m.score, m.breakdown_json, m.matched_skills, m.missing_skills, m.disqualifiers, m.engine, m.computed_at'
            . ' FROM job_match_results m JOIN jobs j ON j.id = m.job_id'
            . " WHERE m.user_id = ? AND j.status = 'active'";
        $params = [$userId];
        if ($minScore !== null) {
            $sql .= ' AND m.score >= ?';
            $params[] = $minScore;
        }
        $sql .= ' ORDER BY m.score DESC, COALESCE(j.published_at, j.collected_at) DESC LIMIT ' . $limit;
        $rows = Database::select($sql, $params);
        $out = [];
        foreach ($rows as $row) {
            $row['match'] = self::decode($row);
            $out[] = $row;
        }
        return $out;
    }

    /** @return array{users:int,computed:int} */
    public static function recomputeStale(int $maxUsers = 20): array
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - 24 * 3600);
        $users = Database::select(
            'SELECT p.user_id FROM user_profiles p'
            . ' LEFT JOIN job_match_results m ON m.user_id = p.user_id'
            . ' WHERE p.full_name IS NOT NULL AND (m.computed_at IS NULL OR m.computed_at < ?)'
            . ' GROUP BY p.user_id ORDER BY MAX(m.computed_at) ASC LIMIT ' . max(1, $maxUsers),
            [$cutoff]
        );
        $computed = 0;
        foreach ($users as $row) {
            $result = self::recomputeForUser((int) $row['user_id'], 200);
            $computed += $result['computed'];
        }
        return ['users' => count($users), 'computed' => $computed];
    }

    /** @return array{total:int,strong:int,eligible:int} */
    public static function summary(int $userId): array
    {
        return [
            'total' => Database::count('job_match_results', 'user_id = ?', [$userId]),
            'strong' => Database::count('job_match_results', 'user_id = ? AND score >= 75', [$userId]),
            'eligible' => (int) Database::value(
                "SELECT COUNT(*) FROM job_match_results m JOIN jobs j ON j.id = m.job_id WHERE m.user_id = ? AND m.score >= 55 AND j.status = 'active'",
                [$userId],
                0
            ),
        ];
    }
}
