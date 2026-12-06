<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\DeviceToken;
use Emberlyn\Models\Notification;
use Emberlyn\Models\NotificationPreference;
use Emberlyn\Models\NotificationQueue;

/**
 * Creates and delivers notifications.
 *
 * - In-app notifications are inserted immediately and pushed through the
 *   queue as well (so workers can fire FCM push).
 * - Per-user daily caps and per-category/channel preferences are enforced
 *   to avoid spam.
 */
final class NotificationService
{
    /**
     * Create an in-app notification now.
     */
    public static function notify(int $userId, int $coupleId, string $category, string $type, string $title, string $message, ?array $payload = null): array
    {
        return Notification::create([
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'category' => $category,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data_payload' => $payload,
        ]);
    }

    /**
     * Queue a notification for delivery (in-app + optional push).
     */
    public static function enqueue(int $userId, int $coupleId, string $category, string $type, string $title, string $message, ?array $payload = null, string $channel = 'in_app', ?string $scheduledAt = null): int
    {
        return NotificationQueue::enqueue([
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'category' => $category,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'payload' => $payload,
            'channel' => $channel,
            'scheduled_time' => $scheduledAt ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Daily cap + preference gate before creating anything.
     */
    public static function mayNotify(int $userId, string $category, string $channel): bool
    {
        // Respect explicit preferences (default on).
        if (!NotificationPreference::isEnabled($userId, $category, $channel)) {
            return false;
        }
        // Daily cap.
        $limit = (int) config('engagement.max_per_user_per_day', 30);
        $from = date('Y-m-d 00:00:00');
        $to = date('Y-m-d 23:59:59');
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['user_id' => $userId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn() < $limit;
    }

    /**
     * Deliver a queued item: in-app insert + optional FCM push.
     */
    public static function deliver(array $queueRow): bool
    {
        $ok = true;
        if ($queueRow['user_id'] !== null) {
            Notification::create([
                'user_id' => (int) $queueRow['user_id'],
                'couple_id' => (int) $queueRow['couple_id'],
                'category' => $queueRow['category'],
                'type' => $queueRow['type'],
                'title' => $queueRow['title'],
                'message' => $queueRow['message'],
                'data_payload' => $queueRow['payload'],
            ]);
        }
        if ($queueRow['channel'] === 'push' && (bool) config('engagement.push_enabled', false) && $queueRow['user_id'] !== null) {
            $ok = PushService::sendToUser((int) $queueRow['user_id'], $queueRow['title'], $queueRow['message'], $queueRow['payload']);
        }
        return $ok;
    }
}
