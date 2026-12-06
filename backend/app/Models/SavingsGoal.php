<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class SavingsGoal
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO savings_goals (uuid, pair_id, goal_name, description, target_amount, current_amount, target_date, status, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :goal_name, :description, :target_amount, :current_amount, :target_date, :status, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'goal_name' => $data['goal_name'],
            'description' => $data['description'] ?? null,
            'target_amount' => $data['target_amount'],
            'current_amount' => $data['current_amount'] ?? 0,
            'target_date' => $data['target_date'] ?? null,
            'status' => 'active',
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM savings_goals WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM savings_goals WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Record a contribution and advance the goal's current amount.
     *
     * @return array{goal: ?array, newly_achieved: bool}
     */
    public static function contribute(int $goalId, int $userId, float $amount, string $date, ?string $note): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO savings_contributions (uuid, goal_id, user_id, amount, contribution_date, note)
             VALUES (:uuid, :goal_id, :user_id, :amount, :contribution_date, :note)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'goal_id' => $goalId,
            'user_id' => $userId,
            'amount' => $amount,
            'contribution_date' => $date,
            'note' => $note,
        ]);
        $db->prepare(
            'UPDATE savings_goals SET current_amount = current_amount + :amount, updated_at = NOW() WHERE id = :id'
        )->execute(['amount' => $amount, 'id' => $goalId]);

        $goal = self::findById($goalId);
        if ($goal === null) {
            return ['goal' => null, 'newly_achieved' => false];
        }
        $newlyAchieved = false;
        if ($goal['status'] === 'active' && (float) $goal['current_amount'] >= (float) $goal['target_amount']) {
            $db->prepare('UPDATE savings_goals SET status = :status, updated_at = NOW() WHERE id = :id')
                ->execute(['status' => 'achieved', 'id' => $goalId]);
            $newlyAchieved = true;
        }
        return ['goal' => self::findById($goalId), 'newly_achieved' => $newlyAchieved];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, string $status = 'all'): array
    {
        $sql = 'SELECT * FROM savings_goals WHERE pair_id = :pair_id';
        $bind = ['pair_id' => $pairId];
        if ($status !== 'all') {
            $sql .= ' AND status = :status';
            $bind['status'] = $status;
        }
        $sql .= ' ORDER BY FIELD(status, \'active\', \'achieved\', \'archived\'), target_date IS NULL, target_date ASC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $contribSummary
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, array $contribSummary = []): array
    {
        $target = (float) $row['target_amount'];
        $current = (float) $row['current_amount'];
        $progress = $target > 0 ? min(100, (int) round($current / $target * 100)) : 0;
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'goal_name' => $row['goal_name'],
            'description' => $row['description'],
            'target_amount' => $target,
            'current_amount' => $current,
            'target_date' => $row['target_date'],
            'status' => $row['status'],
            'progress_percent' => $progress,
            'contributions' => $contribSummary,
            'created_by' => (int) $row['created_by'],
            'created_at' => Expense::toIso($row['created_at']),
            'updated_at' => Expense::toIso($row['updated_at']),
        ];
    }
}
