<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — Individual AI chat messages inside a conversation.
 */
final class AIMessage
{
    public const ROLE_SYSTEM = 'system';
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO ai_messages (uuid, conversation_id, role, content, token_count, model_used, latency_ms, meta)
             VALUES (:uuid, :conversation_id, :role, :content, :token_count, :model_used, :latency_ms, :meta)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'conversation_id' => $data['conversation_id'],
            'role' => $data['role'],
            'content' => $data['content'],
            'token_count' => (int) ($data['token_count'] ?? 0),
            'model_used' => $data['model_used'] ?? null,
            'latency_ms' => $data['latency_ms'] ?? null,
            'meta' => isset($data['meta']) ? json_encode($data['meta']) : null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM ai_messages WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Paginated history for a conversation (oldest first by default).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForConversation(int $conversationId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_messages
             WHERE conversation_id = :conversation_id
             ORDER BY id ASC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue('conversation_id', $conversationId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    /**
     * The last N user/assistant messages (excludes stored system prompts)
     * used to build the LLM context window.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentForConversation(int $conversationId, int $max = 12): array
    {
        $max = max(1, min($max, 50));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM (
                SELECT * FROM ai_messages
                WHERE conversation_id = :conversation_id AND role IN ("user", "assistant")
                ORDER BY id DESC LIMIT :max
             ) t ORDER BY id ASC'
        );
        $stmt->bindValue('conversation_id', $conversationId, \PDO::PARAM_INT);
        $stmt->bindValue('max', $max, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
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
            'conversation_id' => (int) $row['conversation_id'],
            'role' => $row['role'],
            'content' => $row['content'],
            'token_count' => (int) $row['token_count'],
            'model_used' => $row['model_used'],
            'latency_ms' => $row['latency_ms'] !== null ? (int) $row['latency_ms'] : null,
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
