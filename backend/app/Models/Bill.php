<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class Bill
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO bills (uuid, pair_id, bill_name, amount, frequency, due_date, reminder_days, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :bill_name, :amount, :frequency, :due_date, :reminder_days, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'bill_name' => $data['bill_name'],
            'amount' => $data['amount'],
            'frequency' => $data['frequency'] ?? 'monthly',
            'due_date' => $data['due_date'],
            'reminder_days' => (int) ($data['reminder_days'] ?? 3),
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM bills WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM bills WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['bill_name', 'amount', 'frequency', 'due_date', 'reminder_days'];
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
                'UPDATE bills SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM bills WHERE pair_id = :pair_id ORDER BY due_date ASC');
        $stmt->execute(['pair_id' => $pairId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $payments
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, array $payments = []): array
    {
        $lastPayment = $payments[0] ?? null;
        $paid = $lastPayment !== null;
        $overdue = !$paid && $row['due_date'] < date('Y-m-d');
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'bill_name' => $row['bill_name'],
            'amount' => (float) $row['amount'],
            'frequency' => $row['frequency'],
            'due_date' => $row['due_date'],
            'reminder_days' => (int) $row['reminder_days'],
            'status' => $paid ? 'paid' : ($overdue ? 'overdue' : 'due'),
            'last_payment' => $lastPayment,
            'payments' => $payments,
            'created_by' => (int) $row['created_by'],
            'created_at' => Expense::toIso($row['created_at']),
            'updated_at' => Expense::toIso($row['updated_at']),
        ];
    }
}
