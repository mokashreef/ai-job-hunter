<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Countries;
use App\Support\JobTypes;
use App\Support\Skills;
use App\Support\Text;

/**
 * Deterministic matching engine — every point is explainable.
 * Works with no AI provider and is the source of truth for scores.
 */
final class MatchingEngine
{
    public const WEIGHTS = [
        'skills'      => 30,
        'experience'  => 15,
        'seniority'   => 10,
        'education'   => 5,
        'language'    => 5,
        'eligibility' => 20,
        'job_type'    => 6,
        'salary'      => 4,
        'remote'      => 5,
    ];

    /**
     * @param array $job Job row (required_skills may be JSON string)
     * @param array $profile user_profiles row
     * @param array $userSkills list of rows/names
     * @param array $userLanguages list of rows ['language'=>..,'proficiency'=>..]
     * @param array $experiences list of rows
     * @param array $education list of rows
     */
    public static function compute(
        array $job,
        array $profile,
        array $userSkills,
        array $userLanguages,
        array $experiences,
        array $education,
        ?array $eligibility = null
    ): array {
        $breakdown = [];
        $disqualifiers = [];
        $strengths = [];

        $jobSkillList = self::jobSkills($job);
        $userSkillMap = [];
        foreach ($userSkills as $row) {
            $name = is_array($row) ? (string) ($row['name'] ?? '') : (string) $row;
            $canonical = Skills::normalize($name);
            if ($canonical !== '') {
                $userSkillMap[$canonical] = is_array($row) ? (string) ($row['level'] ?? 'intermediate') : 'intermediate';
            }
        }
        $matched = [];
        $missing = [];
        foreach ($jobSkillList as $skill) {
            if (isset($userSkillMap[$skill])) {
                $matched[] = $skill;
            } else {
                $missing[] = $skill;
            }
        }

        // ---- Skills (30) ----
        if ($jobSkillList === []) {
            $skillsEarned = 18.0;
            $skillsDetail = ['key' => 'match.detail_skills_none'];
        } else {
            $ratio = count($matched) / count($jobSkillList);
            $skillsEarned = self::WEIGHTS['skills'] * $ratio;
            $skillsDetail = ['key' => 'match.detail_skills', 'params' => ['matched' => count($matched), 'total' => count($jobSkillList)]];
        }
        $breakdown[] = self::item('skills', $skillsEarned, $skillsDetail);

        if (count($matched) >= max(2, (int) ceil(count($jobSkillList) * 0.6)) && $matched !== []) {
            $strengths[] = ['key' => 'match.strength_skills', 'params' => ['count' => count($matched)]];
        }

        // ---- Experience (15) ----
        $userYears = self::userYears($profile, $experiences);
        $requiredYears = Text::yearsRequired((string) ($job['description'] ?? '') . ' ' . (string) ($job['requirements'] ?? ''));
        $levelRank = JobTypes::levelRank((string) ($job['experience_level'] ?? 'unknown'));
        $levelYears = match ($levelRank) {
            0, 1 => 0.0,
            2 => 1.0,
            3 => 3.0,
            4 => 5.0,
            5 => 8.0,
            6 => 10.0,
            default => 0.0,
        };
        $required = $requiredYears ?? ($levelYears > 0 ? $levelYears : null);
        if ($required === null) {
            $experienceEarned = 12.0;
            $experienceDetail = ['key' => 'match.detail_experience_unknown'];
        } elseif ($userYears >= $required) {
            $experienceEarned = 15.0;
            $experienceDetail = ['key' => 'match.detail_experience', 'params' => ['years' => self::fmtYears($userYears), 'required' => self::fmtYears($required)]];
            if ($required > 0) {
                $strengths[] = ['key' => 'match.strength_experience', 'params' => ['years' => self::fmtYears($userYears)]];
            }
        } elseif ($userYears + 1 >= $required) {
            $experienceEarned = 11.0;
            $experienceDetail = ['key' => 'match.detail_experience_short', 'params' => ['years' => self::fmtYears($userYears), 'required' => self::fmtYears($required)]];
        } else {
            $experienceEarned = 15.0 * Text::clamp($userYears / max(0.5, $required), 0, 0.75);
            $experienceDetail = ['key' => 'match.detail_experience_short', 'params' => ['years' => self::fmtYears($userYears), 'required' => self::fmtYears($required)]];
            if ($required - $userYears >= 2) {
                $disqualifiers[] = ['key' => 'match.dq_experience', 'params' => ['required' => self::fmtYears($required), 'years' => self::fmtYears($userYears)]];
            }
        }
        $breakdown[] = self::item('experience', $experienceEarned, $experienceDetail);

        // ---- Seniority (10) ----
        $userLevel = self::inferUserLevel($userYears, $experiences);
        $jobLevel = JobTypes::normalizeLevel((string) ($job['experience_level'] ?? 'unknown'));
        if ($jobLevel === 'unknown') {
            $seniorityEarned = 7.0;
            $seniorityDetail = ['key' => 'match.detail_seniority_unknown'];
        } else {
            $gap = abs(JobTypes::levelRank($jobLevel) - JobTypes::levelRank($userLevel));
            $seniorityEarned = match (true) {
                $gap === 0 => 10.0,
                $gap === 1 => 7.0,
                $gap === 2 => 4.0,
                default => 1.0,
            };
            $seniorityDetail = ['key' => 'match.detail_seniority', 'params' => ['job_level' => JobTypes::levelLabel($jobLevel), 'user_level' => JobTypes::levelLabel($userLevel)]];
        }
        $breakdown[] = self::item('seniority', $seniorityEarned, $seniorityDetail);

        // ---- Education (5) ----
        $requiredDegree = self::requiredDegree((string) ($job['description'] ?? '') . ' ' . (string) ($job['requirements'] ?? ''));
        $userDegree = self::userDegreeLevel($education);
        if ($requiredDegree === null) {
            $educationEarned = 4.0;
            $educationDetail = ['key' => 'match.detail_education_unknown'];
        } elseif ($userDegree >= $requiredDegree) {
            $educationEarned = 5.0;
            $educationDetail = ['key' => 'match.detail_education', 'params' => ['level' => self::degreeLabel($requiredDegree)]];
        } else {
            $educationEarned = 2.0;
            $educationDetail = ['key' => 'match.detail_education_missing', 'params' => ['level' => self::degreeLabel($requiredDegree)]];
            if ($userDegree === 0 && $requiredDegree >= 3) {
                $disqualifiers[] = ['key' => 'match.dq_education', 'params' => ['level' => self::degreeLabel($requiredDegree)]];
            }
        }
        $breakdown[] = self::item('education', $educationEarned, $educationDetail);

        // ---- Languages (5) ----
        $requiredLanguages = self::requiredLanguages((string) ($job['description'] ?? '') . ' ' . (string) ($job['requirements'] ?? ''));
        $userLanguageMap = [];
        foreach ($userLanguages as $row) {
            $name = is_array($row) ? (string) ($row['language'] ?? '') : (string) $row;
            $level = is_array($row) ? (string) ($row['proficiency'] ?? 'B1') : 'B1';
            if ($name !== '') {
                $userLanguageMap[Text::lower($name)] = self::languageRank($level);
            }
        }
        if ($requiredLanguages === []) {
            $languageEarned = 5.0;
            $languageDetail = ['key' => 'match.detail_language_none'];
        } else {
            $ok = 0;
            $missingLanguages = [];
            foreach ($requiredLanguages as $lang) {
                if (($userLanguageMap[$lang] ?? 0) >= 3) {
                    $ok++;
                } else {
                    $missingLanguages[] = Skills::titleCase($lang);
                }
            }
            $languageEarned = 5.0 * ($ok / count($requiredLanguages));
            $languageDetail = ['key' => 'match.detail_language', 'params' => ['matched' => $ok, 'total' => count($requiredLanguages)]];
            if ($missingLanguages !== []) {
                $disqualifiers[] = ['key' => 'match.dq_language', 'params' => ['languages' => implode(', ', $missingLanguages)]];
            } elseif ($ok > 0) {
                $strengths[] = ['key' => 'match.strength_language'];
            }
        }
        $breakdown[] = self::item('language', $languageEarned, $languageDetail);

        // ---- Location eligibility (20) ----
        if ($eligibility === null) {
            $eligibility = EligibilityAnalyzer::analyze($job, $profile['country'] ?? null, self::workCountries($profile));
        }
        $status = $eligibility['status'] ?? 'unknown';
        $eligibilityEarned = match ($status) {
            'eligible' => 20.0,
            'ineligible' => 0.0,
            default => 9.0,
        };
        $eligibilityDetail = ['key' => 'match.detail_eligibility.' . $status];
        if ($status === 'eligible') {
            $strengths[] = ['key' => 'match.strength_location'];
        }
        if ($status === 'ineligible') {
            foreach (($eligibility['reasons'] ?? []) as $reason) {
                $disqualifiers[] = $reason;
            }
        }
        $breakdown[] = self::item('eligibility', $eligibilityEarned, $eligibilityDetail);

        // ---- Job type (6) ----
        $jobType = JobTypes::normalize((string) ($job['employment_type'] ?? ''));
        $userTypes = array_map([JobTypes::class, 'normalize'], (array) self::json($profile['work_types'] ?? '[]'));
        $userContracts = array_map([JobTypes::class, 'normalize'], (array) self::json($profile['contract_types'] ?? '[]'));
        $acceptedTypes = array_values(array_unique(array_merge($userTypes, $userContracts)));
        if ($jobType === 'unknown' || $jobType === 'other') {
            $jobTypeEarned = 4.0;
            $jobTypeDetail = ['key' => 'match.detail_job_type_unknown'];
        } elseif ($acceptedTypes === [] || in_array($jobType, $acceptedTypes, true)) {
            $jobTypeEarned = 6.0;
            $jobTypeDetail = ['key' => 'match.detail_job_type', 'params' => ['type' => JobTypes::label($jobType)]];
        } else {
            $jobTypeEarned = 1.0;
            $jobTypeDetail = ['key' => 'match.detail_job_type_mismatch', 'params' => ['type' => JobTypes::label($jobType)]];
            $disqualifiers[] = ['key' => 'match.dq_job_type', 'params' => ['type' => JobTypes::label($jobType)]];
        }
        $breakdown[] = self::item('job_type', $jobTypeEarned, $jobTypeDetail);

        // ---- Salary (4) ----
        $expected = isset($profile['expected_salary']) && $profile['expected_salary'] !== null ? (float) $profile['expected_salary'] : null;
        $salaryMin = isset($job['salary_min']) && $job['salary_min'] !== null ? (float) $job['salary_min'] : null;
        $salaryMax = isset($job['salary_max']) && $job['salary_max'] !== null ? (float) $job['salary_max'] : null;
        $jobCurrency = strtoupper((string) ($job['salary_currency'] ?? ''));
        $userCurrency = strtoupper((string) ($profile['salary_currency'] ?? 'USD'));
        if ($salaryMax === null && $salaryMin === null) {
            $salaryEarned = 2.5;
            $salaryDetail = ['key' => 'match.detail_salary_unknown'];
        } elseif ($expected === null) {
            $salaryEarned = 3.0;
            $salaryDetail = ['key' => 'match.detail_salary_no_expectation'];
        } elseif ($jobCurrency !== '' && $jobCurrency !== $userCurrency) {
            $salaryEarned = 2.5;
            $salaryDetail = ['key' => 'match.detail_salary_currency', 'params' => ['currency' => $jobCurrency]];
        } else {
            $rawTop = $salaryMax ?? $salaryMin;
            // Normalize hourly/monthly/etc. postings to an annual figure so
            // they compare fairly against the candidate's annual expectation.
            $top = self::annualize((float) $rawTop, (string) ($job['salary_period'] ?? ''));
            if ($expected <= $top) {
                $salaryEarned = 4.0;
                $salaryDetail = ['key' => 'match.detail_salary', 'params' => ['max' => self::money($rawTop, $jobCurrency)]];
                $strengths[] = ['key' => 'match.strength_salary'];
            } elseif ($expected <= $top * 1.15) {
                $salaryEarned = 2.5;
                $salaryDetail = ['key' => 'match.detail_salary_close', 'params' => ['max' => self::money($rawTop, $jobCurrency)]];
            } else {
                $salaryEarned = 0.5;
                $salaryDetail = ['key' => 'match.detail_salary_low', 'params' => ['max' => self::money($rawTop, $jobCurrency)]];
                $disqualifiers[] = ['key' => 'match.dq_salary', 'params' => ['max' => self::money($rawTop, $jobCurrency)]];
            }
        }
        $breakdown[] = self::item('salary', $salaryEarned, $salaryDetail);

        // ---- Remote preference (5) ----
        $pref = (string) ($profile['remote_preference'] ?? 'any');
        $jobRemote = (string) ($job['is_remote'] ?? 'unknown');
        if ($pref === 'any' || $jobRemote === 'unknown') {
            $remoteEarned = 4.0;
            $remoteDetail = ['key' => 'match.detail_remote_unknown'];
        } elseif ($pref === $jobRemote) {
            $remoteEarned = 5.0;
            $remoteDetail = ['key' => 'match.detail_remote', 'params' => ['mode' => __('remote.' . $jobRemote)]];
            $strengths[] = ['key' => 'match.strength_remote', 'params' => ['mode' => __('remote.' . $jobRemote)]];
        } elseif ($pref === 'remote' && $jobRemote === 'hybrid') {
            $remoteEarned = 2.5;
            $remoteDetail = ['key' => 'match.detail_remote_partial'];
        } else {
            $remoteEarned = 0.5;
            $remoteDetail = ['key' => 'match.detail_remote_mismatch', 'params' => ['mode' => __('remote.' . $jobRemote)]];
        }
        $breakdown[] = self::item('remote', $remoteEarned, $remoteDetail);

        $total = 0;
        foreach ($breakdown as $row) {
            $total += (float) $row['earned'];
        }
        $score = (int) round(Text::clamp($total, 0, 100));

        if ($status === 'ineligible') {
            $score = min($score, 35);
        }
        if ($status === 'unknown') {
            $score = min($score, 92);
        }

        // Keep at most 6 strengths and 6 disqualifiers, de-duplicated.
        $strengths = self::uniqueTexts($strengths, 6);
        $disqualifiers = self::uniqueTexts($disqualifiers, 8);

        return [
            'score'          => $score,
            'breakdown'      => $breakdown,
            'matched_skills' => array_values(array_map([Skills::class, 'display'], $matched)),
            'missing_skills' => array_values(array_map([Skills::class, 'display'], $missing)),
            'strengths'      => $strengths,
            'disqualifiers'  => $disqualifiers,
            'eligibility'    => $eligibility,
            'engine'         => 'local',
            'computed_at'    => now(),
        ];
    }

