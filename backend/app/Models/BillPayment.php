<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class BillPayment
{
    public static function create(int $billId, int $paidBy, float $amount, string $date): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO bill_payments (uuid, bill_id, amount, payment_date, paid_by)
             VALUES (:uuid, :bill_id, :amount, :payment_date, :paid_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'bill_id' => $billId,
            'amount' => $amount,
            'payment_date' => $date,
            'paid_by' => $paidBy,
        ]);
        return self::hydrate(self::findById((int) $db->lastInsertId()));
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, u.name AS paid_by_name FROM bill_payments p
             LEFT JOIN users u ON u.id = p.paid_by
             WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Payments for a bill, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forBill(int $billId, int $limit = 12): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.*, u.name AS paid_by_name FROM bill_payments p
             LEFT JOIN users u ON u.id = p.paid_by
             WHERE p.bill_id = :bill_id ORDER BY p.payment_date DESC, p.id DESC LIMIT :limit'
        );
        $stmt->bindValue('bill_id', $billId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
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
            'bill_id' => (int) $row['bill_id'],
            'amount' => (float) $row['amount'],
            'payment_date' => $row['payment_date'],
            'paid_by' => (int) $row['paid_by'],
            'paid_by_name' => $row['paid_by_name'] ?? null,
            'created_at' => Expense::toIso($row['created_at']),
        ];
    }
}
