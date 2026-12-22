<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Normalizes admin application search filters and builds their SQL predicate.
 */
final class AdminApplicationFilter
{
    public const STATUSES = [
        'saved', 'prepared', 'submitted', 'confirmed', 'requires_action', 'failed',
        'interview', 'offer', 'rejected', 'withdrawn',
    ];

    public static function normalizeQuery(?string $value): string
    {
        return trim((string) $value);
    }

    public static function normalizeStatus(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, self::STATUSES, true) ? $value : '';
    }

    /**
     * @return array{0:string,1:array<int,string>}
     */
    public static function where(string $q, string $status): array
    {
        $where = ['1=1'];
        $params = [];
        $q = self::normalizeQuery($q);
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $needle = mb_strtolower($like);
            $where[] = '(LOWER(u.name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(j.title) LIKE ? OR LOWER(j.company) LIKE ?)';
            array_push($params, $needle, $needle, $needle, $needle);
        }
        $status = self::normalizeStatus($status);
        if ($status !== '') {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        return [implode(' AND ', $where), $params];
    }
}
