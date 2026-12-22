<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Normalizes and translates the application follow-up filter into SQL.
 */
final class FollowUpFilter
{
    public static function normalize(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, ['due', 'upcoming', 'none'], true) ? $value : '';
    }

    /**
     * @return array{0:string,1:array<int,string>}|null
     */
    public static function condition(string $filter, string $today): ?array
    {
        $filter = self::normalize($filter);
        $hasDate = "a.follow_up_at IS NOT NULL AND a.follow_up_at != ''";
        return match ($filter) {
            'due' => [
                $hasDate . " AND a.follow_up_at <= ? AND a.status NOT IN ('rejected','withdrawn')",
                [$today],
            ],
            'upcoming' => [
                $hasDate . " AND a.follow_up_at > ? AND a.status NOT IN ('rejected','withdrawn')",
                [$today],
            ],
            'none' => ["(a.follow_up_at IS NULL OR a.follow_up_at = '')", []],
            default => null,
        };
    }
}
