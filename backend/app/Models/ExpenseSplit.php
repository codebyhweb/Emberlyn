<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class ExpenseSplit
{
    /**
     * Splits for a single expense, with member names.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forExpense(int $expenseId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.*, u.name AS user_name FROM expense_splits s
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.expense_id = :expense_id ORDER BY s.id'
        );
        $stmt->execute(['expense_id' => $expenseId]);
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * Splits grouped by expense_id.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function forExpenses(array $expenseIds): array
    {
        if ($expenseIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($expenseIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT s.*, u.name AS user_name FROM expense_splits s
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.expense_id IN (' . $in . ') ORDER BY s.expense_id, s.id'
        );
        $stmt->execute($expenseIds);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['expense_id']][] = self::hydrate($row);
        }
        return $grouped;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'expense_id' => (int) $row['expense_id'],
            'user_id' => (int) $row['user_id'],
            'user_name' => $row['user_name'] ?? null,
            'percentage' => $row['percentage'] !== null ? (float) $row['percentage'] : null,
            'amount' => $row['amount'] !== null ? (float) $row['amount'] : null,
        ];
    }
}
