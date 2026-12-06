<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Couple-level gamification counters (tasks completed, XP, level, …).
 */
final class CoupleStat
{
    public static function findOrCreate(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO couple_stats (pair_id) VALUES (:pair_id)
             ON DUPLICATE KEY UPDATE pair_id = pair_id'
        );
        $stmt->execute(['pair_id' => $pairId]);
        return self::findByPair($pairId);
    }

    public static function findByPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM couple_stats WHERE pair_id = :pair_id LIMIT 1');
        $stmt->execute(['pair_id' => $pairId]);
        $row = $stmt->fetch();
        return $row === false ? ['pair_id' => $pairId, 'tasks_completed' => 0, 'goals_achieved' => 0, 'events_created' => 0, 'bucket_completed' => 0, 'habits_logged' => 0, 'xp' => 0, 'level' => 1] : $row;
    }

    public static function increment(int $pairId, string $field, int $amount = 1): void
    {
        self::findOrCreate($pairId);
        $field = preg_replace('/[^a-z_]/', '', $field) ?? 'xp';
        $stmt = Database::connection()->prepare(
            "UPDATE couple_stats SET {$field} = {$field} + :amount, updated_at = NOW() WHERE pair_id = :pair_id"
        );
        $stmt->execute(['amount' => $amount, 'pair_id' => $pairId]);
    }

    /**
     * Award XP and recompute the couple level (level = 1 + floor(xp / base)).
     */
    public static function addXp(int $pairId, int $amount): void
    {
        self::findOrCreate($pairId);
        $base = max(1, (int) config('planner.levels.base_xp', 250));
        $stmt = Database::connection()->prepare(
            'UPDATE couple_stats SET xp = xp + :amount, level = 1 + FLOOR((xp + :amount_2) / :base), updated_at = NOW() WHERE pair_id = :pair_id'
        );
        $stmt->execute(['amount' => $amount, 'amount_2' => $amount, 'base' => $base, 'pair_id' => $pairId]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'pair_id' => (int) $row['pair_id'],
            'tasks_completed' => (int) $row['tasks_completed'],
            'goals_achieved' => (int) $row['goals_achieved'],
            'events_created' => (int) $row['events_created'],
            'bucket_completed' => (int) $row['bucket_completed'],
            'habits_logged' => (int) $row['habits_logged'],
            'budgets_created' => (int) ($row['budgets_created'] ?? 0),
            'savings_achieved' => (int) ($row['savings_achieved'] ?? 0),
            'bills_paid' => (int) ($row['bills_paid'] ?? 0),
            'ai_interactions' => (int) ($row['ai_interactions'] ?? 0),
            'vault_items_created' => (int) ($row['vault_items_created'] ?? 0),
            'xp' => (int) $row['xp'],
            'level' => (int) $row['level'],
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
