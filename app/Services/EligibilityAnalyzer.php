<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Countries;
use App\Support\Text;

/**
 * Decides whether the signed-in candidate may apply from where they are.
 *
 * It never assumes a remote job is open worldwide: it looks for explicit
 * employer restrictions first (structured source data), then for eligibility
 * language in the posting, and reports "unknown" when the evidence is missing.
 */
final class EligibilityAnalyzer
{
    /** @return array{
     *   status:string,confidence:string,worldwide:bool,
     *   allowed:string[],excluded:string[],scopes:string[],
     *   visa_sponsorship:?bool,source:string,reasons:array<int,array<string,mixed>>
     * } */
    public static function analyze(array $job, ?string $userCountry, array $userWorkCountries = []): array
    {
        $userCountry = self::normalizeCountry($userCountry);
        $workCountries = [];
        foreach ($userWorkCountries as $c) {
            $code = self::normalizeCountry((string) $c);
            if ($code !== null && $code !== $userCountry) {
                $workCountries[] = $code;
            }
        }
        if ($userCountry) {
            array_unshift($workCountries, $userCountry);
        }
        $workCountries = array_values(array_unique(array_filter($workCountries)));

        $description = (string) ($job['description'] ?? '');
        $requirements = (string) ($job['requirements'] ?? '');
        $location = (string) ($job['location'] ?? '');
        $rawText = Text::lower(trim($description . "\n" . $requirements . "\n" . $location));
        $rawText = mb_substr($rawText, 0, 40000);

        $allowed = [];
        $excluded = [];
        $scopes = [];
        $worldwide = false;
        $visa = null;
        $source = 'none';
        $confidence = 'low';
        $reasons = [];

        $structured = $job['eligibility_json'] ?? null;
        if (is_string($structured)) {
            $structured = json_decode($structured, true);
        }
        $restrictionNames = [];
        if (is_array($structured)) {
            $restrictionNames = $structured['restriction_names'] ?? ($structured['location_restrictions'] ?? []);
            if (!is_array($restrictionNames)) {
                $restrictionNames = [];
            }
        }
        if ($restrictionNames === [] && trim((string) ($job['country'] ?? '')) !== '') {
            $restrictionNames = [(string) $job['country']];
        }

        // 1) Structured employer restrictions (e.g. Himalayas locationRestrictions).
        $resolvedNames = 0;
        foreach ($restrictionNames as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            if (self::isWorldwide($name)) {
                $worldwide = true;
                $resolvedNames++;
                continue;
            }
            $scope = self::scopeFor($name);
            if ($scope !== null) {
                $scopes[] = $scope;
                $allowed = array_merge($allowed, self::scopeCodes($scope));
                $resolvedNames++;
                continue;
            }
            $code = Countries::codeFromName($name);
            if ($code !== null) {
                $allowed[] = $code;
                $resolvedNames++;
                continue;
            }
            // Sources often send qualified labels such as "USA Only" or "EU Only".
            $parsed = self::parseLocationWindow($name);
            if ($parsed['worldwide']) {
                $worldwide = true;
                $resolvedNames++;
            } elseif ($parsed['codes'] !== [] || $parsed['scopes'] !== []) {
                $scopes = array_merge($scopes, $parsed['scopes']);
                $allowed = array_merge($allowed, $parsed['codes']);
                $resolvedNames++;
            }
        }
        if ($resolvedNames > 0) {
            $source = 'employer_restrictions';
            $confidence = 'high';
        }

        // 2) Eligibility language in the posting.
        $textAllowed = [];
        $textExcluded = [];
        $textScopes = [];
        $textWorldwide = false;
        $requirementsFound = false;

        $requirementPatterns = [
            '/\b(?:must|required to|need to)\s+(?:be\s+)?(?:based|located|residing|resident|live)\s+in\s+([^.;\n]{2,70})/iu',
            '/\bopen\s+(?:only\s+)?to\s+(?:candidates|applicants|people|anyone)\s*(?:who\s+are\s+)?(?:based\s+|located\s+|residing\s+)?(?:in|from)\s+([^.;\n]{2,70})/iu',
            '/\bonly\s+(?:accepting\s+)?(?:candidates|applicants)\s+(?:from|in|based in)\s+([^.;\n]{2,70})/iu',
            '/\b(?:authorized|eligible|permitted)\s+to\s+work\s+in\s+([^.;\n]{2,70})/iu',
            '/\bright\s+to\s+work\s+in\s+([^.;\n]{2,70})/iu',
            '/\bresidents?\s+of\s+([^.;\n]{2,70})/iu',
            '/\b(?:remote|fully remote|work from)\s*(?:\(|-|–|—|only\s+in|within)\s*([^);.\n]{2,50})/iu',
            '/\b(?:applicants|candidates)\s+(?:must|should)\s+(?:reside|live|be located)\s+in\s+([^.;\n]{2,70})/iu',
            '/\bpositions?\s+(?:are\s+)?(?:available|open)\s+(?:only\s+)?in\s+([^.;\n]{2,70})/iu',
        ];

        foreach ($requirementPatterns as $pattern) {
            if (preg_match_all($pattern, $rawText, $matches)) {
                foreach ($matches[1] as $window) {
                    $parsed = self::parseLocationWindow((string) $window);
                    if ($parsed['worldwide']) {
                        $textWorldwide = true;
                        $requirementsFound = true;
                        continue;
                    }
                    if ($parsed['codes'] !== [] || $parsed['scopes'] !== []) {
                        $requirementsFound = true;
                        $textAllowed = array_merge($textAllowed, $parsed['codes']);
                        $textScopes = array_merge($textScopes, $parsed['scopes']);
                    }
                }
            }
        }

        if (preg_match_all('/\b(us|usa|u\.s\.|u\.s\.a\.|uk|u\.k\.|eu|eea)\s*[- ]?only\b/iu', $rawText, $m)) {
            foreach ($m[1] as $token) {
                $requirementsFound = true;
                foreach (self::scopeCodesForToken($token) as $code) {
                    $textAllowed[] = $code;
                }
                $scope = self::scopeFor($token);
                if ($scope !== null) {
                    $textScopes[] = $scope;
                }
            }
        }

        if (preg_match_all('/\b(?:not\s+(?:open|available)\s+to|excluding|except|excluding\s+candidates\s+(?:from|in))\s+([^.;\n]{2,70})/iu', $rawText, $m)) {
            foreach ($m[1] as $window) {
                $parsed = self::parseLocationWindow((string) $window);
                $textExcluded = array_merge($textExcluded, $parsed['codes']);
                foreach ($parsed['scopes'] as $scope) {
                    $textExcluded = array_merge($textExcluded, self::scopeCodes($scope));
                }
            }
        }

        if (preg_match('/\b(?:no|not\s+able\s+to|unable\s+to|cannot|can\'t|do\s+not|don\'t)\s+(?:offer\s+|provide\s+)?(?:visa\s+)?sponsorship/iu', $rawText)) {
            $visa = false;
        } elseif (preg_match('/\bvisa\s+sponsorship\s+(?:is\s+)?(?:available|provided|offered|supported)\b/iu', $rawText)) {
            $visa = true;
        }

        $allowed = array_values(array_unique(array_merge($allowed, $textAllowed)));
        $excluded = array_values(array_unique(array_merge($excluded, $textExcluded)));
        $scopes = array_values(array_unique(array_merge($scopes, $textScopes)));
        $worldwide = $worldwide || $textWorldwide;
        if ($source === 'none' && ($requirementsFound || $textExcluded !== [] || $visa !== null)) {
            $source = 'job_text';
            $confidence = $requirementsFound ? 'medium' : 'low';
        }

        $excludedForUser = array_values(array_intersect($excluded, $workCountries));
        if ($excludedForUser !== []) {
            return self::result('ineligible', 'high', false, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_excluded', 'codes' => $excludedForUser],
            ]);
        }

