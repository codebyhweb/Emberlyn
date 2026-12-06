<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class Budget
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO budgets (uuid, pair_id, title, category, budget_amount, spent_amount, period, start_date, end_date, status, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :category, :budget_amount, :spent_amount, :period, :start_date, :end_date, :status, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'category' => $data['category'] ?? null,
            'budget_amount' => $data['budget_amount'],
            'spent_amount' => 0,
            'period' => $data['period'] ?? 'monthly',
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'status' => 'active',
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM budgets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM budgets WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'category', 'budget_amount', 'period', 'start_date', 'end_date', 'status'];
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
                'UPDATE budgets SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, string $status = 'active'): array
    {
        $sql = 'SELECT * FROM budgets WHERE pair_id = :pair_id';
        $bind = ['pair_id' => $pairId];
        if ($status !== 'all') {
            $sql .= ' AND status = :status';
            $bind['status'] = $status;
        }
        $sql .= ' ORDER BY start_date DESC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * Total spent against a budget within its period (category-filtered).
     */
    public static function spentForBudget(int $pairId, ?string $category, string $from, ?string $to): float
    {
        $sql = 'SELECT COALESCE(SUM(amount), 0) FROM expenses
                WHERE pair_id = :pair_id AND expense_date >= :from';
        $bind = ['pair_id' => $pairId, 'from' => $from];
        if ($category !== null && $category !== '') {
            $sql .= ' AND category = :category';
            $bind['category'] = $category;
        }
        if ($to !== null && $to !== '') {
            $sql .= ' AND expense_date <= :to';
            $bind['to'] = $to;
        }
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($bind);
        return (float) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, float $spent): array
    {
        $budget = (float) $row['budget_amount'];
        $percent = $budget > 0 ? (int) round($spent / $budget * 100) : 0;
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'category' => $row['category'],
            'budget_amount' => $budget,
            'spent_amount' => $spent,
            'period' => $row['period'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'status' => $row['status'],
            'percent_used' => $percent,
            'created_by' => (int) $row['created_by'],
            'created_at' => Expense::toIso($row['created_at']),
            'updated_at' => Expense::toIso($row['updated_at']),
        ];
    }
}
