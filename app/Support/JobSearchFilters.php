<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Canonical job-board filter semantics shared by the listing, saved searches
 * and job alerts so all three always agree on what a filter means.
 */
final class JobSearchFilters
{
    public const SORTS = ['latest', 'salary', 'match'];
    public const REMOTE = ['remote', 'hybrid', 'onsite'];
    public const SINCE_DAYS = [1, 7, 30];
    public const LEVELS = ['internship', 'entry', 'junior', 'mid', 'senior', 'lead', 'executive'];
    public const SAVEABLE = ['q', 'remote', 'type', 'level', 'country', 'source', 'salary_min', 'since'];
    private const MAX_SALARY_MIN = 100000000;

    /**
     * Validate and canonicalize raw filter input from a request or saved JSON.
     *
     * @param array<string,mixed> $input
     * @return array{q:string,remote:string,type:string,level:string,country:string,source:string,sort:string,salary_min:int,since:int}
     */
    public static function normalize(array $input): array
    {
        $q = str_replace(["\0", "\r"], '', (string) ($input['q'] ?? ''));
        $q = mb_substr(trim($q), 0, 120);

        $remote = (string) ($input['remote'] ?? '');
        if (!in_array($remote, self::REMOTE, true)) {
            $remote = '';
        }

        $type = (string) ($input['type'] ?? '');
        if ($type !== '' && !array_key_exists($type, JobTypes::options())) {
            $type = '';
        }

        $level = (string) ($input['level'] ?? '');
        if ($level !== '' && !in_array($level, self::LEVELS, true)) {
            $level = '';
        }

        $country = strtoupper(trim((string) ($input['country'] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $country = '';
        }

        $source = strtolower(trim((string) ($input['source'] ?? '')));
        if ($source !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{0,59}$/', $source) !== 1) {
            $source = '';
        }

        $sort = (string) ($input['sort'] ?? 'latest');
        if (!in_array($sort, self::SORTS, true)) {
            $sort = 'latest';
        }

        $salaryRaw = $input['salary_min'] ?? 0;
        $salaryMin = is_numeric($salaryRaw)
            ? max(0, min(self::MAX_SALARY_MIN, (int) round((float) $salaryRaw)))
            : 0;

        $sinceRaw = $input['since'] ?? 0;
        $since = is_numeric($sinceRaw) ? (int) $sinceRaw : 0;
        if (!in_array($since, self::SINCE_DAYS, true)) {
            $since = 0;
        }

        return [
            'q'          => $q,
            'remote'     => $remote,
            'type'       => $type,
            'level'      => $level,
            'country'    => $country,
            'source'     => $source,
            'sort'       => $sort,
            'salary_min' => $salaryMin,
            'since'      => $since,
        ];
    }

    /**
     * Only the meaningful filter fields are stored for saved searches/alerts.
     *
     * @param array<string,mixed> $filters normalized filters
     * @return array<string,string|int>
     */
    public static function saveable(array $filters): array
    {
        $filters = self::normalize($filters);
        $out = [];
        foreach (['q', 'remote', 'type', 'level', 'country', 'source'] as $key) {
            if (($filters[$key] ?? '') !== '') {
                $out[$key] = $filters[$key];
            }
        }
        if ((int) ($filters['salary_min'] ?? 0) > 0) {
            $out['salary_min'] = (int) $filters['salary_min'];
        }
        if ((int) ($filters['since'] ?? 0) > 0) {
            $out['since'] = (int) $filters['since'];
        }
        return $out;
    }

    /**
     * SQL conditions for active job listings (aliases: j = jobs, s = job_sources).
     *
     * @param array<string,mixed> $filters normalized filters
     * @param array<int,mixed> $params appended with bound values
     * @return string[]
     */
    public static function where(array $filters, array &$params, ?int $now = null): array
    {
        $f = self::normalize($filters);
        $where = [];

        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(LOWER(j.title) LIKE ? OR LOWER(j.company) LIKE ? OR LOWER(j.description) LIKE ?'
                . ' OR LOWER(COALESCE(j.required_skills, \'[]\')) LIKE ? OR LOWER(COALESCE(j.tags, \'[]\')) LIKE ?)';
            array_push($params, mb_strtolower($like), mb_strtolower($like), mb_strtolower($like), mb_strtolower($like), mb_strtolower($like));
        }
        if ($f['remote'] !== '') {
            $where[] = 'j.is_remote = ?';
            $params[] = $f['remote'];
        }
        if ($f['type'] !== '') {
            $where[] = 'j.employment_type = ?';
            $params[] = $f['type'];
        }
        if ($f['level'] !== '') {
            $where[] = 'j.experience_level = ?';
            $params[] = $f['level'];
        }
        if ($f['country'] !== '') {
            $where[] = '(j.country = ? OR j.country IS NULL)';
            $params[] = $f['country'];
        }
        if ($f['source'] !== '') {
            $where[] = 's.slug = ?';
            $params[] = $f['source'];
        }
        if ($f['salary_min'] > 0) {
            $annual = Salary::annualSql('COALESCE(j.salary_max, j.salary_min)', 'j.salary_period');
            $where[] = "(COALESCE(j.salary_max, j.salary_min) IS NOT NULL AND {$annual} >= (? + 0))";
            $params[] = $f['salary_min'];
        }
        if ($f['since'] > 0) {
            $cutoff = gmdate('Y-m-d H:i:s', ($now ?? time()) - $f['since'] * 86400);
            $where[] = 'COALESCE(j.published_at, j.collected_at) >= ?';
            $params[] = $cutoff;
        }

        return $where;
    }

    /**
     * In-memory match used by the alerts scanner.
     *
     * @param array<string,mixed> $job
     * @param array<string,mixed> $filters stored saved-search filters
     */
    public static function matches(array $job, array $filters, ?int $now = null): bool
    {
        $f = self::normalize($filters);

        if ($f['q'] !== '') {
            $needle = mb_strtolower($f['q']);
            $searchable = mb_strtolower(
                (string) ($job['title'] ?? '') . ' '
                . (string) ($job['company'] ?? '') . ' '
                . (string) ($job['description'] ?? '') . ' '
                . self::searchableExtras($job)
            );
            if (!str_contains($searchable, $needle)) {
                return false;
            }
        }
        if ($f['remote'] !== '' && (string) ($job['is_remote'] ?? '') !== $f['remote']) {
            return false;
        }
        if ($f['type'] !== '' && (string) ($job['employment_type'] ?? '') !== $f['type']) {
            return false;
        }
        if ($f['level'] !== '' && (string) ($job['experience_level'] ?? '') !== $f['level']) {
            return false;
        }
        if ($f['country'] !== '') {
            $jobCountry = $job['country'] ?? null;
            if ($jobCountry !== null && strtoupper((string) $jobCountry) !== $f['country']) {
                return false;
            }
        }
        if ($f['source'] !== '') {
            if ((string) ($job['source_slug'] ?? '') !== $f['source']) {
                return false;
            }
        }
        if ($f['salary_min'] > 0) {
            $rawTop = null;
            foreach (['salary_max', 'salary_min'] as $column) {
                $value = $job[$column] ?? null;
                if ($value !== null && $value !== '' && is_numeric($value)) {
                    $rawTop = (float) $value;
                    break;
                }
            }
            if ($rawTop === null) {
                return false;
            }
            $annual = Salary::annualize($rawTop, (string) ($job['salary_period'] ?? ''));
            if ($annual < $f['salary_min']) {
                return false;
            }
        }
        if ($f['since'] > 0) {
            $date = $job['published_at'] ?? ($job['collected_at'] ?? ($job['created_at'] ?? null));
            if ($date !== null && $date !== '') {
                $ts = strtotime((string) $date);
                if ($ts !== false && $ts < ($now ?? time()) - $f['since'] * 86400) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Normalize a saved-search name: strip control characters, collapse
     * whitespace and cap the length. Returns $fallback when empty.
     */
    public static function cleanName(mixed $value, string $fallback = ''): string
    {
        $name = is_string($value) ? $value : '';
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $name = mb_substr($name, 0, 120);
        return $name !== '' ? $name : $fallback;
    }

    /**
     * Extra searchable text from a job row: required skills and tags.
     */
    private static function searchableExtras(array $job): string
    {
        $parts = [];
        foreach (['required_skills', 'tags'] as $key) {
            $value = $job[$key] ?? null;
            if (is_array($value)) {
                $parts[] = implode(' ', array_map('strval', $value));
            } elseif (is_string($value) && trim($value) !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $parts[] = implode(' ', array_map('strval', $decoded));
                } else {
                    $parts[] = $value;
                }
            }
        }
        return implode(' ', $parts);
    }
}
