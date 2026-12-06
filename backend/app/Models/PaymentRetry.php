<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Payment retry queue (dunning).
 */
final class PaymentRetry
{
    public static function enqueue(int $subscriptionId, int $attemptNumber, string $scheduledAt): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO payment_retries (uuid, subscription_id, attempt_number, scheduled_at, status)
             VALUES (:uuid, :subscription_id, :attempt_number, :scheduled_at, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'subscription_id' => $subscriptionId,
            'attempt_number' => $attemptNumber,
            'scheduled_at' => $scheduledAt,
            'status' => 'pending',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payment_retries WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Pending retries due now.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function dueNow(int $limit = 100): array
    {
        $limit = max(1, min($limit, 1000));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM payment_retries WHERE status = :status AND scheduled_at <= NOW() ORDER BY scheduled_at ASC LIMIT :limit'
        );
        $stmt->bindValue('status', 'pending', \PDO::PARAM_STR);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function mark(int $id, string $status, ?string $error = null): void
    {
        Database::connection()->prepare(
            'UPDATE payment_retries SET status = :status, error = :error WHERE id = :id'
        )->execute(['id' => $id, 'status' => $status, 'error' => $error]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forSubscription(int $subscriptionId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM payment_retries WHERE subscription_id = :subscription_id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue('subscription_id', $subscriptionId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
