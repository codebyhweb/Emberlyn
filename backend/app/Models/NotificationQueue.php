<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Outbound notification queue consumed by background workers.
 */
final class NotificationQueue
{
    public static function enqueue(array $data): int
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO notification_queue
                (uuid, user_id, couple_id, category, type, title, message, payload, channel, scheduled_time)
             VALUES
                (:uuid, :user_id, :couple_id, :category, :type, :title, :message, :payload, :channel, :scheduled_time)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $data['user_id'] ?? null,
            'couple_id' => $data['couple_id'],
            'category' => $data['category'] ?? 'activity',
            'type' => $data['type'] ?? 'general',
            'title' => $data['title'],
            'message' => $data['message'],
            'payload' => isset($data['payload']) ? json_encode($data['payload']) : null,
            'channel' => $data['channel'] ?? 'in_app',
            'scheduled_time' => $data['scheduled_time'] ?? date('Y-m-d H:i:s'),
        ]);
        return (int) $db->lastInsertId();
    }

    /**
     * Due pending rows for the worker (limited + locked by updating status).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function claimDue(int $limit = 200): array
    {
        $limit = max(1, min($limit, 1000));
        $stmt = Database::connection()->prepare(
            'SELECT id FROM notification_queue
             WHERE status = "pending" AND scheduled_time <= NOW()
             ORDER BY scheduled_time ASC
             LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $ids = array_map(static fn (array $r) => (int) $r['id'], $stmt->fetchAll());
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $upd = Database::connection()->prepare(
            "UPDATE notification_queue SET status = 'processing', attempts = attempts + 1 WHERE id IN ({$in}) AND status = 'pending'"
        );
        $upd->execute($ids);

        $fetch = Database::connection()->prepare(
            'SELECT * FROM notification_queue WHERE id IN (' . $in . ') ORDER BY id ASC'
        );
        $fetch->execute($ids);
        return $fetch->fetchAll();
    }

    public static function markSent(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE notification_queue SET status = 'sent', processed_at = NOW() WHERE id = :id"
        )->execute(['id' => $id]);
    }

    public static function markFailed(int $id, string $error): void
    {
        Database::connection()->prepare(
            "UPDATE notification_queue SET status = 'failed', retry_count = retry_count + 1, last_error = :error, processed_at = NOW() WHERE id = :id"
        )->execute(['id' => $id, 'error' => mb_substr($error, 0, 500)]);
    }

    public static function retryAsPending(int $id, int $maxAttempts = 3): void
    {
        $stmt = Database::connection()->prepare(
            'SELECT attempts FROM notification_queue WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $attempts = (int) $stmt->fetchColumn();
        if ($attempts >= $maxAttempts) {
            return;
        }
        Database::connection()->prepare(
            "UPDATE notification_queue SET status = 'pending' WHERE id = :id"
        )->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $payload = json_decode((string) ($row['payload'] ?? 'null'), true);
        return [
            'id' => (int) $row['id'],
            'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'couple_id' => (int) $row['couple_id'],
            'category' => $row['category'],
            'type' => $row['type'],
            'title' => $row['title'],
            'message' => $row['message'],
            'payload' => is_array($payload) ? $payload : null,
            'channel' => $row['channel'],
            'status' => $row['status'],
            'retry_count' => (int) $row['retry_count'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
