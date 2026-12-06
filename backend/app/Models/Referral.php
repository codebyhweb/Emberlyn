<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Referral growth loop with fraud guards.
 */
final class Referral
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_REWARDED = 'rewarded';
    public const STATUS_REJECTED = 'rejected';

    public static function create(int $referrerUserId, int $referredUserId, string $rewardType, int $rewardDays): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO referrals (uuid, referrer_user_id, referred_user_id, reward_type, reward_days, status)
             VALUES (:uuid, :referrer_user_id, :referred_user_id, :reward_type, :reward_days, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'referrer_user_id' => $referrerUserId,
            'referred_user_id' => $referredUserId,
            'reward_type' => $rewardType,
            'reward_days' => $rewardDays,
            'status' => self::STATUS_PENDING,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM referrals WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findByReferredUser(int $referredUserId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM referrals WHERE referred_user_id = :id LIMIT 1');
        $stmt->execute(['id' => $referredUserId]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function countPendingForReferrer(int $referrerUserId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM referrals WHERE referrer_user_id = :id AND status = "pending"'
        );
        $stmt->execute(['id' => $referrerUserId]);
        return (int) $stmt->fetchColumn();
    }

    public static function markRewarded(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE referrals SET status = 'rewarded', rewarded_at = NOW() WHERE id = :id"
        )->execute(['id' => $id]);
    }

    public static function markRejected(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE referrals SET status = 'rejected' WHERE id = :id"
        )->execute(['id' => $id]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForReferrer(int $referrerUserId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        $stmt = Database::connection()->prepare(
            'SELECT r.*, u.name AS referred_name FROM referrals r
             JOIN users u ON u.id = r.referred_user_id
             WHERE r.referrer_user_id = :id
             ORDER BY r.id DESC LIMIT :limit'
        );
        $stmt->bindValue('id', $referrerUserId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'referred_user_id' => (int) $r['referred_user_id'],
                'referred_name' => $r['referred_name'],
                'reward_type' => $r['reward_type'],
                'reward_days' => (int) $r['reward_days'],
                'status' => $r['status'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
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
            'referrer_user_id' => (int) $row['referrer_user_id'],
            'referred_user_id' => (int) $row['referred_user_id'],
            'reward_type' => $row['reward_type'],
            'reward_days' => (int) $row['reward_days'],
            'status' => $row['status'],
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
