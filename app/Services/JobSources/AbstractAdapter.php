<?php
declare(strict_types=1);

namespace App\Services\JobSources;

use App\Support\Countries;
use App\Support\JobTypes;
use App\Support\Skills;
use App\Support\Text;

abstract class AbstractAdapter implements JobSourceInterface
{
    protected array $config = [];

    public function withConfig(array $config): static
    {
        $this->config = $config;
        return $this;
    }

    /** @return array<string,mixed> */
    protected function baseJob(string $externalId, string $title, string $company, string $url, string $description): array
    {
        $plain = Text::cleanHtml($description, 40000);
        return [
            'external_id'         => $externalId,
            'title'               => Text::inline($title, 255),
            'company'             => Text::inline($company, 190),
            'company_logo'        => null,
            'description'         => $description,
            'requirements'        => $this->extractRequirements($plain),
            'location'            => null,
            'country'             => null,
            'location_scope'      => null,
            'is_remote'           => 'unknown',
            'employment_type'     => null,
            'experience_level'    => 'unknown',
            'category'            => null,
            'salary_min'          => null,
            'salary_max'          => null,
            'salary_currency'     => null,
            'salary_period'       => null,
            'required_skills'     => Skills::extract($title . ' ' . mb_substr($plain, 0, 6000)),
            'tags'                => [],
            'original_url'        => $url,
            'application_url'     => $url,
            'application_method'  => 'external',
            'application_email'   => null,
            'published_at'        => null,
            'expires_at'          => null,
            'eligibility_json'    => null,
        ];
    }