    private static function item(string $key, float $earned, array $detail): array
    {
        return [
            'key'    => $key,
            'label'  => 'match.cat_' . $key,
            'earned' => round(max(0, $earned), 1),
            'max'    => self::WEIGHTS[$key] ?? 0,
            'detail' => $detail,
        ];
    }

    /** @return string[] canonical skills */
    private static function jobSkills(array $job): array
    {
        $raw = $job['required_skills'] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        $skills = [];
        foreach ((array) $raw as $skill) {
            $canonical = Skills::normalize((string) $skill);
            if ($canonical !== '') {
                $skills[] = $canonical;
            }
        }
        if ($skills === []) {
            $skills = Skills::extract((string) ($job['title'] ?? '') . ' ' . (string) ($job['description'] ?? '') . ' ' . (string) ($job['requirements'] ?? ''), 14);
        }
        return array_values(array_unique($skills));
    }

    private static function userYears(array $profile, array $experiences): float
    {
        if (isset($profile['years_experience']) && $profile['years_experience'] !== null && $profile['years_experience'] !== '') {
            return max(0, (float) $profile['years_experience']);
        }
        $months = 0;
        foreach ($experiences as $exp) {
            $start = !empty($exp['start_date']) ? strtotime((string) $exp['start_date']) : null;
            $end = !empty($exp['end_date']) ? strtotime((string) $exp['end_date']) : time();
            if ($start !== null && $end !== null && $end > $start) {
                $months += ($end - $start) / (30 * 86400);
            }
        }
        return round($months / 12, 1);
    }

