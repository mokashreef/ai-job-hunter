<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Support\Skills;

/**
 * Jobicy public remote jobs API — https://jobicy.com/api/v2/remote-jobs
 */
final class JobicyAdapter extends AbstractAdapter
{
    public function getSourceName(): string
    {
        return 'Jobicy';
    }

    public function fetchJobs(array $config = []): array
    {
        $count = max(1, min(50, (int) ($config['count'] ?? 50)));
        $query = ['count' => $count];
        foreach (['geo', 'industry', 'tag'] as $key) {
            $value = trim((string) ($config[$key] ?? ''));
            if ($value !== '') {
                $query[$key] = $value;
            }
        }
        $url = 'https://jobicy.com/api/v2/remote-jobs?' . http_build_query($query);
        $response = Http::getJson($url, [], 30);
        if (!$response['ok'] || !is_array($response['json'])) {
            throw new SourceException('Jobicy request failed: ' . ($response['error'] ?? 'invalid response'));
        }
        $jobs = $response['json']['jobs'] ?? [];
        return is_array($jobs) ? $jobs : [];
    }

    public function normalizeJob(array $raw): ?array
    {
        $url = (string) ($raw['url'] ?? '');
        $title = trim((string) ($raw['jobTitle'] ?? ''));
        $company = trim((string) ($raw['companyName'] ?? ''));
        if ($title === '' || $company === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $description = (string) ($raw['jobDescription'] ?? ($raw['jobExcerpt'] ?? ''));
        $job = $this->baseJob((string) ($raw['id'] ?? sha1($url)), $title, $company, $url, $description);
        $job['company_logo'] = isset($raw['companyLogo']) ? (string) $raw['companyLogo'] : null;
        $job['is_remote'] = 'remote';
        $job['employment_type'] = $this->normalizeEmploymentType($raw['jobType'] ?? '');
        $job['experience_level'] = $this->normalizeLevel((string) ($raw['jobLevel'] ?? $title));
        $job['category'] = isset($raw['jobIndustry'][0]) ? mb_substr((string) $raw['jobIndustry'][0], 0, 120) : null;
        $job['published_at'] = $this->normalizeDate($raw['pubDate'] ?? null);

        $location = trim((string) ($raw['jobGeo'] ?? ''));
        if ($location !== '') {
            $job['location'] = $location;
            $job['country'] = $this->detectCountry($location);
            if (!preg_match('/\b(?:worldwide|anywhere|global|all)\b/iu', $location)) {
                $job['location_scope'] = mb_substr($location, 0, 120);
                $job['eligibility_json'] = $this->restrictionPayload([$location]);
            }
        }

        $min = isset($raw['annualSalaryMin']) && is_numeric($raw['annualSalaryMin']) ? (float) $raw['annualSalaryMin'] : null;
        $max = isset($raw['annualSalaryMax']) && is_numeric($raw['annualSalaryMax']) ? (float) $raw['annualSalaryMax'] : null;
        $job['salary_min'] = $min;
        $job['salary_max'] = $max;
        $job['salary_currency'] = isset($raw['salaryCurrency']) ? strtoupper((string) $raw['salaryCurrency']) : null;
        $job['salary_period'] = isset($raw['salaryPeriod']) ? strtolower((string) $raw['salaryPeriod']) : null;

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['jobIndustry'] ?? []))));
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        $application = $this->detectApplication($description, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];

        return $job;
    }
}
