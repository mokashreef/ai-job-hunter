<?php
declare(strict_types=1);

namespace App\Support;

final class JobTypes
{
    /** @return array<string,string> canonical => lang key */
    public static function options(): array
    {
        return [
            'full_time'  => 'jobtype.full_time',
            'part_time'  => 'jobtype.part_time',
            'contract'   => 'jobtype.contract',
            'freelance'  => 'jobtype.freelance',
            'internship' => 'jobtype.internship',
            'temporary'  => 'jobtype.temporary',
            'volunteer'  => 'jobtype.volunteer',
            'other'      => 'jobtype.other',
        ];
    }

    public static function normalize(?string $value): string
    {
        $v = Text::lower(trim((string) $value));
        if ($v === '') {
            return 'unknown';
        }
        if (array_key_exists($v, self::options())) {
            return $v;
        }
        $map = [
            'full_time' => ['full time', 'full-time', 'fulltime', 'permanent', 'regular full time', 'full time employee', 'f/t'],
            'part_time' => ['part time', 'part-time', 'parttime', 'p/t'],
            'freelance' => ['freelance', 'freelancer', 'independent contractor', 'independent contractors'],
            'contract'  => ['contract', 'contractor', 'contractors', 'fixed term', 'fixed-term', 'fixed term contract', 'b2b'],
            'internship' => ['internship', 'intern', 'trainee', 'traineeship', 'graduate program'],
            'temporary' => ['temporary', 'temp', 'seasonal', 'locum'],
            'volunteer' => ['volunteer', 'voluntary'],
        ];
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if ($v === $alias) {
                    return $canonical;
                }
            }
        }
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (self::containsWord($v, $alias)) {
                    return $canonical;
                }
            }
        }
        return 'other';
    }

    /** Whole-word/phrase match so "intern" does not match "internal" or "contract" match "contractor". */
    private static function containsWord(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return false;
        }
        return (bool) preg_match('/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}])/u', $haystack);
    }

    public static function label(?string $value): string
    {
        $canonical = self::normalize($value);
        return __('' . (self::options()[$canonical] ?? 'jobtype.other'));
    }

    /** @return array<string,string> canonical => lang key */
    public static function levels(): array
    {
        return [
            'internship' => 'level.internship',
            'entry'      => 'level.entry',
            'junior'     => 'level.junior',
            'mid'        => 'level.mid',
            'senior'     => 'level.senior',
            'lead'       => 'level.lead',
            'executive'  => 'level.executive',
            'unknown'    => 'level.unknown',
        ];
    }

    public static function normalizeLevel(?string $value): string
    {
        $v = Text::lower(trim((string) $value));
        if ($v === '') {
            return 'unknown';
        }
        $map = [
            'internship' => ['internship', 'intern', 'trainee', 'placement'],
            'entry'      => ['entry level', 'entry-level', 'entry', 'graduate', 'new grad', 'no experience'],
            'junior'     => ['junior', 'jr', 'jr.'],
            'mid'        => ['mid level', 'mid-level', 'mid', 'intermediate', 'regular'],
            'senior'     => ['senior', 'sr', 'sr.'],
            'lead'       => ['lead', 'principal', 'staff', 'manager', 'head of', 'supervisor'],
            'executive'  => ['executive', 'director', 'vp', 'vice president', 'chief', 'cto', 'ceo', 'cfo'],
        ];
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if ($v === $alias) {
                    return $canonical;
                }
            }
        }
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (self::containsWord($v, $alias)) {
                    return $canonical;
                }
            }
        }
        return 'unknown';
    }

    public static function levelLabel(?string $value): string
    {
        $canonical = self::normalizeLevel($value);
        return __(self::levels()[$canonical] ?? 'level.unknown');
    }

    public static function levelFromYears(float $years): string
    {
        if ($years < 1) {
            return 'entry';
        }
        if ($years < 2.5) {
            return 'junior';
        }
        if ($years < 6) {
            return 'mid';
        }
        if ($years < 10) {
            return 'senior';
        }
        return 'lead';
    }

    public static function levelRank(?string $level): int
    {
        return match (self::normalizeLevel($level)) {
            'internship' => 0,
            'entry' => 1,
            'junior' => 2,
            'mid' => 3,
            'senior' => 4,
            'lead' => 5,
            'executive' => 6,
            default => 3,
        };
    }
}
