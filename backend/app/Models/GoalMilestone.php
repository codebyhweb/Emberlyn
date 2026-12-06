<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class GoalMilestone
{
    public static function replaceForGoal(int $goalId, array $milestones): void
    {
        $db = Database::connection();
        $db->prepare('DELETE FROM goal_milestones WHERE goal_id = :goal_id')->execute(['goal_id' => $goalId]);

        if ($milestones === []) {
            return;
        }
        $stmt = $db->prepare(
            'INSERT INTO goal_milestones (uuid, goal_id, title, target_value, sort_order)
             VALUES (:uuid, :goal_id, :title, :target_value, :sort_order)'
        );
        foreach ($milestones as $i => $milestone) {
            $stmt->execute([
                'uuid' => uuid(),
                'goal_id' => $goalId,
                'title' => (string) ($milestone['title'] ?? ''),
                'target_value' => isset($milestone['target_value']) && $milestone['target_value'] !== '' ? (float) $milestone['target_value'] : null,
                'sort_order' => (int) ($milestone['sort_order'] ?? $i),
            ]);
        }
    }

    /**
     * Auto-complete value-based milestones up to the current progress.
     */
    public static function autoComplete(int $goalId, float $currentValue): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE goal_milestones
             SET completed = 1, completed_at = NOW()
             WHERE goal_id = :goal_id AND completed = 0 AND target_value IS NOT NULL AND target_value <= :current_value'
        );
        $stmt->execute(['goal_id' => $goalId, 'current_value' => $currentValue]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forGoal(int $goalId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM goal_milestones WHERE goal_id = :goal_id ORDER BY sort_order, id'
        );
        $stmt->execute(['goal_id' => $goalId]);
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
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
            'goal_id' => (int) $row['goal_id'],
            'title' => $row['title'],
            'target_value' => $row['target_value'] !== null ? (float) $row['target_value'] : null,
            'completed' => (int) $row['completed'] === 1,
            'completed_at' => Goal::toIso($row['completed_at']),
            'sort_order' => (int) $row['sort_order'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
