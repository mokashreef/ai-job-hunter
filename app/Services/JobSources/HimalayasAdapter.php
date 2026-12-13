<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Support\Skills;

/**
 * Himalayas public API — https://himalayas.app/jobs/api
 * Structured locationRestrictions make eligibility analysis high-confidence.
 */
final class HimalayasAdapter extends AbstractAdapter
{
    public function getSourceName(): string
    {
        return 'Himalayas';
    }

    public function fetchJobs(array $config = []): array
    {
        $limit = max(1, min(100, (int) ($config['limit'] ?? 100)));
        $url = 'https://himalayas.app/jobs/api?limit=' . $limit;
        $response = Http::getJson($url, [], 30);
        if (!$response['ok'] || !is_array($response['json'])) {
            throw new SourceException('Himalayas request failed: ' . ($response['error'] ?? 'invalid response'));
        }
        $jobs = $response['json']['jobs'] ?? [];
        return is_array($jobs) ? $jobs : [];
    }

    public function normalizeJob(array $raw): ?array
    {
        $url = (string) ($raw['applicationLink'] ?? '');
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $url = 'https://himalayas.app/companies/' . rawurlencode((string) ($raw['companySlug'] ?? 'unknown'));
        }
        $title = (string) ($raw['title'] ?? '');
        $company = (string) ($raw['companyName'] ?? '');
        if ($title === '' || $company === '') {
            return null;
        }
        $description = (string) ($raw['description'] ?? '');
        $externalId = (string) ($raw['guid'] ?? $url);
        $job = $this->baseJob($externalId, $title, $company, $url, $description);
        $job['company_logo'] = $raw['companyLogo'] ?? null;
        $job['is_remote'] = 'remote';
        $job['employment_type'] = $this->normalizeEmploymentType($raw['employmentType'] ?? '');
        $job['experience_level'] = $this->normalizeLevel((array) ($raw['seniority'] ?? []));
        $job['category'] = isset($raw['categories'][0]) ? mb_substr((string) $raw['categories'][0], 0, 120) : null;

        $restrictions = array_values(array_filter(array_map('strval', (array) ($raw['locationRestrictions'] ?? []))));
        $timezones = array_values(array_filter((array) ($raw['timezoneRestrictions'] ?? [])));
        if ($restrictions !== []) {
            $job['location_scope'] = implode(', ', $restrictions);
            $job['location'] = $job['location_scope'];
            $job['country'] = count($restrictions) === 1 ? $this->detectCountry($restrictions[0]) : null;
            $job['eligibility_json'] = json_encode([
                'restriction_names' => $restrictions,
                'timezones' => $timezones,
            ], JSON_UNESCAPED_UNICODE);
        }

        $job['salary_min'] = isset($raw['minSalary']) && is_numeric($raw['minSalary']) ? (float) $raw['minSalary'] : null;
        $job['salary_max'] = isset($raw['maxSalary']) && is_numeric($raw['maxSalary']) ? (float) $raw['maxSalary'] : null;
        $job['salary_currency'] = isset($raw['currency']) ? strtoupper((string) $raw['currency']) : null;
        $job['salary_period'] = isset($raw['salaryPeriod']) ? (string) $raw['salaryPeriod'] : null;

        $tags = array_values(array_filter(array_map('strval', (array) ($raw['categories'] ?? []))));
        $job['tags'] = $tags;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $tags));

        $job['published_at'] = $this->normalizeDate($raw['pubDate'] ?? null);
        $job['expires_at'] = $this->normalizeDate($raw['expiryDate'] ?? null);

        $application = $this->detectApplication($description, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];

        return $job;
    }
}
