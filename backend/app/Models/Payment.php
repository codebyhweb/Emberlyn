<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Payments ledger (provider-agnostic).
 */
final class Payment
{
    public static function create(int $subscriptionId, float $amount, string $currency, string $provider, string $reference, string $status = 'pending'): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO payments (uuid, subscription_id, amount, currency, provider, transaction_reference, status)
             VALUES (:uuid, :subscription_id, :amount, :currency, :provider, :transaction_reference, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'subscription_id' => $subscriptionId,
            'amount' => $amount,
            'currency' => $currency,
            'provider' => $provider,
            'transaction_reference' => $reference,
            'status' => $status,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findByReference(string $reference): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payments WHERE transaction_reference = :ref LIMIT 1');
        $stmt->execute(['ref' => $reference]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function markCompleted(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE payments SET status = 'completed' WHERE id = :id"
        )->execute(['id' => $id]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForCouple(int $coupleId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT p.* FROM payments p
             JOIN subscriptions s ON s.id = p.subscription_id
             WHERE s.couple_id = :couple_id
             ORDER BY p.id DESC LIMIT :limit'
        );
        $stmt->bindValue('couple_id', $coupleId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll());
    }

    public static function sumCompletedSince(string $since): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed' AND created_at >= :since"
        );
        $stmt->execute(['since' => $since]);
        return (float) $stmt->fetchColumn();
    }

    /* ------------------------------------------------------------------ */
    /* Phase 14 — admin list                                               */
    /* ------------------------------------------------------------------ */

    public static function markRefunded(int $id): void
    {
        Database::connection()->prepare("UPDATE payments SET status = 'refunded' WHERE id = :id")->execute(['id' => $id]);
    }

    public static function markFailed(int $id): void
    {
        Database::connection()->prepare("UPDATE payments SET status = 'failed' WHERE id = :id")->execute(['id' => $id]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $provider = null, ?int $subscriptionId = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'p.status = :status';
            $bind['status'] = $status;
        }
        if ($provider !== null && $provider !== '') {
            $where[] = 'p.provider = :provider';
            $bind['provider'] = $provider;
        }
        if ($subscriptionId !== null && $subscriptionId > 0) {
            $where[] = 'p.subscription_id = :subscription';
            $bind['subscription'] = $subscriptionId;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM payments p WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT p.*, s.couple_id FROM payments p
             JOIN subscriptions s ON s.id = p.subscription_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.id DESC LIMIT :limit OFFSET :offset'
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
            'amount' => (float) $row['amount'],
            'currency' => $row['currency'],
            'provider' => $row['provider'],
            'transaction_reference' => $row['transaction_reference'],
            'status' => $row['status'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
