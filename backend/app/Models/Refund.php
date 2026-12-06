<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Refunds (full/partial with approval workflow).
 */
final class Refund
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_REJECTED = 'rejected';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO refunds (uuid, payment_id, subscription_id, amount, currency, reason, reason_code, status, requested_by)
             VALUES (:uuid, :payment_id, :subscription_id, :amount, :currency, :reason, :reason_code, :status, :requested_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'payment_id' => $data['payment_id'],
            'subscription_id' => $data['subscription_id'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'USD',
            'reason' => $data['reason'] ?? 'Admin refund',
            'reason_code' => $data['reason_code'] ?? 'customer_request',
            'status' => $data['status'] ?? self::STATUS_PENDING,
            'requested_by' => $data['requested_by'] ?? null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM refunds WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function approve(int $id, int $adminId): void
    {
        Database::connection()->prepare(
            "UPDATE refunds SET status = :status, approved_by = :admin, processed_at = NOW() WHERE id = :id"
        )->execute(['id' => $id, 'admin' => $adminId, 'status' => self::STATUS_APPROVED]);
    }

    public static function process(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE refunds SET status = :status, processed_at = NOW() WHERE id = :id"
        )->execute(['id' => $id, 'status' => self::STATUS_PROCESSED]);
    }

    public static function reject(int $id, int $adminId): void
    {
        Database::connection()->prepare(
            "UPDATE refunds SET status = :status, approved_by = :admin WHERE id = :id"
        )->execute(['id' => $id, 'admin' => $adminId, 'status' => self::STATUS_REJECTED]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'r.status = :status';
            $bind['status'] = $status;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM refunds r WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT r.*, p.transaction_reference, p.provider, a.email AS requested_by_email
             FROM refunds r
             JOIN payments p ON p.id = r.payment_id
             LEFT JOIN admin_users a ON a.id = r.requested_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.id DESC LIMIT :limit OFFSET :offset'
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
            'payment_id' => (int) $row['payment_id'],
            'subscription_id' => $row['subscription_id'] !== null ? (int) $row['subscription_id'] : null,
            'amount' => (float) $row['amount'],
            'currency' => $row['currency'],
            'reason' => $row['reason'],
            'reason_code' => $row['reason_code'],
            'status' => $row['status'],
            'requested_by' => $row['requested_by'] !== null ? (int) $row['requested_by'] : null,
            'requested_by_email' => $row['requested_by_email'] ?? null,
            'approved_by' => $row['approved_by'] !== null ? (int) $row['approved_by'] : null,
            'processed_at' => $row['processed_at'],
            'transaction_reference' => $row['transaction_reference'] ?? null,
            'provider' => $row['provider'] ?? null,
            'created_at' => $row['created_at'],
        ];
    }
}
