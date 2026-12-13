<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class ProfileService
{
    /** @return array<string,mixed> */
    public static function ensure(int $userId): array
    {
        $profile = Database::first('SELECT * FROM user_profiles WHERE user_id = ? LIMIT 1', [$userId]);
        if ($profile) {
            return $profile;
        }
        $user = Database::first('SELECT name, email FROM users WHERE id = ?', [$userId]);
        $id = Database::insert('user_profiles', [
            'user_id'     => $userId,
            'full_name'   => $user['name'] ?? null,
            'email'       => $user['email'] ?? null,
            'country'     => null,
            'work_types'  => json_encode(['full_time']),
            'contract_types' => json_encode(['full_time']),
            'work_countries' => json_encode([]),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        return Database::first('SELECT * FROM user_profiles WHERE id = ?', [$id]) ?? [];
    }

    /** @return array{profile:array,skills:array,languages:array,experiences:array,education:array,projects:array,certifications:array,completeness:int} */
    public static function load(int $userId): array
    {
        $profile = self::ensure($userId);
        $skills = Database::select('SELECT * FROM user_skills WHERE user_id = ? ORDER BY category ASC, name ASC', [$userId]);
        $languages = Database::select('SELECT * FROM user_languages WHERE user_id = ? ORDER BY language ASC', [$userId]);
        $experiences = Database::select('SELECT * FROM user_experiences WHERE user_id = ? ORDER BY is_current DESC, start_date DESC, id DESC', [$userId]);
        $education = Database::select('SELECT * FROM user_education WHERE user_id = ? ORDER BY end_date DESC, id DESC', [$userId]);
        $projects = Database::select('SELECT * FROM user_projects WHERE user_id = ? ORDER BY id DESC', [$userId]);
        $certifications = Database::select('SELECT * FROM user_certifications WHERE user_id = ? ORDER BY issue_date DESC, id DESC', [$userId]);
        $data = [
            'profile' => $profile,
            'skills' => $skills,
            'languages' => $languages,
            'experiences' => $experiences,
            'education' => $education,
            'projects' => $projects,
            'certifications' => $certifications,
        ];
        $data['completeness'] = self::completeness($data);
        return $data;
    }

    public static function completeness(array $data): int
    {
        $profile = $data['profile'] ?? [];
        $checks = [
            !empty($profile['full_name']),
            !empty($profile['headline']),
            !empty($profile['summary']),
            !empty($profile['phone']),
            !empty($profile['country']),
            !empty($profile['years_experience']) || !empty($data['experiences']),
            !empty($data['experiences']),
            !empty($data['education']),
            count($data['skills'] ?? []) >= 3,
            count($data['languages'] ?? []) >= 1,
            !empty($profile['linkedin']) || !empty($profile['github']) || !empty($profile['portfolio']),
        ];
        $done = count(array_filter($checks));
        return (int) round(($done / count($checks)) * 100);
    }

    /** @param array $skills @return string[] */
    public static function skillNames(array $skills): array
    {
        return array_values(array_filter(array_map(static fn ($s) => is_array($s) ? (string) ($s['name'] ?? '') : (string) $s, $skills)));
    }

    public static function hasMinimumProfile(array $data): bool
    {
        $profile = $data['profile'] ?? [];
        return !empty($profile['full_name']) && (!empty($profile['headline']) || !empty($profile['summary'])) && count($data['skills'] ?? []) >= 1;
    }
}
