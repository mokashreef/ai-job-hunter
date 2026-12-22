<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Services\NotificationService;
use App\Support\NotificationFilter;

final class NotificationController extends Controller
{
    public function index(Request $request): void
    {
        $userId = $this->userId();
        $status = NotificationFilter::normalizeStatus((string) $request->input('filter', ''));
        $type = NotificationFilter::normalizeType((string) $request->input('type', ''));
        $unread = NotificationService::unreadCount($userId);
        $allTotal = Database::count('notifications', 'user_id = ?', [$userId]);
        $total = NotificationService::countForUser($userId, $status, $type);
        $pagination = $this->paginate($total, 25, max(1, (int) $request->input('page', 1)));
        $rows = NotificationService::listForUser(
            $userId,
            $status,
            $type,
            (int) $pagination['per_page'],
            (int) $pagination['offset']
        );
        $readCount = max(0, $allTotal - $unread);
        $this->view('notifications/index', [
            'title' => __('notifications.title'),
            'notifications' => $rows,
            'pagination' => $pagination,
            'unread' => $unread,
            'readCount' => $readCount,
            'filterStatus' => $status,
            'filterType' => $type,
            'total' => $total,
            'allTotal' => $allTotal,
            'types' => NotificationFilter::TYPES,
        ], 'layouts/app');
    }

    public function recent(): void
    {
        $userId = $this->userId();
        $rows = NotificationService::recent($userId, 8);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'title' => (string) $row['title'],
                'body' => (string) ($row['body'] ?? ''),
                'link' => $row['link'] !== null ? url((string) $row['link']) : null,
                'read' => !empty($row['read_at']),
                'time' => time_ago((string) $row['created_at']),
            ];
        }
        json_response(['ok' => true, 'unread' => NotificationService::unreadCount($userId), 'items' => $out]);
    }

    public function read(Request $request, string $id): never
    {
        NotificationService::markRead($this->userId(), (int) $id);
        if ($request->expectsJson()) {
            json_response(['ok' => true]);
        }
        $notification = Database::first('SELECT link FROM notifications WHERE id = ? AND user_id = ?', [(int) $id, $this->userId()]);
        $link = (string) ($notification['link'] ?? '');
        $this->success(__('notifications.marked_read'), $link !== '' ? $link : '/notifications');
    }

    public function readAll(Request $request): never
    {
        $count = NotificationService::markAllRead($this->userId());
        if ($request->expectsJson()) {
            json_response(['ok' => true, 'count' => $count]);
        }
        $this->success(__('notifications.all_read'), '/notifications');
    }

    public function delete(Request $request, string $id): never
    {
        $deleted = NotificationService::delete($this->userId(), (int) $id);
        if (!$deleted) {
            if ($request->expectsJson()) {
                json_response(['ok' => false, 'error' => __('notifications.not_found')], 404);
            }
            $this->fail(__('notifications.not_found'), '/notifications');
        }
        if ($request->expectsJson()) {
            json_response(['ok' => true]);
        }
        $this->success(__('notifications.deleted'), '/notifications');
    }

    public function clearRead(Request $request): never
    {
        $count = NotificationService::deleteRead($this->userId());
        if ($request->expectsJson()) {
            json_response(['ok' => true, 'count' => $count]);
        }
        $this->success(__('notifications.cleared'), '/notifications');
    }
}
