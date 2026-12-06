<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — Relationship intelligence insights (auto + AI generated).
 */
final class AIInsight
{
    public const TYPES = [
        'emotion', 'communication', 'memory', 'planner', 'finance', 'general',
    ];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO ai_insights (uuid, pair_id, insight_type, content, confidence_score, source)
             VALUES (:uuid, :pair_id, :insight_type, :content, :confidence_score, :source)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'insight_type' => $data['insight_type'],
            'content' => $data['content'],
            'confidence_score' => $data['confidence_score'] ?? 0.8,
            'source' => $data['source'] ?? 'auto',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM ai_insights WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, int $limit = 20, ?string $type = null): array
    {
        $limit = max(1, min($limit, 100));
        $where = ['pair_id = :pair_id'];
        $bind = ['pair_id' => $pairId];
        if ($type !== null && $type !== 'all') {
            $where[] = 'insight_type = :type';
            $bind['type'] = $type;
        }
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_insights WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT :limit'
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
            'insight_type' => $row['insight_type'],
            'content' => $row['content'],
            'confidence_score' => (float) $row['confidence_score'],
            'source' => $row['source'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
