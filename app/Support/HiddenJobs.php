<?php
declare(strict_types=1);

namespace App\Support;

final class HiddenJobs
{
    public const LIMIT = 300;

    /**
     * @return array<int,int>
     */
    public static function clean(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            $int = is_numeric($id) ? (int) $id : 0;
            if ($int > 0) {
                $ids[$int] = $int;
            }
        }
        return array_values($ids);
    }

    /**
     * @param array<int,mixed> $ids
     * @return array<int,int>
     */
    public static function add(array $ids, int $jobId): array
    {
        $ids = self::clean($ids);
        if ($jobId <= 0) {
            return $ids;
        }
        if (!in_array($jobId, $ids, true)) {
            $ids[] = $jobId;
        }
        return array_slice($ids, -self::LIMIT);
    }

    /**
     * @param array<int,mixed> $ids
     * @return array<int,int>
     */
    public static function remove(array $ids, int $jobId): array
    {
        return array_values(array_filter(
            self::clean($ids),
            static fn (int $id): bool => $id !== $jobId
        ));
    }
}
