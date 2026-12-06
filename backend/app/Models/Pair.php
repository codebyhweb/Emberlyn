<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * One-to-one relationship binding between two users.
 */
final class Pair
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ENDED = 'ended';

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM pairs WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $pair = $stmt->fetch();
        return $pair === false ? null : $pair;
    }

    /**
     * The currently active pair for a user, or null when unpaired.
     */
    public static function activeForUser(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM pairs
             WHERE (user_a_id = :id_a OR user_b_id = :id_b) AND status = :status
             LIMIT 1'
        );
        $stmt->execute(['id_a' => $userId, 'id_b' => $userId, 'status' => self::STATUS_ACCEPTED]);
        $pair = $stmt->fetch();
        return $pair === false ? null : $pair;
    }

    public static function hasActivePair(int $userId): bool
    {
        return self::activeForUser($userId) !== null;
    }

    /**
     * Create an accepted pair. user_a is the requester, user_b the acceptor.
     */
    public static function create(int $userAId, int $userBId): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO pairs (uuid, user_a_id, user_b_id, status, paired_at, created_at, updated_at)
             VALUES (:uuid, :user_a_id, :user_b_id, :status, :paired_at, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_a_id' => $userAId,
            'user_b_id' => $userBId,
            'status' => self::STATUS_ACCEPTED,
            'paired_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }
}
