<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — In-app notifications for a user within a couple.
 */
final class Notification
{
    public const CATEGORIES = ['system', 'emotional', 'activity', 'ai', 'engagement'];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO notifications (uuid, user_id, couple_id, category, type, title, message, data_payload)
             VALUES (:uuid, :user_id, :couple_id, :category, :type, :title, :message, :data_payload)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $data['user_id'],
            'couple_id' => $data['couple_id'],
            'category' => $data['category'] ?? 'activity',
            'type' => $data['type'] ?? 'general',
            'title' => $data['title'],
            'message' => $data['message'],
            'data_payload' => isset($data['data_payload']) ? json_encode($data['data_payload']) : null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM notifications WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToUser(int $id, int $userId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM notifications WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Paginated list for a user with optional category filter.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForUser(int $userId, ?string $category = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['user_id = :user_id'];
        $bind = ['user_id' => $userId];
        if ($category !== null && $category !== 'all' && in_array($category, self::CATEGORIES, true)) {
            $where[] = 'category = :category';
            $bind['category'] = $category;
        }
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM notifications WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function unreadCount(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function markRead(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = :id'
        )->execute(['id' => $id]);
    }

    public static function markAllRead(int $userId): void
    {
        Database::connection()->prepare(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = :user_id AND is_read = 0'
        )->execute(['user_id' => $userId]);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM notifications WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $payload = json_decode((string) ($row['data_payload'] ?? 'null'), true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'user_id' => (int) $row['user_id'],
            'couple_id' => (int) $row['couple_id'],
            'category' => $row['category'],
            'type' => $row['type'],
            'title' => $row['title'],
            'message' => $row['message'],
            'data_payload' => is_array($payload) ? $payload : null,
            'is_read' => (int) $row['is_read'] === 1,
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
