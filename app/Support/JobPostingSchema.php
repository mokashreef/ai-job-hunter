<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Builds schema.org JobPosting JSON-LD from stored job rows.
 */
final class JobPostingSchema
{
    /** @return array<string,mixed> */
    public static function forJob(array $job, string $url): array
    {
        $title = trim((string) ($job['title'] ?? ''));
        $company = trim((string) ($job['company'] ?? ''));
        $description = Text::cleanHtml((string) ($job['description'] ?? ''), 5000);
        if ($description === '') {
            $description = trim($title . ' — ' . $company);
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $title,
            'description' => $description,
            'datePosted' => self::iso8601($job['published_at'] ?? ($job['collected_at'] ?? null)) ?? gmdate('Y-m-d\TH:i:s\Z'),
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $company],
            'url' => $url,
        ];

        $logo = trim((string) ($job['company_logo'] ?? ''));
        if ($logo !== '' && filter_var($logo, FILTER_VALIDATE_URL)) {
            $schema['hiringOrganization']['logo'] = $logo;
        }

        $externalId = trim((string) ($job['external_id'] ?? ($job['id'] ?? '')));
        if ($externalId !== '') {
            $schema['identifier'] = [
                '@type' => 'PropertyValue',
                'name' => trim((string) ($job['source_name'] ?? 'Source')),
                'value' => $externalId,
            ];
        }

        $validThrough = self::iso8601($job['expires_at'] ?? null);
        if ($validThrough !== null) {
            $schema['validThrough'] = $validThrough;
        }

        $employmentType = self::employmentType($job['employment_type'] ?? null);
        if ($employmentType !== null) {
            $schema['employmentType'] = $employmentType;
        }

        $category = trim((string) ($job['category'] ?? ''));
        if ($category !== '') {
            $schema['occupationalCategory'] = $category;
        }

        $isRemote = (string) ($job['is_remote'] ?? '');
        if ($isRemote === 'remote') {
            $schema['jobLocationType'] = 'TELECOMMUTE';
        }

        $location = self::jobLocation($job);
        if ($location !== null) {
            $schema['jobLocation'] = $location;
        }

        $salary = self::baseSalary($job);
        if ($salary !== null) {
            $schema['baseSalary'] = $salary;
        }

        return $schema;
    }

    public static function employmentType(?string $value): ?string
    {
        return match (JobTypes::normalize($value)) {
            'full_time' => 'FULL_TIME',
            'part_time' => 'PART_TIME',
            'contract', 'freelance' => 'CONTRACTOR',
            'internship' => 'INTERN',
            'temporary' => 'TEMPORARY',
            'volunteer' => 'VOLUNTEER',
            'other' => 'OTHER',
            default => null,
        };
    }

    /** @return array<string,mixed>|null */
    private static function jobLocation(array $job): ?array
    {
        $country = strtoupper(trim((string) ($job['country'] ?? '')));
        $locality = trim((string) ($job['location'] ?? ''));
        $address = ['@type' => 'PostalAddress'];

        if (preg_match('/^[A-Z]{2}$/', $country) === 1) {
            $address['addressCountry'] = $country;
        }
        if ($locality !== '' && mb_strlen($locality) <= 120 && strcasecmp($locality, $country) !== 0) {
            $address['addressLocality'] = $locality;
        }
        if (count($address) === 1) {
            return null;
        }
        return ['@type' => 'Place', 'address' => $address];
    }

    /** @return array<string,mixed>|null */
    private static function baseSalary(array $job): ?array
    {
        $min = isset($job['salary_min']) && is_numeric($job['salary_min']) ? (float) $job['salary_min'] : null;
        $max = isset($job['salary_max']) && is_numeric($job['salary_max']) ? (float) $job['salary_max'] : null;
        if ($min === null && $max === null) {
            return null;
        }

        $currency = strtoupper(trim((string) ($job['salary_currency'] ?? '')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'USD';
        }

        $period = strtolower(str_replace([' ', '_'], '-', trim((string) ($job['salary_period'] ?? ''))));
        $unit = match (true) {
            str_contains($period, 'hour') => 'HOUR',
            str_contains($period, 'day') => 'DAY',
            str_contains($period, 'week') && !str_contains($period, 'biweek') && !str_contains($period, 'fortnight') => 'WEEK',
            str_contains($period, 'month') => 'MONTH',
            default => 'YEAR',
        };
        if (str_contains($period, 'biweek') || str_contains($period, 'fortnight')) {
            $min = $min !== null ? $min * 26 : null;
            $max = $max !== null ? $max * 26 : null;
            $unit = 'YEAR';
        }

        $value = ['@type' => 'QuantitativeValue', 'unitText' => $unit];
        if ($min !== null && $max !== null && $min !== $max) {
            $value['minValue'] = $min;
            $value['maxValue'] = $max;
        } else {
            $value['value'] = $min ?? $max;
        }

        return [
            '@type' => 'MonetaryAmount',
            'currency' => $currency,
            'value' => $value,
        ];
    }

    private static function iso8601(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $ts = strtotime(trim($value) . ' UTC');
        if ($ts === false || $ts <= 0) {
            return null;
        }
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}
