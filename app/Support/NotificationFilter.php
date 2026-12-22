<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Normalizes notification inbox filters and turns them into SQL predicates.
 */
final class NotificationFilter
{
    public const TYPES = ['match', 'application', 'system', 'reminder', 'digest', 'job_alert'];

    public static function normalizeStatus(?string $value): string
    {
        return strtolower(trim((string) $value)) === 'unread' ? 'unread' : 'all';
    }

    public static function normalizeType(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, self::TYPES, true) ? $value : '';
    }

    /**
     * @return array{0:string,1:array<int,mixed>}
     */
    public static function where(int $userId, string $status, string $type): array
    {
        $where = ['user_id = ?'];
        $params = [$userId];
        if (self::normalizeStatus($status) === 'unread') {
            $where[] = 'read_at IS NULL';
        }
        $type = self::normalizeType($type);
        if ($type !== '') {
            $where[] = 'type = ?';
            $params[] = $type;
        }
        return [implode(' AND ', $where), $params];
    }
}
