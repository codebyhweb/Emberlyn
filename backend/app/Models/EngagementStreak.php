<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Engagement streaks (chat/mood/memory/task/engagement).
 */
final class EngagementStreak
{
    public const TYPES = ['chat', 'mood', 'memory', 'task', 'engagement'];

    public static function findByPairAndType(int $pairId, string $type): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM engagement_streaks WHERE couple_id = :pair_id AND streak_type = :type LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'type' => $type]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function upsert(int $pairId, string $type, int $current, int $longest, ?string $lastActivity): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO engagement_streaks (couple_id, streak_type, current_streak, longest_streak, last_activity_date)
             VALUES (:pair_id, :type, :current, :longest, :last_activity)
             ON DUPLICATE KEY UPDATE
                current_streak = VALUES(current_streak),
                longest_streak = VALUES(longest_streak),
                last_activity_date = VALUES(last_activity_date)'
        );
        $stmt->execute([
            'pair_id' => $pairId,
            'type' => $type,
            'current' => $current,
            'longest' => $longest,
            'last_activity' => $lastActivity,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM engagement_streaks WHERE couple_id = :pair_id'
        );
        $stmt->execute(['pair_id' => $pairId]);
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[] = self::hydrate($row);
        }
        // Ensure all five types are present (zeroed when missing).
        foreach (self::TYPES as $type) {
            if (!in_array($type, array_column($out, 'streak_type'), true)) {
                $out[] = [
                    'couple_id' => $pairId,
                    'streak_type' => $type,
                    'current_streak' => 0,
                    'longest_streak' => 0,
                    'last_activity_date' => null,
                    'last_milestone' => 0,
                ];
            }
        }
        usort($out, static fn (array $a, array $b) => strcmp($a['streak_type'], $b['streak_type']));
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'couple_id' => (int) $row['couple_id'],
            'streak_type' => $row['streak_type'],
            'current_streak' => (int) $row['current_streak'],
            'longest_streak' => (int) $row['longest_streak'],
            'last_activity_date' => $row['last_activity_date'],
            'last_milestone' => (int) ($row['last_milestone'] ?? 0),
        ];
    }
}
