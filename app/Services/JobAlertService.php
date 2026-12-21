<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Lang;
use App\Support\JobSearchFilters;

/**
 * Scans newly ingested jobs and notifies users whose saved searches match.
 *
 * A monotonic job-id watermark (last_job_alert_id) prevents duplicate alerts
 * and avoids missing jobs created in the same second as a previous run. Jobs
 * are only considered for a saved search created before (or at the same time
 * as) the job, so newly saved searches never alert on older listings.
 */
final class JobAlertService
{
    private const BATCH = 500;

    /** @return array{notified:int,matches:int} */
    public static function run(): array
    {
        $filters = Database::select('SELECT * FROM job_filters ORDER BY id ASC');
        if ($filters === []) {
            return ['notified' => 0, 'matches' => 0];
        }

        $watermark = max(0, (int) SystemService::get('last_job_alert_id', '0'));
        $oldestCreated = null;
        $parsedFilters = [];
        foreach ($filters as $filter) {
            $params = json_decode((string) ($filter['filters_json'] ?? ''), true);
            if (!is_array($params) || $params === []) {
                continue;
            }
            $createdAt = (string) ($filter['created_at'] ?? '');
            if ($oldestCreated === null || ($createdAt !== '' && $createdAt < $oldestCreated)) {
                $oldestCreated = $createdAt;
            }
            $parsedFilters[] = [
                'id' => (int) $filter['id'],
                'user_id' => (int) $filter['user_id'],
                'name' => (string) $filter['name'],
                'params' => $params,
                'created_at' => $createdAt,
            ];
        }
        if ($parsedFilters === []) {
            return ['notified' => 0, 'matches' => 0];
        }

        $sql = 'SELECT j.*, s.slug AS source_slug FROM jobs j'
            . ' LEFT JOIN job_sources s ON s.id = j.source_id'
            . " WHERE j.status = 'active' AND j.id > ?";
        $queryParams = [$watermark];
        if ($oldestCreated !== null && $oldestCreated !== '') {
            $sql .= ' AND j.created_at >= ?';
            $queryParams[] = $oldestCreated;
        }
        $sql .= ' ORDER BY j.id ASC LIMIT ' . self::BATCH;
        $jobs = Database::select($sql, $queryParams);
        if ($jobs === []) {
            return ['notified' => 0, 'matches' => 0];
        }

        $filtersById = [];
        foreach ($parsedFilters as $filter) {
            $filtersById[$filter['id']] = $filter;
        }

        $userMatches = [];
        $totalMatches = 0;
        $maxJobId = $watermark;
        foreach ($jobs as $job) {
            $jobId = (int) $job['id'];
            $maxJobId = max($maxJobId, $jobId);
            $jobCreated = (string) ($job['created_at'] ?? '');
            foreach ($parsedFilters as $filter) {
                if ($filter['created_at'] !== '' && $jobCreated !== '' && $jobCreated < $filter['created_at']) {
                    continue;
                }
                if (!JobSearchFilters::matches($job, $filter['params'])) {
                    continue;
                }
                $userMatches[$filter['user_id']][$filter['id']][] = $jobId;
                $totalMatches++;
            }
        }

        $notified = 0;
        if ($userMatches !== []) {
            $previousLocale = Lang::locale();
            try {
                foreach ($userMatches as $userId => $matchesByFilter) {
                    $locale = (string) Database::value(
                        'SELECT locale FROM user_settings WHERE user_id = ?',
                        [(int) $userId],
                        'en'
                    );
                    Lang::load($locale !== '' ? $locale : 'en', false);

                    foreach ($matchesByFilter as $filterId => $jobIds) {
                        $filter = $filtersById[$filterId] ?? null;
                        if ($filter === null) {
                            continue;
                        }
                        $count = count($jobIds);
                        $title = __('jobs.alert_title', ['name' => $filter['name']]);
                        $body = __('jobs.alert_body', ['count' => (string) $count]);
                        $link = $count === 1
                            ? '/jobs/' . $jobIds[0]
                            : '/jobs?' . http_build_query($filter['params']);

                        NotificationService::notify((int) $userId, 'job_alert', $title, $body, $link, true);
                        $notified++;
                    }
                }
            } finally {
                Lang::load($previousLocale, false);
            }
        }

        if ($maxJobId > $watermark) {
            SystemService::set('last_job_alert_id', $maxJobId);
        }

        return ['notified' => $notified, 'matches' => $totalMatches];
    }
}
