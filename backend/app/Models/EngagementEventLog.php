<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Event bus log (audit + analytics input).
 */
final class EngagementEventLog
{
    public static function record(string $eventType, ?int $userId, ?int $coupleId, ?array $metadata = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO engagement_events_log (uuid, event_type, user_id, couple_id, metadata)
             VALUES (:uuid, :event_type, :user_id, :couple_id, :metadata)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'event_type' => $eventType,
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'metadata' => $metadata !== null ? json_encode($metadata) : null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForCouple(int $coupleId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM engagement_events_log WHERE couple_id = :couple_id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue('couple_id', $coupleId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            $metadata = json_decode((string) ($r['metadata'] ?? 'null'), true);
            return [
                'id' => (int) $r['id'],
                'event_type' => $r['event_type'],
                'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
                'metadata' => is_array($metadata) ? $metadata : null,
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }

    public static function countForCoupleSince(int $coupleId, string $since): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM engagement_events_log WHERE couple_id = :couple_id AND created_at >= :since'
        );
        $stmt->execute(['couple_id' => $coupleId, 'since' => $since]);
        return (int) $stmt->fetchColumn();
    }
}
