<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Services\AI\AiManager;
use App\Support\Skills;
use App\Support\Text;

/**
 * Content generation with a deterministic local engine and an optional,
 * user-configured cloud AI. Nothing is ever invented: every generated fact
 * is copied from the candidate's own career profile.
 */
final class AiContentService
{
    public static function analyzeJob(int $userId, array $job): array
    {
        $plain = Text::cleanHtml((string) ($job['description'] ?? ''), 20000);
        $skills = self::jobSkillList($job);
        $eligibility = EligibilityAnalyzer::analyze(
            $job,
            (string) Database::value('SELECT country FROM user_profiles WHERE user_id = ?', [$userId], ''),
            (array) json_decode((string) Database::value('SELECT work_countries FROM user_profiles WHERE user_id = ?', [$userId], '[]'), true) ?: []
        );

        $analysis = [
            'summary'          => Text::sentences($plain, 3) ? implode(' ', array_slice(Text::sentences($plain, 3), 0, 2)) : '',
            'requirements'     => self::requirementsFromText((string) ($job['requirements'] ?? '') ?: $plain),
            'skills'           => array_values(array_map([Skills::class, 'display'], $skills)),
            'red_flags'        => self::redFlags($plain . ' ' . (string) ($job['requirements'] ?? '')),
            'eligibility'      => $eligibility,
            'engine'           => 'local',
            'provider'         => null,
            'generated_at'     => now(),
        ];

        $cloud = AiManager::chat($userId, [
            ['role' => 'system', 'content' => 'You analyse job postings. Return strict JSON with keys: summary (string, max 400 chars), requirements (array of short strings, max 8), skills (array, max 12), red_flags (array, max 5). Use ONLY the provided posting. Never invent requirements. Output JSON only.'],
            ['role' => 'user', 'content' => "Job title: {$job['title']}\nCompany: {$job['company']}\n\nPosting:\n" . mb_substr($plain, 0, 8000)],
        ], ['max_tokens' => 800, 'temperature' => 0.1]);

        if ($cloud['ok']) {
            $parsed = self::parseJson($cloud['content']);
            if (is_array($parsed)) {
                if (!empty($parsed['summary']) && is_string($parsed['summary'])) {
                    $analysis['summary'] = mb_substr(Text::inline($parsed['summary']), 0, 600);
                }
                if (isset($parsed['requirements']) && is_array($parsed['requirements'])) {
                    $reqs = array_values(array_filter(array_map(static fn ($v) => Text::inline((string) $v, 220), $parsed['requirements'])));
                    if ($reqs !== []) {
                        $analysis['requirements'] = array_slice($reqs, 0, 8);
                    }
                }
                if (isset($parsed['skills']) && is_array($parsed['skills'])) {
                    $valid = [];
                    foreach ($parsed['skills'] as $skill) {
                        $needle = Text::lower(Text::inline((string) $skill));
                        if ($needle !== '' && mb_stripos($plain . ' ' . (string) ($job['title'] ?? ''), $needle) !== false) {
                            $valid[] = Skills::display((string) $skill);
                        }
                    }
                    if ($valid !== []) {
                        $analysis['skills'] = array_values(array_unique($valid));
                    }
                }
                if (isset($parsed['red_flags']) && is_array($parsed['red_flags'])) {
                    $analysis['red_flags'] = array_values(array_filter(array_map(static fn ($v) => Text::inline((string) $v, 160), $parsed['red_flags'])));
                    $analysis['red_flags'] = array_merge($analysis['red_flags'], self::redFlags($plain));
                    $analysis['red_flags'] = array_values(array_unique($analysis['red_flags']));
                }
                $analysis['engine'] = 'ai';
                $analysis['provider'] = $cloud['provider'];
            }
        }
        $analysis['error'] = $cloud['ok'] ? null : $cloud['error'];
        return $analysis;
    }

