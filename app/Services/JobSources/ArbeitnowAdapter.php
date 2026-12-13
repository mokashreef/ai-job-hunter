<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Support\Skills;
use App\Support\Text;

/**
 * Arbeitnow public job board API — https://www.arbeitnow.com/api/job-board-api
 */
final class ArbeitnowAdapter extends AbstractAdapter
{
    public function getSourceName(): string
    {
        return 'Arbeitnow';
    }

    public function fetchJobs(array $config = []): array
    {
        $pages = max(1, min(3, (int) ($config['pages'] ?? 1)));
        $url = 'https://www.arbeitnow.com/api/job-board-api';
        $all = [];
        $visited = 0;
        while ($url !== null && $visited < $pages) {
            $response = Http::getJson($url, [], 30);
            if (!$response['ok'] || !is_array($response['json'])) {
                if ($visited === 0) {
                    throw new SourceException('Arbeitnow request failed: ' . ($response['error'] ?? 'invalid response'));
                }
                break;
            }
            $data = $response['json']['data'] ?? [];
            if (!is_array($data)) {
                break;
            }
            $all = array_merge($all, $data);
            $url = $response['json']['links']['next'] ?? null;
            $visited++;
        }
        return $all;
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
        $job = $this->baseJob((string) ($raw['slug'] ?? sha1($url)), $title, $company, $url, $description);

        $location = trim((string) ($raw['location'] ?? ''));
        $job['location'] = $location !== '' ? $location : null;
        $isRemote = (bool) ($raw['remote'] ?? false);
        $job['is_remote'] = $isRemote ? 'remote' : ($location !== '' ? Text::detectRemote($location) : 'onsite');
        if ($job['is_remote'] === 'unknown' && $location !== '') {
            $job['is_remote'] = 'onsite';
        }
        $job['country'] = $this->detectCountry($location);

        $types = (array) ($raw['job_types'] ?? []);
        $job['employment_type'] = $this->normalizeEmploymentType($types);
        $job['experience_level'] = $this->normalizeLevel($title);
        $job['published_at'] = $this->normalizeDate($raw['created_at'] ?? null);

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['tags'] ?? []))));
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        if ($isRemote && $location !== '') {
            $job['eligibility_json'] = $this->restrictionPayload([$location]);
        }

        $application = $this->detectApplication($description, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];

        return $job;
    }
}