    private static function inferUserLevel(float $years, array $experiences): string
    {
        $level = JobTypes::levelFromYears($years);
        foreach ($experiences as $exp) {
            if (!empty($exp['is_current']) || empty($exp['end_date'])) {
                $title = Text::lower((string) ($exp['title'] ?? ''));
                if (preg_match('/\b(head|director|vp|chief|principal)\b/u', $title)) {
                    return 'lead';
                }
                if (preg_match('/\b(senior|sr\.?|lead)\b/u', $title)) {
                    return 'senior';
                }
                if (preg_match('/\b(intern|trainee)\b/u', $title)) {
                    return 'internship';
                }
                break;
            }
        }
        return $level;
    }

    private static function requiredDegree(string $text): ?int
    {
        $text = Text::lower($text);
        if (preg_match('/\b(phd|ph\.d|doctorate|doctoral)\b/u', $text)) {
            return 4;
        }
        if (preg_match('/\b(master|masters|msc|m\.sc|mba|magister)\b/u', $text)) {
            return 3;
        }
        if (preg_match('/\b(bachelor|bachelors|bsc|b\.sc|ba\b|b\.a\.|undergraduate degree|4-year degree)\b/u', $text)) {
            return 2;
        }
        if (preg_match('/\b(associate degree|diploma|higher national|hnc|hnd)\b/u', $text)) {
            return 1;
        }
        if (preg_match('/\b(degree|graduated|university degree)\b/u', $text)) {
            return 2;
        }
        return null;
    }

