<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class Message
{
    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPE_VIDEO = 'video';
    public const TYPE_VOICE = 'voice';
    public const TYPE_FILE = 'file';

    public const STATUS_SENT = 'sent';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_READ = 'read';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $messageUuid = uuid();
        $stmt = $db->prepare(
            'INSERT INTO messages (uuid, thread_id, sender_id, receiver_id, type, content, media_url, media_meta, status, client_id, created_at)
             VALUES (:uuid, :thread_id, :sender_id, :receiver_id, :type, :content, :media_url, :media_meta, :status, :client_id, :created_at)'
        );
        $stmt->execute([
            'uuid' => $messageUuid,
            'thread_id' => $data['thread_id'],
            'sender_id' => $data['sender_id'],
            'receiver_id' => $data['receiver_id'],
            'type' => $data['type'],
            'content' => $data['content'],
            'media_url' => $data['media_url'] ?? null,
            'media_meta' => isset($data['media_meta']) ? json_encode($data['media_meta'], JSON_UNESCAPED_SLASHES) : null,
            'status' => $data['status'] ?? self::STATUS_SENT,
            'client_id' => $data['client_id'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return self::hydrate(self::findById((int) $db->lastInsertId()));
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM messages WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Phase 12 — moderation: delete a message.
     */
    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM messages WHERE id = :id')->execute(['id' => $id]);
    }

    public static function findByThreadAndClientId(int $threadId, string $clientId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM messages WHERE thread_id = :thread_id AND client_id = :client_id LIMIT 1'
        );
        $stmt->execute(['thread_id' => $threadId, 'client_id' => $clientId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Paginated, newest-first query returned oldest-first (cursor = before_id).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForThread(int $threadId, ?int $beforeId, int $limit): array
    {
        $sql = 'SELECT * FROM messages WHERE thread_id = :thread_id';
        if ($beforeId !== null) {
            $sql .= ' AND id < :before_id';
        }
        $sql .= ' ORDER BY id DESC LIMIT :limit';

        $stmt = Database::connection()->prepare($sql);
        $stmt->bindValue('thread_id', $threadId, PDO::PARAM_INT);
        if ($beforeId !== null) {
            $stmt->bindValue('before_id', $beforeId, PDO::PARAM_INT);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $rows = array_reverse($rows);
        return array_map([self::class, 'hydrate'], $rows);
    }

    /**
     * Mark messages from $senderId to $receiverId as delivered (sent -> delivered).
     * Returns the number of rows transitioned.
     */
    public static function markDelivered(int $threadId, int $senderId, int $receiverId): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE messages
             SET status = :delivered
             WHERE thread_id = :thread_id AND sender_id = :sender_id AND receiver_id = :receiver_id AND status = :sent'
        );
        $stmt->execute([
            'delivered' => self::STATUS_DELIVERED,
            'thread_id' => $threadId,
            'sender_id' => $senderId,
            'receiver_id' => $receiverId,
            'sent' => self::STATUS_SENT,
        ]);
        return $stmt->rowCount();
    }

    /**
     * Mark messages up to $upToId from $senderId to $receiverId as read.
     */
    public static function markReadUpTo(int $threadId, int $senderId, int $receiverId, int $upToId): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE messages
             SET status = :read
             WHERE thread_id = :thread_id
               AND sender_id = :sender_id
               AND receiver_id = :receiver_id
               AND id <= :up_to_id
               AND status <> :read'
        );
        $stmt->execute([
            'read' => self::STATUS_READ,
            'thread_id' => $threadId,
            'sender_id' => $senderId,
            'receiver_id' => $receiverId,
            'up_to_id' => $upToId,
        ]);
        return $stmt->rowCount();
    }

    public static function unreadCount(int $threadId, int $receiverId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM messages WHERE thread_id = :thread_id AND receiver_id = :receiver_id AND status <> :read'
        );
        $stmt->execute(['thread_id' => $threadId, 'receiver_id' => $receiverId, 'read' => self::STATUS_READ]);
        return (int) $stmt->fetchColumn();
    }

    public static function maxIdForThread(int $threadId): int
    {
        $stmt = Database::connection()->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE thread_id = :thread_id');
        $stmt->execute(['thread_id' => $threadId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Message count for a thread on a single day (relationship analytics).
     */
    public static function countForThreadOnDate(int $threadId, string $date): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM messages WHERE thread_id = :thread_id AND DATE(created_at) = :date'
        );
        $stmt->execute(['thread_id' => $threadId, 'date' => $date]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Message count for a thread within a date window.
     */
    public static function countForThreadBetween(int $threadId, string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM messages
             WHERE thread_id = :thread_id AND DATE(created_at) BETWEEN :from AND :to'
        );
        $stmt->execute(['thread_id' => $threadId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Distinct days with activity in a thread (communication streak).
     *
     * @return array<int, string>
     */
    public static function distinctDatesForThread(int $threadId, int $days): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT DATE(created_at) FROM messages
             WHERE thread_id = :thread_id AND created_at >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
             ORDER BY DATE(created_at) DESC'
        );
        $stmt->bindValue('thread_id', $threadId, PDO::PARAM_INT);
        $stmt->bindValue('days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Public-facing shape with ISO-8601 timestamps.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'thread_id' => (int) $row['thread_id'],
            'sender_id' => (int) $row['sender_id'],
            'receiver_id' => (int) $row['receiver_id'],
            'type' => $row['type'],
            'content' => $row['content'],
            'media_url' => $row['media_url'],
            'media_meta' => $row['media_meta'] !== null && $row['media_meta'] !== '' ? json_decode($row['media_meta'], true) : null,
            'status' => $row['status'],
            'client_id' => $row['client_id'],
            'created_at' => self::toIso($row['created_at']),
        ];
    }

    private static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s.u', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