    protected function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            $ts = (int) $value;
            if ($ts > 100000000000) { // milliseconds
                $ts = (int) floor($ts / 1000);
            }
            if ($ts <= 0) {
                return null;
            }
            return gmdate('Y-m-d H:i:s', $ts);
        }
        $ts = strtotime((string) $value);
        return $ts === false || $ts <= 0 ? null : gmdate('Y-m-d H:i:s', $ts);
    }

    protected function normalizeRemote(mixed $value, ?string $location = null): string
    {
        if (is_bool($value)) {
            return $value ? 'remote' : 'onsite';
        }
        return Text::detectRemote((string) ($value ?? ''), $location);
    }

    protected function normalizeEmploymentType(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(' ', array_map('strval', $value));
        }
        $type = JobTypes::normalize((string) $value);
        return $type === 'unknown' ? null : $type;
    }

    protected function normalizeLevel(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(' ', array_map('strval', $value));
        }
        return JobTypes::normalizeLevel((string) $value);
    }

    /** @return array{0:?float,1:?float,2:?string} */
    protected function parseSalary(mixed $value, ?string $currency = null): array
    {
        if (is_numeric($value)) {
            return [(float) $value, (float) $value, $currency];
        }
        $text = (string) $value;
        if (trim($text) === '') {
            return [null, null, $currency];
        }
        if ($currency === null) {
            $currency = Text::firstMatching($text, ['€' => 'EUR', '£' => 'GBP', '$' => 'USD', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CAD' => 'CAD', 'AUD' => 'AUD', 'INR' => 'INR']);
        }
        preg_match_all('/(\d[\d,.]*)\s*(k|m)?/i', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $numbers = [];
        foreach ($m as $index => $match) {
            $raw = str_replace(',', '', (string) $match[1][0]);
            $n = (float) $raw;
            $suffix = strtolower((string) ($match[2][0] ?? ''));
            if ($suffix === '') {
                $suffix = $this->sharedRangeSuffix($text, $m, $index);
            }
            if ($suffix === 'k') {
                $n *= 1000;
            } elseif ($suffix === 'm') {
                $n *= 1000000;
            }
            if ($n >= 100 && $n <= 100000000) {
                $numbers[] = $n;
            }
        }
        if ($numbers === []) {
            return [null, null, $currency];
        }
        return [min($numbers), max($numbers), $currency];
    }

    /**
     * A range such as "$80-100k" writes the unit once, on the upper bound.
     * When a bare number sits next to a suffixed one across a range separator,
     * both bounds share that unit instead of the bare number being dropped.
     *
     * @param array<int,array<int,array{0:string,1:int}>> $matches PREG_OFFSET_CAPTURE rows
     */
    private function sharedRangeSuffix(string $text, array $matches, int $index): string
    {
        $separator = '/^[\s]*(?:-|–|—|to|and)[\s]*$/iu';
        $current = $matches[$index][0];
        $end = $current[1] + strlen($current[0]);

        if (isset($matches[$index + 1])) {
            $next = $matches[$index + 1];
            $nextSuffix = strtolower((string) ($next[2][0] ?? ''));
            if ($nextSuffix !== '' && preg_match($separator, substr($text, $end, $next[0][1] - $end))) {
                return $nextSuffix;
            }
        }

        if ($index > 0) {
            $previous = $matches[$index - 1];
            $previousSuffix = strtolower((string) ($previous[2][0] ?? ''));
            $previousEnd = $previous[0][1] + strlen($previous[0][0]);
            if ($previousSuffix !== '' && preg_match($separator, substr($text, $previousEnd, $current[1] - $previousEnd))) {
                return $previousSuffix;
            }
        }

        return '';
    }

    protected function detectCountry(?string $location): ?string
    {
        if (!$location) {
            return null;
        }
        $location = Text::lower($location);
        foreach (Countries::all() as $code => $row) {
            $name = Text::lower($row['en']);
            if (preg_match('/(?<![\p{L}])' . preg_quote($name, '/') . '(?![\p{L}])/u', $location)) {
                return $code;
            }
        }
        foreach (Countries::aliases() as $alias => $code) {
            if (in_array($alias, ['us', 'uk', 'uae', 'ksa', 'usa', 'america', 'britain', 'england'], true) && preg_match('/(?<![\p{L}])' . preg_quote($alias, '/') . '(?![\p{L}])/u', $location)) {
                return $code;
            }
        }
        // "Remote - US" / "US Only" style.
        if (preg_match('/\b(?:us|usa|u\.s\.)\b/u', $location)) {
            return 'US';
        }
        if (preg_match('/\b(?:uk|u\.k\.)\b/u', $location)) {
            return 'GB';
        }
        if (preg_match('/\b(?:uae)\b/u', $location)) {
            return 'AE';
        }
        return null;
    }

    protected function detectApplication(?string $description, ?string $applicationUrl, ?string $emailOverride = null): array
    {
        $plain = Text::cleanHtml($description, 40000);
        $email = $emailOverride;
        $emails = Text::emails($plain);
        if (!$email && $emails !== []) {
            foreach ($emails as $candidate) {
                if (preg_match('/(career|job|hr|recruit|talent|apply|hiring)/i', $candidate)) {
                    $email = $candidate;
                    break;
                }
            }
            $email = $email ?? $emails[0];
        }
        $emailIntent = (bool) preg_match(
            '/\b(?:send|email|e-mail|forward|submit)\b[^.\n]{0,80}\b(?:cv|resume|application|cover letter|documents)\b/iu',
            $plain
        ) || (bool) preg_match(
            '/\b(?:cv|resume|application|cover letter)\b[^.\n]{0,80}\b(?:to|at)\b[^.\n]{0,40}[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
            $plain
        );
        if ($email && $emailIntent) {
            return ['method' => 'email', 'email' => $email, 'url' => $applicationUrl];
        }
        if (!$applicationUrl) {
            if (preg_match('#https?://[^\s<>"\')]+#i', $plain, $m)) {
                $applicationUrl = $m[0];
            }
        }
        return ['method' => 'external', 'email' => null, 'url' => $applicationUrl];
    }

    protected function extractRequirements(string $plain): ?string
    {
        $headings = ['requirements', 'qualifications', 'what you bring', 'what you\'ll need', 'what you will need', 'must have', 'must-have', 'about you', 'skills and experience', 'experience required', 'who you are'];
        $lines = preg_split('/\n/', $plain) ?: [];
        $start = null;
        foreach ($lines as $i => $line) {
            $clean = Text::lower(trim($line, " \t#•-–—:"));
            foreach ($headings as $heading) {
                if ($clean === $heading || str_starts_with($clean, $heading . ' ') || str_starts_with($clean, $heading . ':')) {
                    $start = $i + 1;
                    break 2;
                }
            }
        }
        if ($start === null) {
            return null;
        }
        $out = [];
        for ($i = $start; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                if (count($out) > 0) {
                    $out[] = '';
                }
                continue;
            }
            $clean = Text::lower(trim($line, " \t#•-–—:"));
            $isHeading = mb_strlen($clean) <= 48 && !str_contains($clean, '.') && preg_match('/^(benefits|perks|about (us|the company)|what we offer|responsibilities|your role|the role|how to apply|compensation|salary)/u', $clean);
            if ($isHeading) {
                break;
            }
            $out[] = $line;
            if (mb_strlen(implode("\n", $out)) > 2500) {
                break;
            }
        }
        $text = trim(implode("\n", $out));
        return $text === '' ? null : $text;
    }

    /** @param string[] $names */
    protected function restrictionPayload(array $names, ?string $scope = null): ?string
    {
        $names = array_values(array_filter(array_map('trim', $names)));
        if ($names === []) {
            return null;
        }
        return json_encode(['restriction_names' => $names, 'scope' => $scope], JSON_UNESCAPED_UNICODE);
    }

    public function validateJob(array $job): bool
    {
        $title = trim((string) ($job['title'] ?? ''));
        $company = trim((string) ($job['company'] ?? ''));
        $url = trim((string) ($job['original_url'] ?? ''));
        if ($title === '' || $company === '') {
            return false;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        return true;
    }
}
