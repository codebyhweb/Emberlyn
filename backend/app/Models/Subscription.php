<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Couple subscriptions.
 */
final class Subscription
{
    public const STATUS_TRIALING = 'trialing';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_SUSPENDED = 'suspended';

    public static function activeForCouple(int $coupleId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.*, p.code AS plan_code, p.name AS plan_name
             FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.couple_id = :couple_id AND s.status IN ("active", "trialing")
               AND s.expires_at >= CURDATE()
             ORDER BY s.expires_at DESC LIMIT 1'
        );
        $stmt->execute(['couple_id' => $coupleId]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM subscriptions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function create(int $coupleId, int $planId, string $status, string $startedAt, string $expiresAt, string $billingCycle = 'monthly', bool $autoRenew = true): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO subscriptions (uuid, couple_id, plan_id, status, started_at, expires_at, billing_cycle, auto_renew)
             VALUES (:uuid, :couple_id, :plan_id, :status, :started_at, :expires_at, :billing_cycle, :auto_renew)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'couple_id' => $coupleId,
            'plan_id' => $planId,
            'status' => $status,
            'started_at' => $startedAt,
            'expires_at' => $expiresAt,
            'billing_cycle' => $billingCycle === 'yearly' ? 'yearly' : 'monthly',
            'auto_renew' => $autoRenew ? 1 : 0,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function updateStatus(int $id, string $status): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET status = :status, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'status' => $status]);
    }

    public static function extendExpiry(int $id, string $expiresAt): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET expires_at = :expires_at, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'expires_at' => $expiresAt]);
    }

    /* ------------------------------------------------------------------ */
    /* Phase 14 — billing engine helpers                                   */
    /* ------------------------------------------------------------------ */

    public static function updateBillingCycle(int $id, string $cycle): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET billing_cycle = :cycle, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'cycle' => $cycle === 'yearly' ? 'yearly' : 'monthly']);
    }

    public static function setAutoRenew(int $id, bool $autoRenew): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET auto_renew = :auto_renew, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'auto_renew' => $autoRenew ? 1 : 0]);
    }

    public static function setTrialEnds(int $id, ?string $trialEndsAt): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET trial_ends_at = :trial_ends_at, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'trial_ends_at' => $trialEndsAt]);
    }

    public static function markCancelled(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET status = :status, cancelled_at = NOW(), auto_renew = 0, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'status' => self::STATUS_CANCELLED]);
    }

    public static function markPastDue(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE subscriptions SET status = :status, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'status' => 'past_due']);
    }

    public static function incrementPastDueRetries(int $id): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE subscriptions SET past_due_retries = past_due_retries + 1, updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = self::findById($id);
        return $row !== null ? (int) $row['past_due_retries'] : 0;
    }

    /**
     * Subscriptions that are due for renewal (auto-renew on, still active,
     * expiry in the past or today).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function renewalDue(int $limit = 100): array
    {
        $limit = max(1, min($limit, 1000));
        $stmt = Database::connection()->prepare(
            "SELECT s.*, p.code AS plan_code, p.name AS plan_name, p.monthly_price, p.yearly_price
             FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.auto_renew = 1 AND s.status IN ('active', 'trialing') AND s.expires_at <= CURDATE()
             ORDER BY s.expires_at ASC LIMIT :limit"
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll());
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?int $coupleId = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 's.status = :status';
            $bind['status'] = $status;
        }
        if ($coupleId !== null && $coupleId > 0) {
            $where[] = 's.couple_id = :couple';
            $bind['couple'] = $coupleId;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM subscriptions s WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT s.*, p.code AS plan_code, p.name AS plan_name,
                    a.name AS name_a, b.name AS name_b
             FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             LEFT JOIN pairs pa ON pa.id = s.couple_id
             LEFT JOIN users a ON a.id = pa.user_a_id
             LEFT JOIN users b ON b.id = pa.user_b_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY s.id DESC LIMIT :limit OFFSET :offset'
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

    public static function countByStatus(string $status): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM subscriptions WHERE status = :status');
        $stmt->execute(['status' => $status]);
        return (int) $stmt->fetchColumn();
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
            'couple_id' => (int) $row['couple_id'],
            'plan_id' => (int) $row['plan_id'],
            'plan_code' => $row['plan_code'] ?? null,
            'plan_name' => $row['plan_name'] ?? null,
            'name_a' => $row['name_a'] ?? null,
            'name_b' => $row['name_b'] ?? null,
            'status' => $row['status'],
            'billing_cycle' => $row['billing_cycle'] ?? 'monthly',
            'auto_renew' => isset($row['auto_renew']) ? (int) $row['auto_renew'] === 1 : true,
            'trial_ends_at' => $row['trial_ends_at'] ?? null,
            'cancelled_at' => $row['cancelled_at'] ?? null,
            'past_due_retries' => isset($row['past_due_retries']) ? (int) $row['past_due_retries'] : 0,
            'monthly_price' => isset($row['monthly_price']) ? (float) $row['monthly_price'] : 0,
            'yearly_price' => isset($row['yearly_price']) ? (float) $row['yearly_price'] : 0,
            'started_at' => $row['started_at'],
            'expires_at' => $row['expires_at'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
