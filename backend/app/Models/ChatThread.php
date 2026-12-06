<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * One chat thread per pair. Created lazily on first message.
 */
final class ChatThread
{
    public static function ensureForPair(int $pairId): array
    {
        $existing = self::findByPairId($pairId);
        if ($existing !== null) {
            return $existing;
        }
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $threadUuid = uuid();
        $stmt = $db->prepare(
            'INSERT INTO chat_threads (uuid, pair_id, created_at, updated_at)
             VALUES (:uuid, :pair_id, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => $threadUuid,
            'pair_id' => $pairId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findByPairId(int $pairId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM chat_threads WHERE pair_id = :pair_id LIMIT 1');
        $stmt->execute(['pair_id' => $pairId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM chat_threads WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function touchLastMessage(int $threadId, int $messageId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE chat_threads
             SET last_message_id = :message_id, last_message_at = NOW(), updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute(['message_id' => $messageId, 'id' => $threadId]);
    }

    /**
     * Public-facing shape with ISO-8601 timestamps.
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'last_message_id' => $row['last_message_id'] !== null ? (int) $row['last_message_id'] : null,
            'last_message_at' => self::toIso($row['last_message_at']),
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
