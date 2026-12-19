<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Services\JobSources\AbstractAdapter;
use App\Services\JobSources\JobSourceInterface;
use App\Services\JobSources\SourceException;
use App\Support\Skills;
use App\Support\Text;

final class JobIngestionService
{
    /** @return array{ok:bool,source:string,inserted:int,updated:int,skipped:int,error:?string} */
    public static function run(int $sourceId): array
    {
        $source = Database::first('SELECT * FROM job_sources WHERE id = ? LIMIT 1', [$sourceId]);
        if (!$source) {
            return ['ok' => false, 'source' => '', 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 'Source not found'];
        }
        return self::runSource($source);
    }

    /** @return array{ok:bool,source:string,inserted:int,updated:int,skipped:int,error:?string} */
    public static function runSource(array $source): array
    {
        $slug = (string) $source['slug'];
        $started = now();
        $logId = (int) Database::insert('cron_logs', [
            'task' => 'source:' . $slug,
            'status' => 'running',
            'processed' => 0,
            'started_at' => $started,
        ]);

        $stats = ['ok' => true, 'source' => $slug, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'error' => null];
        try {
            $adapter = SourceRegistry::make((string) $source['adapter'], $slug);
            $config = json_decode((string) ($source['config_json'] ?? '{}'), true);
            if (!is_array($config)) {
                $config = [];
            }
            if ($adapter instanceof AbstractAdapter) {
                $adapter->withConfig($config);
            }
            $rawJobs = $adapter->fetchJobs($config);
            foreach ($rawJobs as $raw) {
                if (!is_array($raw)) {
                    $stats['skipped']++;
                    continue;
                }
                $job = $adapter->normalizeJob($raw);
                if ($job === null || !$adapter->validateJob($job)) {
                    $stats['skipped']++;
                    continue;
                }
                $result = self::save($source, $job);
                if ($result === 'inserted') {
                    $stats['inserted']++;
                } elseif ($result === 'updated') {
                    $stats['updated']++;
                } else {
                    $stats['skipped']++;
                }
            }
            Database::update('job_sources', [
                'last_run_at' => now(),
                'last_status' => 'ok',
                'last_error' => null,
                'jobs_collected' => Database::count('jobs', 'source_id = ?', [$source['id']]),
                'updated_at' => now(),
            ], 'id = ?', [$source['id']]);
            Database::update('cron_logs', [
                'status' => 'success',
                'processed' => $stats['inserted'] + $stats['updated'],
                'message' => sprintf('inserted=%d updated=%d skipped=%d', $stats['inserted'], $stats['updated'], $stats['skipped']),
                'finished_at' => now(),
            ], 'id = ?', [$logId]);
            Logger::info('Job source ingested', ['source' => $slug] + $stats);
        } catch (\Throwable $e) {
            $stats['ok'] = false;
            $stats['error'] = mb_substr($e->getMessage(), 0, 1500);
            Database::update('job_sources', [
                'last_run_at' => now(),
                'last_status' => 'error',
                'last_error' => $stats['error'],
                'updated_at' => now(),
            ], 'id = ?', [$source['id']]);
            Database::update('cron_logs', [
                'status' => 'failed',
                'message' => $stats['error'],
                'finished_at' => now(),
            ], 'id = ?', [$logId]);
            Logger::error('Job source failed', ['source' => $slug, 'error' => $stats['error']]);
        }
        return $stats;
    }

