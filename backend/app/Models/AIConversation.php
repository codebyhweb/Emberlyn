<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — AI conversation thread (one per assistant chat).
 */
final class AIConversation
{
    public static function create(int $pairId, string $title, string $assistant = 'general', ?string $modelUsed = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO ai_conversations (uuid, pair_id, title, assistant, model_used)
             VALUES (:uuid, :pair_id, :title, :assistant, :model_used)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $pairId,
            'title' => $title,
            'assistant' => $assistant,
            'model_used' => $modelUsed,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM ai_conversations WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM ai_conversations WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Recent conversations for a pair, newest first, with message count + last snippet.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id AND m.role = "user") AS user_messages,
                    (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id) AS total_messages,
                    (SELECT content FROM ai_messages m WHERE m.conversation_id = c.id AND m.role = "assistant"
                      ORDER BY m.id DESC LIMIT 1) AS last_reply
             FROM ai_conversations c
             WHERE c.pair_id = :pair_id
             ORDER BY c.updated_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue('pair_id', $pairId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function updateModel(int $id, string $modelUsed): void
    {
        Database::connection()->prepare(
            'UPDATE ai_conversations SET model_used = :model_used WHERE id = :id'
        )->execute(['model_used' => $modelUsed, 'id' => $id]);
    }

    public static function touch(int $id): void
    {
        Database::connection()->prepare('UPDATE ai_conversations SET updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM ai_conversations WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'assistant' => $row['assistant'],
            'model_used' => $row['model_used'],
            'user_messages' => (int) ($row['user_messages'] ?? 0),
            'total_messages' => (int) ($row['total_messages'] ?? 0),
            'last_reply' => $row['last_reply'] ?? null,
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
