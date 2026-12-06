<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class SavingsContribution
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forGoal(int $goalId, int $limit = 100): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, u.name AS user_name FROM savings_contributions c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.goal_id = :goal_id ORDER BY c.contribution_date DESC, c.id DESC LIMIT :limit'
        );
        $stmt->bindValue('goal_id', $goalId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * Total contributed to a pair's goals within a date window.
     */
    public static function sumForPairBetween(int $pairId, string $from, string $to): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(c.amount), 0)
             FROM savings_contributions c
             JOIN savings_goals g ON g.id = c.goal_id
             WHERE g.pair_id = :pair_id AND c.contribution_date BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        return (float) $stmt->fetchColumn();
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
            'user_id' => (int) $row['user_id'],
            'user_name' => $row['user_name'] ?? null,
            'amount' => (float) $row['amount'],
            'contribution_date' => $row['contribution_date'],
            'note' => $row['note'],
            'created_at' => Expense::toIso($row['created_at']),
        ];
    }
}
