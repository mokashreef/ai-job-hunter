<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Picks related jobs for a job detail page.
 *
 * A related job shares the current job's category, its company, or at least
 * one required skill.
 */
final class JobRelated
{
    /**
     * @param array<string,mixed> $job current job row
     * @param array<int,array<string,mixed>> $candidates other active job rows
     * @return array<int,array<string,mixed>> at most $limit rows, in candidate order
     */
    public static function pick(array $job, array $candidates, int $limit = 3): array
    {
        $currentId = (int) ($job['id'] ?? 0);
        $currentSkills = self::skillsOf($job);
        $out = [];
        foreach ($candidates as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $currentId) {
                continue;
            }
            if (!self::relates($job, $candidate, $currentSkills)) {
                continue;
            }
            $out[] = $candidate;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $job
     * @param array<string,mixed> $candidate
     * @param array<int,string> $currentSkills
     */
    private static function relates(array $job, array $candidate, array $currentSkills): bool
    {
        $jobCategory = (string) ($job['category'] ?? '');
        $candidateCategory = (string) ($candidate['category'] ?? '');
        if ($jobCategory !== '' && $candidateCategory === $jobCategory) {
            return true;
        }
        $jobCompany = (string) ($job['company'] ?? '');
        $candidateCompany = (string) ($candidate['company'] ?? '');
        if ($jobCompany !== '' && $candidateCompany === $jobCompany) {
            return true;
        }
        $candidateSkills = self::skillsOf($candidate);
        return array_intersect($currentSkills, $candidateSkills) !== [];
    }

    /**
     * @param array<string,mixed> $job
     * @return array<int,string>
     */
    private static function skillsOf(array $job): array
    {
        $value = $job['required_skills'] ?? null;
        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values(array_map('strval', $decoded));
            }
        }
        return [];
    }
}
