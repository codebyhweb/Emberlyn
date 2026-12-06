<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Raw analytics event stream.
 */
final class AnalyticsEvent
{
    public static function record(string $eventName, string $category, ?int $userId = null, ?int $coupleId = null, ?array $metadata = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO analytics_events (uuid, user_id, couple_id, event_name, event_category, metadata_json)
             VALUES (:uuid, :user_id, :couple_id, :event_name, :event_category, :metadata_json)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'event_name' => $eventName,
            'event_category' => $category,
            'metadata_json' => $metadata !== null ? json_encode($metadata) : null,
        ]);
    }

    public static function countSince(string $eventName, string $since): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM analytics_events WHERE event_name = :name AND created_at >= :since'
        );
        $stmt->execute(['name' => $eventName, 'since' => $since]);
        return (int) $stmt->fetchColumn();
    }

    public static function countBetween(string $eventName, string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM analytics_events WHERE event_name = :name AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['name' => $eventName, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    public static function distinctUsersOn(string $date): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT user_id) FROM analytics_events
             WHERE user_id IS NOT NULL AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $date . ' 00:00:00', 'to' => $date . ' 23:59:59']);
        return (int) $stmt->fetchColumn();
    }

    public static function distinctCouplesOn(string $date): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT couple_id) FROM analytics_events
             WHERE couple_id IS NOT NULL AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $date . ' 00:00:00', 'to' => $date . ' 23:59:59']);
        return (int) $stmt->fetchColumn();
    }

    public static function distinctUsersBetween(string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT user_id) FROM analytics_events
             WHERE user_id IS NOT NULL AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        return (int) $stmt->fetchColumn();
    }

    public static function distinctCouplesBetween(string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT couple_id) FROM analytics_events
             WHERE couple_id IS NOT NULL AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Feature usage counts for a couple (for the in-app analytics dashboard).
     *
     * @return array<string, int>
     */
    public static function usageForCouple(int $coupleId, string $since): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT event_name, COUNT(*) AS total FROM analytics_events
             WHERE couple_id = :couple_id AND created_at >= :since
             GROUP BY event_name'
        );
        $stmt->execute(['couple_id' => $coupleId, 'since' => $since]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['event_name']] = (int) $row['total'];
        }
        return $out;
    }
}