        if ($workCountries === []) {
            return self::result('unknown', 'low', $worldwide, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_profile_country_missing'],
            ]);
        }

        if ($worldwide) {
            return self::result('eligible', $confidence === 'low' ? 'medium' : $confidence, true, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_worldwide'],
            ]);
        }

        if ($allowed !== []) {
            $matches = array_values(array_intersect($allowed, $workCountries));
            if ($matches !== []) {
                return self::result('eligible', $confidence, false, $allowed, $excluded, $scopes, $visa, $source, [
                    ['key' => 'eligibility.reason_allowed', 'codes' => $matches],
                ]);
            }
            return self::result('ineligible', $confidence, false, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_restricted', 'codes' => $allowed, 'scopes' => $scopes],
            ]);
        }

        // No explicit eligibility language: use the work location as a signal.
        $remote = (string) ($job['is_remote'] ?? 'unknown');
        $jobCountry = self::normalizeCountry((string) ($job['country'] ?? '')) ?? '';
        if ($remote === 'remote') {
            $reasons[] = ['key' => 'eligibility.reason_remote_unknown'];
            return self::result('unknown', 'low', false, $allowed, $excluded, $scopes, $visa, $source, $reasons);
        }
        if ($jobCountry !== '' && in_array($jobCountry, $workCountries, true)) {
            return self::result('eligible', 'medium', false, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_local', 'codes' => [$jobCountry]],
            ]);
        }
        if ($jobCountry !== '') {
            return self::result('ineligible', 'medium', false, $allowed, $excluded, $scopes, $visa, $source, [
                ['key' => 'eligibility.reason_onsite_abroad', 'codes' => [$jobCountry]],
            ]);
        }

        return self::result('unknown', 'low', false, $allowed, $excluded, $scopes, $visa, $source, [
            ['key' => 'eligibility.reason_unknown'],
        ]);
    }

    private static function normalizeCountry(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $code = Countries::codeFromName($raw);
        if ($code === null && preg_match('/^[A-Za-z]{2}$/', $raw)) {
            $code = strtoupper($raw);
        }
        return $code;
    }

    private static function result(
        string $status,
        string $confidence,
        bool $worldwide,
        array $allowed,
        array $excluded,
        array $scopes,
        ?bool $visa,
        string $source,
        array $reasons
    ): array {
        return [
            'status'           => $status,
            'confidence'       => $confidence,
            'worldwide'        => $worldwide,
            'allowed'          => array_values(array_unique($allowed)),
            'excluded'         => array_values(array_unique($excluded)),
            'scopes'           => array_values(array_unique($scopes)),
            'visa_sponsorship' => $visa,
            'source'           => $source,
            'reasons'          => $reasons,
        ];
    }

    private static function isWorldwide(string $value): bool
    {
        $v = Text::lower(trim($value));
        return (bool) preg_match('/\b(worldwide|anywhere|global|world)\b/u', $v);
    }

    /** @return array{codes:string[],scopes:string[],worldwide:bool} */
    private static function parseLocationWindow(string $window): array
    {
        $window = Text::lower($window);
        $codes = [];
        $scopes = [];
        $worldwide = false;

        foreach (['worldwide', 'anywhere', 'global', 'work from anywhere'] as $marker) {
            if (str_contains($window, $marker)) {
                $worldwide = true;
            }
        }
        foreach (array_keys(Countries::groups()) as $group) {
            $label = strtolower($group);
            $needles = match ($group) {
                'EU' => ['european union', 'eu '],
                'EEA' => ['eea', 'european economic area'],
                'UK' => [],
                'US' => [],
                'MENA' => ['mena', 'middle east'],
                'GCC' => ['gcc', 'gulf'],
                'LATAM' => ['latam', 'latin america'],
                'NORTH_AMERICA' => ['north america'],
                'AUSTRALIA' => [],
                default => [$label],
            };
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($window, $needle)) {
                    $scopes[] = $group;
                    $codes = array_merge($codes, self::scopeCodes($group));
                }
            }
        }
        if (preg_match('/\beurope\b/u', $window)) {
            $scopes[] = 'EUROPE';
            $codes = array_merge($codes, self::scopeCodes('EUROPE'));
        }
        if (preg_match('/\b(?:emea)\b/u', $window)) {
            $scopes[] = 'EMEA';
            $codes = array_merge($codes, self::scopeCodes('EMEA'));
        }
        if (preg_match('/\b(?:apac|asia[\s-]pacific)\b/u', $window)) {
            $scopes[] = 'APAC';
            $codes = array_merge($codes, self::scopeCodes('APAC'));
        }
        if (preg_match('/\b(?:africa)\b/u', $window)) {
            $scopes[] = 'AFRICA';
            $codes = array_merge($codes, self::scopeCodes('AFRICA'));
        }

        // Country names (long form, unambiguous).
        foreach (Countries::all() as $code => $row) {
            $name = Text::lower($row['en']);
            if (mb_strlen($name) >= 4 && preg_match('/(?<![\p{L}])' . preg_quote($name, '/') . '(?![\p{L}])/u', $window)) {
                $codes[] = $code;
            }
        }
        // Common short forms that are save to scan for in an eligibility window.
        $shortMap = ['u.s.a.' => 'US', 'u.s.' => 'US', 'usa' => 'US', 'us' => 'US', 'uk' => 'GB', 'u.k.' => 'GB', 'uae' => 'AE', 'ksa' => 'SA'];
        foreach ($shortMap as $needle => $code) {
            if (preg_match('/(?<![\p{L}])' . preg_quote($needle, '/') . '(?![\p{L}])/u', $window)) {
                $codes[] = $code;
            }
        }
        if (preg_match('/(?<![\p{L}])eu(?![\p{L}])/u', $window)) {
            $codes = array_merge($codes, self::scopeCodes('EU'));
            $scopes[] = 'EU';
        }

        return [
            'codes'     => array_values(array_unique($codes)),
            'scopes'    => array_values(array_unique($scopes)),
            'worldwide' => $worldwide,
        ];
    }

    private static function scopeFor(string $value): ?string
    {
        $v = Text::lower(trim($value));
        $map = [
            'worldwide' => null,
            'anywhere' => null,
            'global' => null,
            'europe' => 'EUROPE',
            'european union' => 'EU',
            'eu' => 'EU',
            'eea' => 'EEA',
            'emea' => 'EMEA',
            'apac' => 'APAC',
            'asia pacific' => 'APAC',
            'asia-pacific' => 'APAC',
            'latam' => 'LATAM',
            'latin america' => 'LATAM',
            'mena' => 'MENA',
            'middle east' => 'MENA',
            'gcc' => 'GCC',
            'north america' => 'NORTH_AMERICA',
            'africa' => 'AFRICA',
        ];
        if (array_key_exists($v, $map)) {
            return $map[$v];
        }
        if (str_contains($v, 'europe') && !str_contains($v, 'european union')) {
            return 'EUROPE';
        }
        return null;
    }

    /** @return string[] */
    private static function scopeCodesForToken(string $token): array
    {
        $token = Text::lower(trim($token));
        return match ($token) {
            'us', 'usa', 'u.s.', 'u.s.a.' => ['US'],
            'uk', 'u.k.' => ['GB'],
            'eu' => self::scopeCodes('EU'),
            'eea' => self::scopeCodes('EEA'),
            default => [],
        };
    }

    /** @return string[] */
    public static function scopeCodes(string $scope): array
    {
        $groups = Countries::groups();
        $extra = [
            'EUROPE' => array_merge($groups['EEA'], ['GB', 'CH', 'UA', 'RS', 'BA', 'AL', 'MK', 'ME', 'MD', 'TR']),
            'EMEA' => array_merge($groups['EEA'], ['GB', 'CH', 'UA', 'RS', 'TR'], $groups['MENA'], ['ZA', 'NG', 'KE', 'GH', 'EG', 'MA', 'TN', 'DZ']),
            'APAC' => ['AU', 'NZ', 'JP', 'KR', 'SG', 'MY', 'ID', 'PH', 'TH', 'VN', 'IN', 'PK', 'BD', 'LK', 'NP', 'CN', 'HK', 'TW', 'MN', 'KH', 'MM'],
            'AFRICA' => ['ZA', 'NG', 'KE', 'GH', 'EG', 'MA', 'TN', 'DZ', 'LY', 'ET', 'TZ', 'UG', 'RW', 'SN', 'CM', 'ZM', 'ZW', 'SO', 'SD'],
        ];
        if (isset($extra[$scope])) {
            return array_values(array_unique($extra[$scope]));
        }
        return $groups[$scope] ?? [];
    }
}
