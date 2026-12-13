<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Core\Http;
use App\Core\Logger;
use App\Support\Skills;
use App\Support\Text;

/**
 * Greenhouse public job board API (read-only).
 * Official docs: https://developers.greenhouse.io/job-board.html
 * The public API does NOT expose an application submission endpoint.
 */
final class GreenhouseAdapter extends AbstractAdapter
{
    private const COMPANY_NAMES = [
        'gitlab' => 'GitLab',
        'figma' => 'Figma',
        'discord' => 'Discord',
        'airtable' => 'Airtable',
        'stripe' => 'Stripe',
    ];

    public function getSourceName(): string
    {
        return 'Greenhouse';
    }

    public function fetchJobs(array $config = []): array
    {
        $boards = array_values(array_filter(array_map('strval', (array) ($config['boards'] ?? []))));
        if ($boards === []) {
            throw new SourceException('No Greenhouse boards configured. Add board tokens in Admin → Job sources.');
        }
        $all = [];
        $failures = 0;
        foreach (array_slice($boards, 0, 20) as $board) {
            $board = preg_replace('/[^a-zA-Z0-9\-_]/', '', $board) ?? '';
            if ($board === '') {
                continue;
            }
            $url = 'https://boards-api.greenhouse.io/v1/boards/' . $board . '/jobs?content=true';
            $response = Http::getJson($url, [], 30);
            if (!$response['ok'] || !is_array($response['json'])) {
                $failures++;
                Logger::warning('Greenhouse board fetch failed', ['board' => $board, 'error' => $response['error']]);
                continue;
            }
            foreach ((array) ($response['json']['jobs'] ?? []) as $row) {
                if (is_array($row)) {
                    $row['_board'] = $board;
                    $all[] = $row;
                }
            }
        }
        if ($all === [] && $failures > 0) {
            throw new SourceException('All Greenhouse boards failed to respond.');
        }
        return $all;
    }

    public function normalizeJob(array $raw): ?array
    {
        $board = (string) ($raw['_board'] ?? '');
        $url = (string) ($raw['absolute_url'] ?? '');
        $title = (string) ($raw['title'] ?? '');
        $company = self::COMPANY_NAMES[$board] ?? Skills::titleCase($board);
        if ($title === '' || $company === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $content = html_entity_decode((string) ($raw['content'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $job = $this->baseJob($board . ':' . (string) ($raw['id'] ?? sha1($url)), $title, $company, $url, $content);

        $location = trim((string) ($raw['location']['name'] ?? ''));
        $job['location'] = $location !== '' ? $location : null;
        $job['country'] = $this->detectCountry($location);
        $job['is_remote'] = Text::detectRemote($content, $location);

        $metadata = [];
        foreach ((array) ($raw['metadata'] ?? []) as $meta) {
            if (!is_array($meta) || !isset($meta['name'])) {
                continue;
            }
            $value = $meta['value'] ?? '';
            if (is_array($value)) {
                $parts = [];
                foreach ($value as $part) {
                    if (is_scalar($part)) {
                        $parts[] = (string) $part;
                    }
                }
                $value = implode(', ', $parts);
            }
            $metadata[Text::lower((string) $meta['name'])] = is_scalar($value) ? (string) $value : '';
        }
        $employment = $metadata['employment type'] ?? ($metadata['job type'] ?? '');
        $job['employment_type'] = $this->normalizeEmploymentType($employment);
        $levelText = ($metadata['seniority'] ?? '') . ' ' . $title;
        $job['experience_level'] = $this->normalizeLevel($levelText);
        $job['published_at'] = $this->normalizeDate($raw['updated_at'] ?? null);

        $departments = array_values(array_filter(array_map(static fn ($d) => is_array($d) ? (string) ($d['name'] ?? '') : '', (array) ($raw['departments'] ?? []))));
        $job['category'] = $departments[0] ?? null;
        $job['tags'] = $departments;
        $job['required_skills'] = Skills::normalizeList(array_merge((array) $job['required_skills'], $departments));

        if ($job['is_remote'] === 'remote' && $location !== '') {
            $job['eligibility_json'] = $this->restrictionPayload([$location]);
        }

        $application = $this->detectApplication($content, $url);
        $job['application_method'] = $application['method'];
        $job['application_email'] = $application['email'];

        return $job;
    }
}
