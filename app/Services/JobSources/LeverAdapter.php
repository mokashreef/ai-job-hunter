<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Core\Logger;
use App\Support\Skills;
use App\Support\Text;

/**
 * Lever public postings API (read-only).
 * Official docs: https://github.com/lever/postings-api
 * The postings API does not provide an application submission endpoint;
 * applications must go through the hosted apply form.
 */
final class LeverAdapter extends AbstractAdapter
{
    private const COMPANY_NAMES = [
        'leverdemo' => 'Lever (demo board)',
    ];

    public function getSourceName(): string
    {
        return 'Lever';
    }

    public function fetchJobs(array $config = []): array
    {
        $companies = array_values(array_filter(array_map('strval', (array) ($config['companies'] ?? []))));
        if ($companies === []) {
            throw new SourceException('No Lever companies configured. Add public Lever site tokens in Admin → Job sources.');
        }
        $all = [];
        $failures = 0;
        foreach (array_slice($companies, 0, 20) as $company) {
            $company = preg_replace('/[^a-zA-Z0-9\-_]/', '', $company) ?? '';
            if ($company === '') {
                continue;
            }
            $response = Http::getJson('https://api.lever.co/v0/postings/' . $company . '?mode=json', [], 30);
            if (!$response['ok'] || !is_array($response['json'])) {
                $failures++;
                Logger::warning('Lever company fetch failed', ['company' => $company, 'error' => $response['error']]);
                continue;
            }
            foreach ((array) $response['json'] as $row) {
                if (is_array($row)) {
                    $row['_company'] = $company;
                    $all[] = $row;
                }
            }
        }
        if ($all === [] && $failures > 0) {
            throw new SourceException('All Lever boards failed to respond.');
        }
        return $all;
    }

    public function normalizeJob(array $raw): ?array
    {
        $companyToken = (string) ($raw['_company'] ?? '');
        $url = (string) ($raw['hostedUrl'] ?? '');
        $applyUrl = (string) ($raw['applyUrl'] ?? $url);
        $title = (string) ($raw['text'] ?? '');
        $company = self::COMPANY_NAMES[$companyToken] ?? Skills::titleCase($companyToken);
        if ($title === '' || $company === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $html = (string) ($raw['description'] ?? '');
        foreach ((array) ($raw['lists'] ?? []) as $list) {
            if (!is_array($list)) {
                continue;
            }
            $html .= '<h3>' . e((string) ($list['text'] ?? '')) . '</h3><div>' . (string) ($list['content'] ?? '') . '</div>';
        }
        $html .= (string) ($raw['additional'] ?? '');
        if (trim(strip_tags($html)) === '' && !empty($raw['descriptionPlain'])) {
            $html = nl2br(e((string) $raw['descriptionPlain']));
        }
        if (trim(strip_tags($html)) === '') {
            return null;
        }

        $job = $this->baseJob((string) ($raw['id'] ?? sha1($url)), $title, $company, $url, $html);
        $location = trim((string) ($raw['categories']['location'] ?? ''));
        $job['location'] = $location !== '' ? $location : null;
        $job['country'] = isset($raw['country']) ? strtoupper(substr((string) $raw['country'], 0, 2)) : $this->detectCountry($location);
        $job['is_remote'] = match (Text::lower((string) ($raw['workplaceType'] ?? ''))) {
            'remote' => 'remote',
            'hybrid' => 'hybrid',
            'on-site', 'onsite' => 'onsite',
            default => Text::detectRemote((string) ($raw['workplaceType'] ?? ''), $location),
        };
        if ($job['is_remote'] === 'unknown') {
            $job['is_remote'] = Text::detectRemote((string) ($raw['descriptionPlain'] ?? ''), $location);
        }

        $job['employment_type'] = $this->normalizeEmploymentType($raw['categories']['commitment'] ?? '');
        $job['experience_level'] = $this->normalizeLevel($title);
        $job['category'] = isset($raw['categories']['department']) ? mb_substr((string) $raw['categories']['department'], 0, 120) : null;
        $job['published_at'] = $this->normalizeDate($raw['createdAt'] ?? null);

        if (isset($raw['salaryRange']) && is_array($raw['salaryRange'])) {
            $job['salary_min'] = isset($raw['salaryRange']['min']) ? (float) $raw['salaryRange']['min'] : null;
            $job['salary_max'] = isset($raw['salaryRange']['max']) ? (float) $raw['salaryRange']['max'] : null;
            $job['salary_currency'] = isset($raw['salaryRange']['currency']) ? strtoupper((string) $raw['salaryRange']['currency']) : null;
            $job['salary_period'] = isset($raw['salaryRange']['interval']) ? (string) $raw['salaryRange']['interval'] : null;
        }

        if ($job['is_remote'] === 'remote' && $job['country'] !== null) {
            $job['eligibility_json'] = $this->restrictionPayload([$job['country']]);
        }

        $application = $this->detectApplication((string) ($raw['descriptionPlain'] ?? strip_tags($html)), $applyUrl);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];
        $job['application_url'] = $applyUrl;

        return $job;
    }
}
