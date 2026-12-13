<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Logger;
use App\Support\Skills;

/**
 * Remotive public API — https://remotive.com/api/remote-jobs
 * Terms require keeping the Remotive source URL and attribution.
 */
final class RemotiveAdapter extends AbstractAdapter
{
    public function getSourceName(): string
    {
        return 'Remotive';
    }

    public function fetchJobs(array $config = []): array
    {
        $limit = max(1, min(500, (int) ($config['limit'] ?? 100)));
        $url = 'https://remotive.com/api/remote-jobs?limit=' . $limit;
        $response = \App\Core\Http::getJson($url, [], 30);
        if (!$response['ok'] || !is_array($response['json'])) {
            throw new SourceException('Remotive request failed: ' . ($response['error'] ?? 'invalid response'));
        }
        $jobs = $response['json']['jobs'] ?? [];
        return is_array($jobs) ? $jobs : [];
    }

    public function normalizeJob(array $raw): ?array
    {
        $url = (string) ($raw['url'] ?? '');
        $title = (string) ($raw['title'] ?? '');
        $company = (string) ($raw['company_name'] ?? '');
        if ($title === '' || $company === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $description = (string) ($raw['description'] ?? '');
        $job = $this->baseJob((string) ($raw['id'] ?? sha1($url)), $title, $company, $url, $description);
        $job['company_logo'] = $raw['company_logo'] ?? null;
        $job['category'] = isset($raw['category']) ? mb_substr((string) $raw['category'], 0, 120) : null;
        $job['is_remote'] = 'remote';
        $job['employment_type'] = $this->normalizeEmploymentType($raw['job_type'] ?? '');
        $job['experience_level'] = $this->normalizeLevel((string) ($raw['title'] ?? ''));
        $job['published_at'] = $this->normalizeDate($raw['publication_date'] ?? null);

        $location = trim((string) ($raw['candidate_required_location'] ?? ''));
        if ($location !== '') {
            $job['location'] = $location;
            $job['location_scope'] = $location;
            $job['eligibility_json'] = $this->restrictionPayload([$location]);
            $job['country'] = $this->detectCountry($location);
        }

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['tags'] ?? []))));
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        [$min, $max, $currency] = $this->parseSalary($raw['salary'] ?? null);
        $job['salary_min'] = $min;
        $job['salary_max'] = $max;
        $job['salary_currency'] = $currency;
        $job['salary_period'] = 'year';

        $application = $this->detectApplication($description, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];
        $job['application_url'] = $url;

        return $job;
    }
}
