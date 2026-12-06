<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

/**
 * Per-user delivery queue. Decouples message writes from delivery and gives
 * us a clean upgrade path to WebSockets: the same events can be published
 * to a pub/sub (Redis) channel later without changing the API contract.
 */
final class ChatEvent
{
    public const TYPE_MESSAGE = 'message';
    public const TYPE_DELIVERED = 'delivered';
    public const TYPE_READ = 'read';
    public const TYPE_TYPING = 'typing';

    /**
     * Queue an event for a specific user.
     */
    public static function push(int $userId, string $type, array $payload): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO chat_events (user_id, type, payload, created_at)
             VALUES (:user_id, :type, :payload, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'type' => $type,
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Fetch events newer than $afterId for a user (for polling).
     *
     * @return array<int, array{id: int, type: string, payload: array<string, mixed>}>
     */
    public static function listAfter(int $userId, int $afterId, int $limit = 100): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, type, payload FROM chat_events
             WHERE user_id = :user_id AND id > :after_id
             ORDER BY id ASC LIMIT :limit'
        );
        $stmt->bindValue('user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue('after_id', $afterId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = [
                'id' => (int) $row['id'],
                'type' => $row['type'],
                'payload' => json_decode($row['payload'], true) ?: [],
            ];
        }
        return $result;
    }

    /**
     * Latest event id for a user (polling cursor).
     */
    public static function lastId(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(id), 0) FROM chat_events WHERE user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
