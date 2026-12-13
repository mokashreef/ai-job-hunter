<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Mailer;

/**
 * Conservative auto-apply worker.
 *
 * It only *sends* applications when every condition is true: the user opted in,
 * the match score passes their threshold, the employer accepts email
 * applications, and a real mail driver is configured. Everything else becomes
 * a prepared package that the candidate reviews and submits themselves — the
 * platform never claims an external/API application was submitted.
 */
final class AutoApplyService
{
    public static function run(int $maxUsers = 3): array
    {
        $users = Database::select(
            'SELECT s.* FROM auto_apply_settings s JOIN users u ON u.id = s.user_id'
            . " WHERE s.enabled = 1 AND u.status = 'active'"
            . ' ORDER BY COALESCE(s.updated_at, s.created_at) ASC LIMIT ' . max(1, min(20, $maxUsers))
        );
        $prepared = 0;
        $submitted = 0;
        $usersTouched = 0;
        $previous = Lang::locale();
        foreach ($users as $settings) {
            $userId = (int) $settings['user_id'];
            $locale = (string) Database::value('SELECT locale FROM user_settings WHERE user_id = ?', [$userId], 'en');
            Lang::load($locale !== '' ? $locale : 'en', false);
            $result = self::runForUser($userId, $settings);
            $prepared += $result['prepared'];
            $submitted += $result['submitted'];
            $usersTouched++;
        }
        Lang::load($previous, false);
        return ['users' => $usersTouched, 'prepared' => $prepared, 'submitted' => $submitted];
    }

    /** @return array{prepared:int,submitted:int,skipped:int} */
    public static function runForUser(int $userId, array $settings): array
    {
        $summary = ['prepared' => 0, 'submitted' => 0, 'skipped' => 0];
        $minScore = max(0, min(100, (int) ($settings['min_match_score'] ?? 75)));
        $maxPerDay = max(1, min(50, (int) ($settings['max_per_day'] ?? 5)));
        $today = gmdate('Y-m-d 00:00:00');
        $submittedToday = (int) Database::value(
            "SELECT COUNT(*) FROM applications WHERE user_id = ? AND status IN ('submitted','confirmed','interview','offer') AND COALESCE(submitted_at, updated_at) >= ?",
            [$userId, $today],
            0
        );
        $remaining = max(0, $maxPerDay - $submittedToday);
        if ($remaining === 0) {
            return $summary;
        }

        $excludedCompanies = self::lowerList(json_decode((string) ($settings['excluded_companies'] ?? '[]'), true) ?: []);
        $excludedSources = self::lowerList(json_decode((string) ($settings['excluded_sources'] ?? '[]'), true) ?: []);
        $allowedTypes = self::lowerList(json_decode((string) ($settings['allowed_job_types'] ?? '[]'), true) ?: []);
        $minSalary = isset($settings['min_salary']) && $settings['min_salary'] !== null ? (float) $settings['min_salary'] : 0.0;
        $onlyVerifiedRemote = (int) ($settings['only_verified_remote'] ?? 0) === 1;
        $automatic = (string) ($settings['mode'] ?? 'assisted') === 'automatic';
        $autoSubmit = (int) ($settings['auto_submit'] ?? 0) === 1;
        $generateCv = (int) ($settings['auto_generate_cv'] ?? 1) === 1;
        $generateLetter = (int) ($settings['auto_generate_cover_letter'] ?? 1) === 1;

        $candidates = MatchService::top($userId, 40, $minScore);
        $processed = 0;
        foreach ($candidates as $job) {
            if ($processed >= 3 || $summary['submitted'] >= $remaining) {
                break;
            }
            $match = $job['match'] ?? [];
            if (($match['eligibility']['status'] ?? 'unknown') === 'ineligible') {
                $summary['skipped']++;
                continue;
            }
            if ($allowedTypes !== []) {
                $type = strtolower((string) ($job['employment_type'] ?? ''));
                if ($type === '' || !in_array($type, $allowedTypes, true)) {
                    $summary['skipped']++;
                    continue;
                }
            }
            if ($excludedCompanies !== [] && in_array(strtolower(trim((string) $job['company'])), $excludedCompanies, true)) {
                $summary['skipped']++;
                continue;
            }
            if ($excludedSources !== []) {
                $slug = strtolower((string) Database::value(
                    'SELECT s.slug FROM job_sources s WHERE s.id = ?',
                    [(int) ($job['source_id'] ?? 0)],
                    ''
                ));
                if ($slug !== '' && in_array($slug, $excludedSources, true)) {
                    $summary['skipped']++;
                    continue;
                }
            }
            if ($minSalary > 0) {
                $top = (float) ($job['salary_max'] ?? $job['salary_min'] ?? 0);
                if ($top > 0 && $top < $minSalary) {
                    $summary['skipped']++;
                    continue;
                }
            }
            if ($onlyVerifiedRemote && ((string) ($job['is_remote'] ?? '') !== 'remote' || empty($job['last_verified_at']))) {
                $summary['skipped']++;
                continue;
            }
            $exists = Database::count('applications', 'user_id = ? AND job_id = ?', [$userId, (int) $job['id']]);
            if ($exists > 0) {
                continue;
            }

            try {
                $application = ApplicationService::ensure($userId, (int) $job['id'], (int) ($match['score'] ?? 0));
            } catch (\Throwable) {
                continue;
            }
            $processed++;

            if ($generateCv || $generateLetter) {
                $package = ApplicationService::generatePackage((int) $application['id'], $userId);
                if (!$package['ok']) {
                    $summary['skipped']++;
                    continue;
                }
                $summary['prepared']++;
            }

            $method = (string) Database::value('SELECT application_method FROM jobs WHERE id = ?', [(int) $job['id']], 'external');
            $canAutoSend = $automatic && $autoSubmit && $method === 'email' && Mailer::isConfigured() && Mailer::driver() !== 'log';

            if ($canAutoSend) {
                $result = ApplicationService::submit((int) $application['id'], $userId, true);
                if ($result['ok']) {
                    $summary['submitted']++;
                    continue;
                }
            }

            NotificationService::notifyOnce(
                $userId,
                'autoapply',
                __('autoapply.notify_ready_title', ['title' => (string) $job['title']]),
                $canAutoSend || $automatic
                    ? __('autoapply.notify_ready_body', ['company' => (string) $job['company']])
                    : __('autoapply.notify_assisted_body', ['company' => (string) $job['company']]),
                '/applications/' . $application['id'],
                72
            );
        }

        return $summary;
    }

    /** @param mixed $values @return string[] */
    private static function lowerList(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $out = [];
        foreach ($values as $value) {
            $value = strtolower(trim((string) $value));
            if ($value !== '') {
                $out[] = $value;
            }
        }
        return array_values(array_unique($out));
    }
}