    private static function userDegreeLevel(array $education): int
    {
        $max = 0;
        foreach ($education as $row) {
            $value = Text::lower((string) ($row['degree'] ?? '') . ' ' . (string) ($row['field_of_study'] ?? ''));
            $level = 0;
            if (preg_match('/\b(phd|ph\.d|doctorate|doctoral)\b/u', $value)) {
                $level = 4;
            } elseif (preg_match('/\b(master|msc|m\.sc|mba|magister)\b/u', $value)) {
                $level = 3;
            } elseif (preg_match('/\b(bachelor|bsc|b\.sc|ba\b|b\.a\.|licen[cs]e|baccalaur)\b/u', $value)) {
                $level = 2;
            } elseif ($value !== '') {
                $level = 1;
            }
            $max = max($max, $level);
        }
        return $max;
    }

    private static function degreeLabel(int $level): string
    {
        return match ($level) {
            4 => __('degree.phd'),
            3 => __('degree.master'),
            2 => __('degree.bachelor'),
            1 => __('degree.diploma'),
            default => __('degree.any'),
        };
    }

    /** @return string[] lowercased language names */
    private static function requiredLanguages(string $text): array
    {
        $languages = [
            'english', 'arabic', 'french', 'german', 'spanish', 'portuguese', 'italian', 'dutch',
            'turkish', 'russian', 'chinese', 'mandarin', 'japanese', 'korean', 'hindi', 'urdu',
            'hebrew', 'polish', 'swedish', 'norwegian', 'danish', 'finnish', 'greek', 'czech',
            'romanian', 'hungarian', 'ukrainian', 'indonesian', 'malay', 'thai', 'vietnamese',
        ];
        $found = [];
        foreach ($languages as $language) {
            $patterns = [
                '/\b(?:fluent|fluency|proficien(?:t|cy)|native|business|professional|working)\s+(?:in\s+|level\s+)?' . preg_quote($language, '/') . '\b/u',
                '/\b' . preg_quote($language, '/') . '\s+(?:is\s+)?(?:required|mandatory|preferred|a must)\b/u',
                '/\b(?:speak|speaking|written|verbal|read|write)\s+(?:and\s+)?' . preg_quote($language, '/') . '\b/u',
                '/\b' . preg_quote($language, '/') . '\s+(?:speaker|speaking)\b/u',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, Text::lower($text))) {
                    $found[] = $language === 'mandarin' ? 'chinese' : $language;
                    break;
                }
            }
        }
        return array_values(array_unique($found));
    }

    private static function languageRank(string $proficiency): int
    {
        return match (strtoupper($proficiency)) {
            'NATIVE' => 6,
            'C2', 'C1' => 5,
            'B2' => 4,
            'B1' => 3,
            'A2' => 2,
            'A1' => 1,
            default => 2,
        };
    }

    private static function workCountries(array $profile): array
    {
        $codes = [];
        foreach ((array) self::json($profile['work_countries'] ?? '[]') as $value) {
            $raw = trim((string) $value);
            if ($raw === '') {
                continue;
            }
            $code = Countries::codeFromName($raw);
            if ($code === null && preg_match('/^[A-Za-z]{2}$/', $raw)) {
                $code = strtoupper($raw);
            }
            if ($code !== null) {
                $codes[] = $code;
            }
        }
        return array_values(array_unique($codes));
    }

    private static function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    private static function fmtYears(float $years): string
    {
        return rtrim(rtrim(number_format($years, 1, '.', ''), '0'), '.');
    }

    /**
     * Convert a job salary amount to an annual equivalent. Unknown or missing
     * periods are treated as annual so older records keep working unchanged.
     */
    private static function annualize(float $amount, string $period): float
    {
        $normalized = strtolower(str_replace([' ', '_'], '-', trim($period)));
        $factor = match (true) {
            str_contains($normalized, 'hour') => 2080.0,
            str_contains($normalized, 'biweek'), str_contains($normalized, 'fortnight') => 26.0,
            str_contains($normalized, 'day') => 260.0,
            str_contains($normalized, 'week') => 52.0,
            str_contains($normalized, 'month') => 12.0,
            default => 1.0,
        };
        return $amount * $factor;
    }

    private static function money(float $amount, string $currency): string
    {
        $currency = $currency !== '' ? $currency : 'USD';
        return $currency . ' ' . number_format($amount, 0);
    }

    private static function uniqueTexts(array $items, int $max): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '') . '|' . json_encode($item['params'] ?? []);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
            if (count($out) >= $max) {
                break;
            }
        }
        return $out;
    }
}
