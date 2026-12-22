<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Mailer;
use App\Support\NotificationFilter;

final class NotificationService
{
    public static function notify(
        int $userId,
        string $type,
        string $title,
        string $body = '',
        ?string $link = null,
        bool $queueEmail = false
    ): int {
        $id = Database::insert('notifications', [
            'user_id'    => $userId,
            'type'       => mb_substr($type, 0, 40),
            'title'      => mb_substr($title, 0, 190),
            'body'       => $body !== '' ? mb_substr($body, 0, 4000) : null,
            'link'       => $link !== null ? mb_substr($link, 0, 255) : null,
            'created_at' => now(),
        ]);

        if ($queueEmail) {
            $settings = Database::first('SELECT * FROM user_settings WHERE user_id = ?', [$userId]);
            $allowed = $settings === null
                || (int) ($settings['email_notifications'] ?? 1) === 1;
            if ($type === 'match' && $settings !== null && (int) ($settings['notify_new_matches'] ?? 1) !== 1) {
                $allowed = false;
            }
            if ($type === 'application' && $settings !== null && (int) ($settings['notify_application_status'] ?? 1) !== 1) {
                $allowed = false;
            }
            if ($allowed && Mailer::isConfigured()) {
                $email = (string) Database::value('SELECT email FROM users WHERE id = ?', [$userId], '');
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $url = $link !== null ? url($link) : url('/notifications');
                    $html = '<div style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;line-height:1.6;color:#0f1c1a">'
                        . '<h2 style="color:#0f766e;font-size:20px;margin:0 0 12px">' . e($title) . '</h2>'
                        . ($body !== '' ? '<p style="margin:0 0 16px">' . e($body) . '</p>' : '')
                        . '<p><a href="' . e($url) . '" style="display:inline-block;background:#0f766e;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">' . e(__('notifications.open')) . '</a></p>'
                        . '<p style="color:#5b6f6b;font-size:12px;margin-top:24px">' . e(__('brand.tagline')) . '</p></div>';
                    try {
                        Mailer::queue($email, $title, $html, $body . "\n\n" . $url);
                    } catch (\Throwable) {
                        // Email is best-effort; the in-app notification already exists.
                    }
                }
            }
        }
        return $id;
    }

    public static function unreadCount(int $userId): int
    {
        return Database::count('notifications', 'user_id = ? AND read_at IS NULL', [$userId]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function listForUser(int $userId, string $status = 'all', string $type = '', int $limit = 25, int $offset = 0): array
    {
        [$where, $params] = NotificationFilter::where($userId, $status, $type);
        return Database::select(
            'SELECT * FROM notifications WHERE ' . $where . ' ORDER BY created_at DESC, id DESC LIMIT '
            . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public static function countForUser(int $userId, string $status = 'all', string $type = ''): int
    {
        [$where, $params] = NotificationFilter::where($userId, $status, $type);
        return Database::count('notifications', $where, $params);
    }

    /** @return array<int,array<string,mixed>> */
    public static function recent(int $userId, int $limit = 8): array
    {
        return Database::select(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    public static function markRead(int $userId, int $notificationId): void
    {
        Database::execute(
            'UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL',
            [now(), $notificationId, $userId]
        );
    }

    public static function markAllRead(int $userId): int
    {
        return Database::execute(
            'UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL',
            [now(), $userId]
        );
    }

    public static function delete(int $userId, int $notificationId): bool
    {
        return Database::delete(
            'notifications',
            'id = ? AND user_id = ?',
            [$notificationId, $userId]
        ) > 0;
    }

    public static function deleteRead(int $userId): int
    {
        return Database::delete(
            'notifications',
            'user_id = ? AND read_at IS NOT NULL',
            [$userId]
        );
    }

    /** Send a warning only once per type+link within a window. */
    public static function notifyOnce(int $userId, string $type, string $title, string $body, ?string $link, int $windowHours = 24): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - $windowHours * 3600);
        $exists = Database::value(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ? AND COALESCE(link, \'\') = ? AND created_at >= ?',
            [$userId, $type, (string) $link, $since],
            0
        );
        if ((int) $exists > 0) {
            return false;
        }
        self::notify($userId, $type, $title, $body, $link, false);
        return true;
    }
}
