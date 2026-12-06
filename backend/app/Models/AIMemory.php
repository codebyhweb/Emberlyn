<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — Long-term couple memory rows the AI can reference.
 * The "knows you" layer: anniversaries, preferences, routines, goals, facts.
 */
final class AIMemory
{
    public const TYPES = [
        'anniversary', 'preference', 'routine', 'goal', 'memory', 'finance', 'other',
    ];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO ai_memories (uuid, pair_id, memory_type, content, source_module, confidence, metadata)
             VALUES (:uuid, :pair_id, :memory_type, :content, :source_module, :confidence, :metadata)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'memory_type' => $data['memory_type'],
            'content' => $data['content'],
            'source_module' => $data['source_module'] ?? 'user',
            'confidence' => $data['confidence'] ?? 1.0,
            'metadata' => isset($data['metadata']) ? json_encode($data['metadata']) : null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM ai_memories WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM ai_memories WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM ai_memories WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Does a memory with the same pair + type + content already exist?
     * Used to avoid duplicate inserts from repeated AI summarization.
     */
    public static function exists(int $pairId, string $type, string $content): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM ai_memories WHERE pair_id = :pair_id AND memory_type = :type AND content = :content LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'type' => $type, 'content' => mb_substr($content, 0, 4000)]);
        return $stmt->fetch() !== false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, ?string $type = null, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $where = ['pair_id = :pair_id'];
        $bind = ['pair_id' => $pairId];
        if ($type !== null && $type !== 'all') {
            $where[] = 'memory_type = :type';
            $bind['type'] = $type;
        }
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_memories WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    /**
     * Simple lexical search over memory content. Swap for a vector search
     * (ai_embeddings + Qdrant/pgvector) when embeddings are enabled.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(int $pairId, string $query, int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $terms = preg_split('/\s+/', trim($query)) ?: [];
        $terms = array_filter($terms, static fn (string $t) => mb_strlen($t) >= 2);
        if ($terms === []) {
            return self::listForPair($pairId, null, $limit);
        }
        $clauses = [];
        $bind = ['pair_id' => $pairId];
        foreach (array_values($terms) as $i => $term) {
            $key = 'term' . $i;
            $clauses[] = 'content LIKE :' . $key;
            $bind[$key] = '%' . $term . '%';
        }
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_memories WHERE pair_id = :pair_id AND (' . implode(' OR ', $clauses) . ')
             ORDER BY created_at DESC LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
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
            'pair_id' => (int) $row['pair_id'],
            'memory_type' => $row['memory_type'],
            'content' => $row['content'],
            'source_module' => $row['source_module'],
            'confidence' => (float) $row['confidence'],
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
