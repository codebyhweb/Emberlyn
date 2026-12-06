<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class Goal
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ACHIEVED = 'achieved';
    public const STATUS_ARCHIVED = 'archived';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO goals (uuid, pair_id, title, description, category, target_value, current_value, target_date, status, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :description, :category, :target_value, :current_value, :target_date, :status, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'target_value' => $data['target_value'] ?? null,
            'current_value' => $data['current_value'] ?? 0,
            'target_date' => $data['target_date'] ?? null,
            'status' => self::STATUS_ACTIVE,
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM goals WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM goals WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'category', 'target_value', 'current_value', 'target_date', 'status'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets !== []) {
            Database::connection()->prepare(
                'UPDATE goals SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    /**
     * Advance current value; auto-complete milestones and the goal when reached.
     *
     * @return array{goal: ?array, newly_achieved: bool}
     */
    public static function advance(int $id, float $currentValue): array
    {
        $stmt = Database::connection()->prepare(
            'UPDATE goals SET current_value = :current_value, updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['current_value' => $currentValue, 'id' => $id]);

        $goal = self::findById($id);
        if ($goal === null) {
            return ['goal' => null, 'newly_achieved' => false];
        }

        GoalMilestone::autoComplete((int) $goal['id'], (float) $goal['current_value']);

        $newlyAchieved = false;
        if ($goal['status'] === self::STATUS_ACTIVE && $goal['target_value'] !== null && (float) $goal['target_value'] > 0
            && (float) $goal['current_value'] >= (float) $goal['target_value']) {
            $stmt2 = Database::connection()->prepare(
                'UPDATE goals SET status = :status, updated_at = NOW() WHERE id = :id'
            );
            $stmt2->execute(['status' => self::STATUS_ACHIEVED, 'id' => $id]);
            $newlyAchieved = true;
        }

        return ['goal' => self::findById($id), 'newly_achieved' => $newlyAchieved];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM goals WHERE pair_id = :pair_id';
        $bind = ['pair_id' => $pairId];
        if ($status !== null && $status !== 'all') {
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
     * @param array<int, array<string, mixed>> $milestones
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, array $milestones = []): array
    {
        $target = $row['target_value'] !== null ? (float) $row['target_value'] : null;
        $current = (float) $row['current_value'];
        $progress = $target !== null && $target > 0 ? min(100, (int) round($current / $target * 100)) : 0;

        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'category' => $row['category'],
            'target_value' => $target,
            'current_value' => $current,
            'target_date' => $row['target_date'],
            'status' => $row['status'],
            'progress_percent' => $progress,
            'milestones' => $milestones,
            'created_by' => (int) $row['created_by'],
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
        ];
    }

    public static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