    /**
     * @return 'inserted'|'updated'|'skipped'
     */
    public static function save(array $source, array $job): string
    {
        $title = Text::inline((string) $job['title'], 255);
        $company = Text::inline((string) $job['company'], 190);
        $url = self::normalizeUrl((string) $job['original_url']);
        $externalId = mb_substr((string) ($job['external_id'] ?? ''), 0, 190);
        if ($title === '' || $company === '' || $url === '') {
            return 'skipped';
        }
        $fingerprint = self::fingerprint($company, $title, (string) ($job['location'] ?? ''));
        $now = now();

        $expiresAt = $job['expires_at'] ?? null;
        $status = 'active';
        if ($expiresAt !== null && strtotime((string) $expiresAt) !== false && strtotime((string) $expiresAt) < time()) {
            $status = 'expired';
        }

        $data = [
            'title'              => $title,
            'company'            => $company,
            'company_logo'       => isset($job['company_logo']) ? mb_substr((string) $job['company_logo'], 0, 500) : null,
            'description'        => Text::maskSensitive((string) ($job['description'] ?? '')),
            'requirements'       => isset($job['requirements']) ? mb_substr((string) $job['requirements'], 0, 20000) : null,
            'location'           => isset($job['location']) ? mb_substr((string) $job['location'], 0, 255) : null,
            'country'            => isset($job['country']) ? strtoupper(substr((string) $job['country'], 0, 2)) : null,
            'location_scope'     => isset($job['location_scope']) ? mb_substr((string) $job['location_scope'], 0, 120) : null,
            'is_remote'          => in_array($job['is_remote'] ?? 'unknown', ['remote', 'hybrid', 'onsite'], true) ? $job['is_remote'] : 'unknown',
            'employment_type'    => isset($job['employment_type']) ? mb_substr((string) $job['employment_type'], 0, 40) : null,
            'experience_level'   => in_array($job['experience_level'] ?? 'unknown', ['internship', 'entry', 'junior', 'mid', 'senior', 'lead', 'executive'], true) ? $job['experience_level'] : 'unknown',
            'category'           => isset($job['category']) ? mb_substr((string) $job['category'], 0, 120) : null,
            'salary_min'         => isset($job['salary_min']) && is_numeric($job['salary_min']) ? (float) $job['salary_min'] : null,
            'salary_max'         => isset($job['salary_max']) && is_numeric($job['salary_max']) ? (float) $job['salary_max'] : null,
            'salary_currency'    => isset($job['salary_currency']) ? strtoupper(substr((string) $job['salary_currency'], 0, 3)) : null,
            'salary_period'      => isset($job['salary_period']) ? mb_substr((string) $job['salary_period'], 0, 20) : null,
            'required_skills'    => json_encode(array_values(array_unique((array) ($job['required_skills'] ?? []))), JSON_UNESCAPED_UNICODE),
            'tags'               => json_encode(array_values(array_unique((array) ($job['tags'] ?? []))), JSON_UNESCAPED_UNICODE),
            'original_url'       => mb_substr($url, 0, 700),
            'application_url'    => isset($job['application_url']) ? mb_substr(self::normalizeUrl((string) $job['application_url']), 0, 700) : null,
            'application_method' => in_array($job['application_method'] ?? 'external', ['email', 'api', 'external'], true) ? $job['application_method'] : 'external',
            'application_email'  => isset($job['application_email']) && filter_var((string) $job['application_email'], FILTER_VALIDATE_EMAIL) ? (string) $job['application_email'] : null,
            'published_at'       => $job['published_at'] ?? null,
            'expires_at'         => $expiresAt,
            'last_verified_at'   => $now,
            'status'             => $status,
            'eligibility_json'   => isset($job['eligibility_json']) ? (string) $job['eligibility_json'] : null,
            'fingerprint'        => $fingerprint,
            'updated_at'         => $now,
        ];

        $existing = null;
        if ($externalId !== '') {
            $existing = Database::first('SELECT * FROM jobs WHERE source_id = ? AND external_id = ? LIMIT 1', [$source['id'], $externalId]);
        }
        if (!$existing) {
            $existing = Database::first('SELECT * FROM jobs WHERE original_url = ? LIMIT 1', [$data['original_url']]);
        }
        if (!$existing) {
            $existing = Database::first('SELECT * FROM jobs WHERE fingerprint = ? LIMIT 1', [$fingerprint]);
        }

        if ($existing) {
            // Do not overwrite a manually closed job with an active status on refresh.
            if (($existing['status'] ?? '') === 'closed' && $status === 'active') {
                $data['status'] = 'closed';
            }
            try {
                Database::update('jobs', $data, 'id = ?', [$existing['id']]);
            } catch (\PDOException $e) {
                // A renamed listing can collide with another row's fingerprint.
                // Keep the stored fingerprint rather than failing the refresh.
                if (!Database::isUniqueViolation($e)) {
                    throw $e;
                }
                unset($data['fingerprint']);
                Database::update('jobs', $data, 'id = ?', [$existing['id']]);
            }
            self::syncSkills((int) $existing['id'], (array) ($job['required_skills'] ?? []));
            return 'updated';
        }

        $data['external_id'] = $externalId !== '' ? $externalId : mb_substr($fingerprint, 0, 64);
        $data['source_id'] = (int) $source['id'];
        $data['collected_at'] = $now;
        $data['created_at'] = $now;
        $id = Database::insert('jobs', $data);
        self::syncSkills($id, (array) ($job['required_skills'] ?? []));
        return 'inserted';
    }

    /** @param string[] $skills */
    private static function syncSkills(int $jobId, array $skills): void
    {
        Database::delete('job_skills', 'job_id = ?', [$jobId]);
        $seen = [];
        foreach (Skills::normalizeList($skills) as $canonical) {
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;
            try {
                Database::insert('job_skills', [
                    'job_id' => $jobId,
                    'skill' => Skills::display($canonical),
                    'normalized' => $canonical,
                ]);
            } catch (\Throwable) {
                // Unique race, safe to ignore.
            }
        }
    }

    public static function fingerprint(string $company, string $title, string $location): string
    {
        $normalize = static function (string $value): string {
            $value = Text::lower($value);
            $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;
            return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        };
        return hash('sha256', $normalize($company) . '|' . $normalize($title) . '|' . $normalize($location));
    }

    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return $url;
        }
        $scheme = strtolower($parts['scheme'] ?? 'https');
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '/';
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }
        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
            foreach (array_keys($query) as $key) {
                if (preg_match('/^(utm_|ref$|ref_|source$|gh_src$|lever-source$|trk$|tracking|mc_|_hs)/i', (string) $key)) {
                    unset($query[$key]);
                }
            }
            ksort($query);
        }
        $qs = http_build_query($query);
        return $scheme . '://' . $host . $path . ($qs !== '' ? '?' . $qs : '');
    }

    /** @return array{sources:int,inserted:int,updated:int,errors:int} */
    public static function runDue(int $maxSources = 2, int $cooldownMinutes = 20): array
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $cooldownMinutes * 60);
        $sources = Database::select(
            'SELECT * FROM job_sources WHERE enabled = 1 AND (last_run_at IS NULL OR last_run_at < ?) ORDER BY last_run_at ASC LIMIT ?',
            [$cutoff, $maxSources]
        );
        $out = ['sources' => 0, 'inserted' => 0, 'updated' => 0, 'errors' => 0];
        foreach ($sources as $source) {
            $result = self::runSource($source);
            $out['sources']++;
            $out['inserted'] += (int) $result['inserted'];
            $out['updated'] += (int) $result['updated'];
            if (!$result['ok']) {
                $out['errors']++;
            }
        }
        return $out;
    }
}