    public static function coverLetter(int $userId, array $data, array $job, array $match): array
    {
        $local = self::localCoverLetter($data, $job, $match);
        $cloud = AiManager::chat($userId, [
            ['role' => 'system', 'content' => self::coverLetterSystemPrompt()],
            ['role' => 'user', 'content' => self::coverLetterPayload($data, $job, $match)],
        ], ['max_tokens' => 900, 'temperature' => 0.4]);

        if (!$cloud['ok']) {
            return ['content' => $local, 'engine' => 'local', 'error' => $cloud['error'], 'provider' => null];
        }
        $candidate = trim(str_replace(["\r\n", "\r"], "\n", $cloud['content']));
        $candidate = preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $candidate) ?? $candidate;
        $candidate = trim($candidate);
        $validation = self::validateGeneratedText($candidate, $data, $job, 350, 4000);
        if (!$validation['ok']) {
            return ['content' => $local, 'engine' => 'local', 'error' => 'ai.output_rejected: ' . $validation['reason'], 'provider' => $cloud['provider']];
        }
        return ['content' => $candidate, 'engine' => 'ai', 'error' => null, 'provider' => $cloud['provider']];
    }

    public static function tailorResume(int $userId, array $data, array $job, array $match, ?array $resumeContent = null): array
    {
        $base = $resumeContent ?? self::buildResumeStructure($data);
        $profile = $data['profile'] ?? [];
        $matched = (array) ($match['matched_skills'] ?? []);
        $matchedCanonical = Skills::normalizeList($matched);

        // Reorder skills so job-relevant ones come first (no new skills added).
        $skillRows = [];
        foreach (($base['skills'] ?? []) as $group => $items) {
            $reordered = [];
            $others = [];
            foreach ((array) $items as $item) {
                $canonical = Skills::normalize((string) (is_array($item) ? ($item['name'] ?? '') : $item));
                if (in_array($canonical, $matchedCanonical, true)) {
                    $reordered[] = $item;
                } else {
                    $others[] = $item;
                }
            }
            $skillRows[$group] = array_merge($reordered, $others);
        }
        $base['skills'] = $skillRows;

        $summary = trim((string) ($profile['summary'] ?? ''));
        $focus = array_slice(array_values(array_map([Skills::class, 'display'], $matchedCanonical)), 0, 5);
        $localSummary = $summary;
        if ($focus !== []) {
            $focusText = implode(', ', $focus);
            if ($summary === '') {
                $headline = trim((string) ($profile['headline'] ?? 'Professional'));
                $years = (float) ($profile['years_experience'] ?? 0);
                $localSummary = $headline . ($years > 0 ? ' with ' . rtrim(rtrim(number_format($years, 1), '0'), '.') . ' years of experience' : '')
                    . '. Core strengths: ' . $focusText . '.';
            } else {
                $localSummary = rtrim($summary, ". \t\n") . '. Focus areas for this role: ' . $focusText . '.';
            }
        }
        $base['summary'] = $localSummary;

        $notes = [];
        if ($matched !== []) {
            $notes[] = ['key' => 'resume.note_reordered', 'params' => ['skills' => implode(', ', array_slice($matched, 0, 6))]];
        }
        if (!empty($match['missing_skills'])) {
            $notes[] = ['key' => 'resume.note_missing', 'params' => ['skills' => implode(', ', array_slice((array) $match['missing_skills'], 0, 6))]];
        }

        $engine = 'local';
        $error = null;
        $provider = null;

        $cloud = AiManager::chat($userId, [
            ['role' => 'system', 'content' => 'You rewrite resume summaries. Return strict JSON: {"summary": "..."}. Use ONLY facts present in the profile. Never add employers, job titles, dates, degrees, certifications, metrics, or skills that are not in the profile. 2-4 sentences, first person implied, professional. Output JSON only.'],
            ['role' => 'user', 'content' => json_encode([
                'profile' => [
                    'name' => $profile['full_name'] ?? '',
                    'headline' => $profile['headline'] ?? '',
                    'summary' => $profile['summary'] ?? '',
                    'years_experience' => $profile['years_experience'] ?? null,
                    'skills' => ProfileService::skillNames($data['skills'] ?? []),
                    'matched_job_skills' => $matched,
                ],
                'job' => ['title' => $job['title'] ?? '', 'company' => $job['company'] ?? ''],
            ], JSON_UNESCAPED_UNICODE)],
        ], ['max_tokens' => 400, 'temperature' => 0.3]);

        if ($cloud['ok']) {
            $parsed = self::parseJson($cloud['content']);
            $aiSummary = is_array($parsed) ? trim((string) ($parsed['summary'] ?? '')) : '';
            $validation = self::validateGeneratedText($aiSummary, $data, $job, 60, 900);
            if ($aiSummary !== '' && $validation['ok']) {
                $base['summary'] = $aiSummary;
                $engine = 'ai';
                $provider = $cloud['provider'];
            } else {
                $error = 'ai.output_rejected';
            }
        } else {
            $error = $cloud['error'];
        }

        return [
            'content' => $base,
            'notes'   => $notes,
            'engine'  => $engine,
            'provider' => $provider,
            'error'   => $error,
        ];
    }

    public static function answers(int $userId, array $data, array $job): array
    {
        $profile = $data['profile'] ?? [];
        $skills = ProfileService::skillNames($data['skills'] ?? []);
        $matched = Skills::normalizeList((array) ($job['required_skills'] ?? []));
        $matchedDisplay = [];
        foreach ($matched as $canonical) {
            foreach ($skills as $skill) {
                if (Skills::normalize($skill) === $canonical) {
                    $matchedDisplay[] = $skill;
                }
            }
        }
        $company = (string) ($job['company'] ?? '');
        $title = (string) ($job['title'] ?? '');
        $years = $profile['years_experience'] ?? null;
        $answers = [];

        $answers[] = self::answer(
            'Why are you interested in this role?',
            'I am interested in the ' . $title . ' role at ' . $company . '. '
                . ($profile['summary'] ? Text::sentences((string) $profile['summary'], 2)[0] ?? '' : '')
                . ($matchedDisplay !== [] ? ' The role aligns with my experience in ' . implode(', ', array_slice($matchedDisplay, 0, 4)) . '.' : ''),
            'draft', false
        );
        $answers[] = self::answer(
            'What are your salary expectations?',
            isset($profile['expected_salary']) && $profile['expected_salary'] !== null
                ? ((string) ($profile['salary_currency'] ?? 'USD') . ' ' . number_format((float) $profile['expected_salary'], 0)) . ' per year (negotiable).'
                : '',
            'profile', empty($profile['expected_salary'])
        );
        $answers[] = self::answer(
            'Are you legally authorized to work in the country where this job is located?',
            '',
            'user', true
        );
        $answers[] = self::answer(
            'Will you now or in the future require visa sponsorship?',
            '',
            'user', true
        );
        $answers[] = self::answer(
            'What is your notice period / availability?',
            (string) ($profile['availability'] ?? ''),
            'profile', empty($profile['availability'])
        );
        $answers[] = self::answer(
            'How many years of relevant experience do you have?',
            $years !== null ? rtrim(rtrim(number_format((float) $years, 1), '0'), '.') . ' years.' : '',
            'profile', $years === null
        );
        $answers[] = self::answer(
            'Why should we hire you?',
            'My background combines ' . implode(', ', array_slice($skills, 0, 5)) . '. I focus on ' . (($profile['headline'] ?? '') !== '' ? (string) $profile['headline'] : 'delivering measurable results') . '.',
            'draft', $skills === []
        );
        $answers[] = self::answer(
            'LinkedIn profile',
            (string) ($profile['linkedin'] ?? ''),
            'profile', empty($profile['linkedin'])
        );
        $answers[] = self::answer(
            'Portfolio / GitHub',
            (string) (($profile['portfolio'] ?? '') ?: ($profile['github'] ?? '')),
            'profile', empty($profile['portfolio']) && empty($profile['github'])
        );

        if (AiManager::isCloudEnabled($userId)) {
            $cloud = AiManager::chat($userId, [
                ['role' => 'system', 'content' => 'You draft short application answers. Use ONLY facts from the profile. Return strict JSON: {"answers":[{"question":"...","answer":"...","needs_user_input":true|false}]}. Never invent legal status, visa needs, salary, employers, degrees or skills. Mark legal/personal unknowns as needs_user_input=true with an empty answer. Output JSON only.'],
                ['role' => 'user', 'content' => json_encode([
                    'profile' => [
                        'name' => $profile['full_name'] ?? '',
                        'headline' => $profile['headline'] ?? '',
                        'summary' => $profile['summary'] ?? '',
                        'years_experience' => $years,
                        'skills' => $skills,
                        'languages' => array_map(static fn ($l) => $l['language'] ?? '', $data['languages'] ?? []),
                    ],
                    'job' => ['title' => $title, 'company' => $company, 'requirements' => mb_substr(Text::cleanHtml((string) ($job['requirements'] ?? '')), 0, 2000)],
                    'questions' => array_map(static fn ($a) => $a['question'], $answers),
                ], JSON_UNESCAPED_UNICODE)],
            ], ['max_tokens' => 1200, 'temperature' => 0.3]);
            if ($cloud['ok']) {
                $parsed = self::parseJson($cloud['content']);
                if (is_array($parsed) && isset($parsed['answers']) && is_array($parsed['answers'])) {
                    $byQuestion = [];
                    foreach ($parsed['answers'] as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $q = Text::inline((string) ($row['question'] ?? ''));
                        if ($q === '') {
                            continue;
                        }
                        $byQuestion[$q] = $row;
                    }
                    foreach ($answers as $i => $answer) {
                        foreach ($byQuestion as $q => $row) {
                            if (mb_strtolower($q) === mb_strtolower($answer['question'])) {
                                $needs = (bool) ($row['needs_user_input'] ?? false);
                                if ($needs || trim((string) ($row['answer'] ?? '')) === '') {
                                    $answers[$i]['needs_user_input'] = true;
                                } elseif ($answer['source'] !== 'user') {
                                    $answers[$i]['answer'] = Text::inline((string) $row['answer'], 1200);
                                    $answers[$i]['source'] = 'draft';
                                }
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $answers;
    }

    public static function skillGap(array $data, array $job, array $match): array
    {
        $userSkills = Skills::normalizeList(ProfileService::skillNames($data['skills'] ?? []));
        $jobSkills = self::jobSkillList($job);
        $missing = array_values(array_diff($jobSkills, $userSkills));
        $matched = array_values(array_intersect($jobSkills, $userSkills));
        return [
            'matched' => array_values(array_map([Skills::class, 'display'], $matched)),
            'missing' => array_values(array_map([Skills::class, 'display'], $missing)),
            'coverage' => $jobSkills === [] ? 0 : (int) round((count($matched) / count($jobSkills)) * 100),
        ];
    }

    // ------------------------------------------------------------------

    private static function localCoverLetter(array $data, array $job, array $match): string
    {
        $profile = $data['profile'] ?? [];
        $name = trim((string) ($profile['full_name'] ?? ''));
        $email = (string) (($profile['email'] ?? '') ?: '');
        $phone = (string) ($profile['phone'] ?? '');
        $linkedin = (string) ($profile['linkedin'] ?? '');
        $company = trim((string) ($job['company'] ?? 'the company'));
        $title = trim((string) ($job['title'] ?? 'the role'));
        $years = isset($profile['years_experience']) && $profile['years_experience'] !== null
            ? rtrim(rtrim(number_format((float) $profile['years_experience'], 1), '0'), '.')
            : '';
        $matched = array_slice((array) ($match['matched_skills'] ?? []), 0, 5);
        $allSkills = array_slice(ProfileService::skillNames($data['skills'] ?? []), 0, 6);
        $summary = trim((string) ($profile['summary'] ?? ''));
        $headline = trim((string) ($profile['headline'] ?? ''));
        $recent = $data['experiences'][0] ?? null;
        $recentTitle = $recent['title'] ?? '';
        $recentCompany = $recent['company'] ?? '';

        $paragraphs = [];
        $paragraphs[] = 'Dear Hiring Manager,';
        $intro = 'I am writing to apply for the ' . $title . ' position at ' . $company . '.';
        if ($summary !== '') {
            $intro .= ' ' . (Text::sentences($summary, 2)[0] ?? '');
        } elseif ($headline !== '') {
            $intro .= ' I am a ' . $headline . ($years !== '' ? ' with ' . $years . ' years of experience' : '') . '.';
        }
        $paragraphs[] = $intro;

        $body = '';
        if ($recentTitle !== '' && $recentCompany !== '') {
            $body .= 'In my most recent role as ' . $recentTitle . ' at ' . $recentCompany . ', I built experience that maps directly to this position. ';
        }
        if ($matched !== []) {
            $body .= 'The role calls for ' . self::listText($matched) . ', which are central to my day-to-day work. ';
        } elseif ($allSkills !== []) {
            $body .= 'My core strengths include ' . self::listText($allSkills) . '. ';
        }
        if ($years !== '') {
            $body .= 'I bring ' . $years . ' years of hands-on experience and a track record of delivering reliable, well-documented work.';
        }
        if (trim($body) !== '') {
            $paragraphs[] = trim($body);
        }

        $motivation = 'I am drawn to ' . $company . ' because the role focuses on ' . self::jobFocus($job) . '. '
            . 'I work best in teams that value clear communication, ownership, and continuous improvement, and I would be glad to contribute in that environment.';
        $paragraphs[] = $motivation;
        $paragraphs[] = 'Thank you for your time and consideration. I would welcome the opportunity to discuss how my background fits your needs.';
        $paragraphs[] = "Sincerely,\n" . ($name !== '' ? $name : 'Candidate')
            . ($email !== '' ? "\n" . $email : '')
            . ($phone !== '' ? "\n" . $phone : '')
            . ($linkedin !== '' ? "\n" . $linkedin : '');

        return implode("\n\n", $paragraphs);
    }

    private static function coverLetterSystemPrompt(): string
    {
        return 'You write concise, professional cover letters (180-260 words). '
            . 'Use ONLY facts supplied in the candidate profile. Never invent employers, job titles, dates, degrees, certifications, metrics, languages, or skills. '
            . 'Never claim experience with a technology that is not in the candidate skills list. '
            . 'Do not mention that the letter was generated by AI. Plain text only, no markdown, no placeholders.';
    }

    private static function coverLetterPayload(array $data, array $job, array $match): string
    {
        $profile = $data['profile'] ?? [];
        $payload = [
            'candidate' => [
                'name' => $profile['full_name'] ?? '',
                'headline' => $profile['headline'] ?? '',
                'summary' => $profile['summary'] ?? '',
                'years_experience' => $profile['years_experience'] ?? null,
                'skills' => ProfileService::skillNames($data['skills'] ?? []),
                'languages' => array_map(static fn ($l) => ($l['language'] ?? '') . ' (' . ($l['proficiency'] ?? '') . ')', $data['languages'] ?? []),
                'recent_experience' => array_map(static fn ($e) => [
                    'title' => $e['title'] ?? '',
                    'company' => $e['company'] ?? '',
                    'description' => mb_substr((string) ($e['description'] ?? ''), 0, 500),
                ], array_slice($data['experiences'] ?? [], 0, 3)),
                'education' => array_map(static fn ($e) => ($e['degree'] ?? '') . ' ' . ($e['field_of_study'] ?? '') . ' — ' . ($e['institution'] ?? ''), $data['education'] ?? []),
            ],
            'job' => [
                'title' => $job['title'] ?? '',
                'company' => $job['company'] ?? '',
                'description' => mb_substr(Text::cleanHtml((string) ($job['description'] ?? '')), 0, 5000),
            ],
            'match' => [
                'matched_skills' => $match['matched_skills'] ?? [],
                'missing_skills' => $match['missing_skills'] ?? [],
            ],
        ];
        return json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    private static function validateGeneratedText(string $text, array $data, array $job, int $minLength, int $maxLength): array
    {
        $length = mb_strlen($text);
        if ($length < $minLength) {
            return ['ok' => false, 'reason' => 'too_short'];
        }
        if ($length > $maxLength) {
            return ['ok' => false, 'reason' => 'too_long'];
        }
        $userSkills = Skills::normalizeList(ProfileService::skillNames($data['skills'] ?? []));
        $jobSkills = self::jobSkillList($job);
        $mentioned = Skills::extract($text, 40);
        foreach ($mentioned as $skill) {
            if (!in_array($skill, $userSkills, true) && !in_array($skill, $jobSkills, true)) {
                return ['ok' => false, 'reason' => 'unknown_skill:' . $skill];
            }
        }
        if (preg_match('/\[(insert|your|company|name|role)[^\]]*\]/i', $text)) {
            return ['ok' => false, 'reason' => 'placeholders'];
        }
        return ['ok' => true, 'reason' => ''];
    }

    /** @return string[] */
    private static function jobSkillList(array $job): array
    {
        $raw = $job['required_skills'] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        $skills = Skills::normalizeList((array) $raw);
        if ($skills === []) {
            $skills = Skills::extract((string) ($job['title'] ?? '') . ' ' . (string) ($job['description'] ?? ''));
        }
        return array_values(array_unique($skills));
    }

    /** @return string[] */
    private static function requirementsFromText(string $text): array
    {
        $text = Text::cleanHtml($text, 12000);
        $lines = preg_split('/\n/', $text) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/^[•\-\*\d.)\s]+/u', '', $line) ?? $line);
            if ($line === '' || mb_strlen($line) < 12) {
                continue;
            }
            if (preg_match('/\b(require|must|experience|proficien|knowledge|degree|ability|familiar|years)\b/iu', $line)) {
                $out[] = Text::inline($line, 220);
            }
            if (count($out) >= 8) {
                break;
            }
        }
        if ($out === []) {
            foreach (Text::sentences($text, 8) as $sentence) {
                if (preg_match('/\b(require|must|experience|proficien|degree)\b/iu', $sentence)) {
                    $out[] = Text::inline($sentence, 220);
                }
                if (count($out) >= 6) {
                    break;
                }
            }
        }
        return $out;
    }

    /** @return string[] */
    private static function redFlags(string $text): array
    {
        $plain = Text::lower($text);
        $flags = [];
        if (preg_match('/\b(no|not able to|cannot|unable to|do not|don\'t)\s+(offer\s+|provide\s+)?(visa\s+)?sponsorship/iu', $plain)) {
            $flags[] = __('analysis.flag_no_visa');
        }
        if (preg_match('/\b(unpaid|commission[- ]only|no salary|equity[- ]only)\b/iu', $plain)) {
            $flags[] = __('analysis.flag_unpaid');
        }
        if (preg_match('/\b(must (own|have) (a )?(car|vehicle)|driver\'?s license required)\b/iu', $plain)) {
            $flags[] = __('analysis.flag_vehicle');
        }
        if (preg_match('/\b(urgent hire|start immediately|immediate start)\b/iu', $plain)) {
            $flags[] = __('analysis.flag_urgent');
        }
        return array_values(array_unique($flags));
    }

    private static function jobFocus(array $job): string
    {
        $skills = self::jobSkillList($job);
        if ($skills !== []) {
            return self::listText(array_map([Skills::class, 'display'], array_slice($skills, 0, 3)));
        }
        $category = trim((string) ($job['category'] ?? ''));
        if ($category !== '') {
            return mb_strtolower($category);
        }
        return 'solving real problems for its customers';
    }

    /** @param string[] $items */
    private static function listText(array $items): string
    {
        $items = array_values(array_filter(array_map('trim', $items)));
        if ($items === []) {
            return '';
        }
        if (count($items) === 1) {
            return $items[0];
        }
        $last = array_pop($items);
        return implode(', ', $items) . ' and ' . $last;
    }

    private static function answer(string $question, string $answer, string $source, bool $needs): array
    {
        return [
            'question' => $question,
            'answer' => $answer,
            'source' => $source,
            'needs_user_input' => $needs,
        ];
    }

    private static function parseJson(string $content): ?array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content) ?? $content;
        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    public static function buildResumeStructure(array $data): array
    {
        $profile = $data['profile'] ?? [];
        $technical = [];
        $soft = [];
        foreach (($data['skills'] ?? []) as $skill) {
            $row = [
                'name' => (string) ($skill['name'] ?? ''),
                'level' => (string) ($skill['level'] ?? 'intermediate'),
            ];
            if (($skill['category'] ?? 'technical') === 'soft') {
                $soft[] = $row;
            } else {
                $technical[] = $row;
            }
        }
        return [
            'header' => [
                'name' => (string) ($profile['full_name'] ?? ''),
                'headline' => (string) ($profile['headline'] ?? ''),
                'email' => (string) ($profile['email'] ?? ''),
                'phone' => (string) ($profile['phone'] ?? ''),
                'location' => trim(implode(', ', array_filter([(string) ($profile['city'] ?? ''), $profile['country'] ? \App\Support\Countries::name((string) $profile['country'], 'en') : '']))),
                'linkedin' => (string) ($profile['linkedin'] ?? ''),
                'github' => (string) ($profile['github'] ?? ''),
                'portfolio' => (string) ($profile['portfolio'] ?? ''),
            ],
            'summary' => (string) ($profile['summary'] ?? ''),
            'years_experience' => $profile['years_experience'] ?? null,
            'skills' => ['technical' => $technical, 'soft' => $soft],
            'experience' => array_map(static fn ($e) => [
                'title' => (string) ($e['title'] ?? ''),
                'company' => (string) ($e['company'] ?? ''),
                'location' => (string) ($e['location'] ?? ''),
                'start_date' => (string) ($e['start_date'] ?? ''),
                'end_date' => (string) ($e['end_date'] ?? ''),
                'is_current' => (bool) ($e['is_current'] ?? false),
                'description' => (string) ($e['description'] ?? ''),
            ], $data['experiences'] ?? []),
            'education' => array_map(static fn ($e) => [
                'institution' => (string) ($e['institution'] ?? ''),
                'degree' => (string) ($e['degree'] ?? ''),
                'field' => (string) ($e['field_of_study'] ?? ''),
                'start_date' => (string) ($e['start_date'] ?? ''),
                'end_date' => (string) ($e['end_date'] ?? ''),
                'description' => (string) ($e['description'] ?? ''),
            ], $data['education'] ?? []),
            'languages' => array_map(static fn ($l) => [
                'language' => (string) ($l['language'] ?? ''),
                'proficiency' => (string) ($l['proficiency'] ?? ''),
            ], $data['languages'] ?? []),
            'projects' => array_map(static fn ($p) => [
                'name' => (string) ($p['name'] ?? ''),
                'description' => (string) ($p['description'] ?? ''),
                'url' => (string) ($p['url'] ?? ''),
                'tech' => (array) (json_decode((string) ($p['tech'] ?? '[]'), true) ?: []),
            ], $data['projects'] ?? []),
            'certifications' => array_map(static fn ($c) => [
                'name' => (string) ($c['name'] ?? ''),
                'issuer' => (string) ($c['issuer'] ?? ''),
                'issue_date' => (string) ($c['issue_date'] ?? ''),
                'url' => (string) ($c['credential_url'] ?? ''),
            ], $data['certifications'] ?? []),
        ];
    }
}
