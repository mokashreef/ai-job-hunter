<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Support\Skills;

/**
 * Remote OK public API — https://remoteok.com/api
 * Remote OK requires a link back to the listing and source attribution.
 */
final class RemoteOkAdapter extends AbstractAdapter
{
    public function getSourceName(): string
    {
        return 'Remote OK';
    }

    public function fetchJobs(array $config = []): array
    {
        $response = Http::getJson('https://remoteok.com/api', ['Accept: application/json'], 30);
        if (!$response['ok'] || !is_array($response['json'])) {
            throw new SourceException('Remote OK request failed: ' . ($response['error'] ?? 'invalid response'));
        }
        $limit = max(1, min(500, (int) ($config['limit'] ?? 200)));
        $jobs = [];
        foreach ($response['json'] as $row) {
            if (!is_array($row) || !isset($row['id'])) {
                continue; // first element is a legal notice
            }
            $jobs[] = $row;
            if (count($jobs) >= $limit) {
                break;
            }
        }
        return $jobs;
    }

    public function normalizeJob(array $raw): ?array
    {
        $url = (string) ($raw['url'] ?? '');
        $applyUrl = (string) ($raw['apply_url'] ?? '');
        if (!filter_var($url, FILTER_VALIDATE_URL) && !filter_var($applyUrl, FILTER_VALIDATE_URL)) {
            return null;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $url = $applyUrl;
        }
        $title = (string) ($raw['position'] ?? '');
        $company = (string) ($raw['company'] ?? '');
        if ($title === '' || $company === '') {
            return null;
        }
        $description = (string) ($raw['description'] ?? '');
        $job = $this->baseJob((string) ($raw['id'] ?? sha1($url)), $title, $company, $url, $description);
        $job['company_logo'] = $raw['company_logo'] ?? null;
        $job['is_remote'] = 'remote';
        $job['employment_type'] = $this->normalizeEmploymentType($raw['job_type'] ?? '');
        $job['experience_level'] = $this->normalizeLevel($title);

        $location = trim((string) ($raw['location'] ?? ''));
        if ($location !== '') {
            $job['location'] = $location;
            $job['location_scope'] = $location;
            $job['country'] = $this->detectCountry($location);
            if (preg_match('/\b(only|based|restricted|must)\b|worldwide|anywhere/iu', $location)) {
                $job['eligibility_json'] = $this->restrictionPayload([$location]);
            }
        }

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['tags'] ?? []))));
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        $job['salary_min'] = isset($raw['salary_min']) && is_numeric($raw['salary_min']) ? (float) $raw['salary_min'] : null;
        $job['salary_max'] = isset($raw['salary_max']) && is_numeric($raw['salary_max']) ? (float) $raw['salary_max'] : null;
        $job['salary_currency'] = $raw['salary_currency'] ?? 'USD';
        $job['salary_period'] = 'year';
        $job['published_at'] = $this->normalizeDate($raw['epoch'] ?? ($raw['date'] ?? null));

        $application = $this->detectApplication($description, $applyUrl !== '' ? $applyUrl : $url);
        $job['application_url'] = $application['url'] ?? $url;
        $job['application_method'] = $application['method'] === 'email' ? 'email' : 'external';
        $job['application_email'] = $application['email'];

        return $job;
    }
}
