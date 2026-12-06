<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Invoices (per billing cycle).
 */
final class Invoice
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO invoices (uuid, subscription_id, invoice_number, plan_code, amount, currency,
                                   tax_amount, tax_rate, status, period_start, period_end, pdf_path, created_by)
             VALUES (:uuid, :subscription_id, :number, :plan, :amount, :currency,
                     :tax_amount, :tax_rate, :status, :period_start, :period_end, :pdf_path, :created_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'subscription_id' => $data['subscription_id'],
            'number' => $data['invoice_number'],
            'plan' => $data['plan_code'] ?? '',
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'USD',
            'tax_amount' => $data['tax_amount'] ?? 0,
            'tax_rate' => $data['tax_rate'] ?? 0,
            'status' => $data['status'] ?? 'issued',
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'pdf_path' => $data['pdf_path'] ?? null,
            'created_by' => $data['created_by'] ?? null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, s.couple_id, s.billing_cycle, a.name AS name_a, b.name AS name_b
             FROM invoices i
             JOIN subscriptions s ON s.id = i.subscription_id
             LEFT JOIN pairs pa ON pa.id = s.couple_id
             LEFT JOIN users a ON a.id = pa.user_a_id
             LEFT JOIN users b ON b.id = pa.user_b_id
             WHERE i.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findByNumber(string $number): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM invoices WHERE invoice_number = :number LIMIT 1');
        $stmt->execute(['number' => $number]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function markPaid(int $id): void
    {
        Database::connection()->prepare("UPDATE invoices SET status = 'paid' WHERE id = :id")->execute(['id' => $id]);
    }

    public static function setPdfPath(int $id, string $path): void
    {
        Database::connection()->prepare('UPDATE invoices SET pdf_path = :path WHERE id = :id')->execute(['id' => $id, 'path' => $path]);
    }

    public static function nextNumber(string $prefix): string
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM invoices WHERE invoice_number LIKE :prefix"
        );
        $stmt->execute(['prefix' => $prefix . '%']);
        return $prefix . '-' . str_pad((string) ((int) $stmt->fetchColumn() + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'i.status = :status';
            $bind['status'] = $status;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM invoices i WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT i.*, s.couple_id FROM invoices i
             JOIN subscriptions s ON s.id = i.subscription_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY i.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll()),
            'total' => (int) $count->fetchColumn(),
        ];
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
            'subscription_id' => (int) $row['subscription_id'],
            'invoice_number' => $row['invoice_number'],
            'plan_code' => $row['plan_code'],
            'amount' => (float) $row['amount'],
            'currency' => $row['currency'],
            'tax_amount' => (float) $row['tax_amount'],
            'tax_rate' => (float) $row['tax_rate'],
            'status' => $row['status'],
            'period_start' => $row['period_start'],
            'period_end' => $row['period_end'],
            'pdf_path' => $row['pdf_path'],
            'couple_id' => isset($row['couple_id']) ? (int) $row['couple_id'] : null,
            'billing_cycle' => $row['billing_cycle'] ?? null,
            'name_a' => $row['name_a'] ?? null,
            'name_b' => $row['name_b'] ?? null,
            'created_by' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'created_at' => $row['created_at'],
        ];
    }
}
