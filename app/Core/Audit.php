<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Append-only audit trail for security-relevant actions.
 * Failures are swallowed: audit logging must never break a user action.
 */
final class Audit
{
    public static function log(?int $userId, string $action, ?string $entity = null, mixed $entityId = null, array $meta = []): void
    {
        try {
            Database::insert('audit_logs', [
                'user_id'   => $userId,
                'action'    => mb_substr($action, 0, 80),
                'entity'    => $entity !== null ? mb_substr($entity, 0, 60) : null,
                'entity_id' => $entityId !== null ? mb_substr((string) $entityId, 0, 60) : null,
                'ip'        => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                'meta_json' => $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Never surface audit failures to the caller.
        }
    }
}
