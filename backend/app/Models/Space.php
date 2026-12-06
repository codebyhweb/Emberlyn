<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Couple space — exactly 2 members (a couple). A user can belong to
 * many spaces. The space is created by one partner (gets a join code),
 * the other partner joins with the code after logging in.
 */
final class Space
{
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM spaces WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByUuid(string $uuid): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM spaces WHERE uuid = :uuid LIMIT 1');
        $stmt->execute(['uuid' => $uuid]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByCode(string $code): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM spaces WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => strtoupper(trim($code))]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * All spaces a user belongs to, with the partner's info for each.
     */
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.id, s.uuid, s.name, s.code, s.pair_id, s.created_by, s.created_at,
                    s.anniversary_date,
                    u.id AS partner_id, u.name AS partner_name, u.email AS partner_email
             FROM space_members sm
             JOIN spaces s ON s.id = sm.space_id
             LEFT JOIN space_members pm ON pm.space_id = s.id AND pm.user_id <> :me
             LEFT JOIN users u ON u.id = pm.user_id
             WHERE sm.user_id = :me_2
             ORDER BY s.created_at DESC'
        );
        $stmt->execute(['me' => $userId, 'me_2' => $userId]);
        return $stmt->fetchAll();
    }

    public static function memberCount(int $spaceId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM space_members WHERE space_id = :space_id'
        );
        $stmt->execute(['space_id' => $spaceId]);
        return (int) $stmt->fetchColumn();
    }

    public static function isMember(int $spaceId, int $userId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM space_members WHERE space_id = :space_id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['space_id' => $spaceId, 'user_id' => $userId]);
        return $stmt->fetch() !== false;
    }

    public static function create(int $createdBy, string $name): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $code = self::generateUniqueCode();
        $stmt = $db->prepare(
            'INSERT INTO spaces (uuid, name, code, created_by, created_at, updated_at)
             VALUES (:uuid, :name, :code, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $name,
            'code' => $code,
            'created_by' => $createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $space = self::findById((int) $db->lastInsertId());
        self::addMember((int) $space['id'], $createdBy);
        return $space;
    }

    public static function addMember(int $spaceId, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO space_members (space_id, user_id) VALUES (:space_id, :user_id)'
        );
        $stmt->execute(['space_id' => $spaceId, 'user_id' => $userId]);
    }

    /**
     * Once the second member joins, create the couple pair and link it.
     */
    public static function linkPair(int $spaceId, int $userAId, int $userBId): void
    {
        $pair = Pair::create($userAId, $userBId);
        $stmt = Database::connection()->prepare(
            'UPDATE spaces SET pair_id = :pair_id, updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['pair_id' => (int) $pair['id'], 'id' => $spaceId]);
    }

    /**
     * Update creator-configurable space settings (name, anniversary date).
     * Passing '' for a field clears it (sets NULL).
     */
    public static function updateSettings(int $spaceId, array $fields): array
    {
        $allowed = ['name' => 'name', 'anniversary_date' => 'anniversary_date'];
        $sets = [];
        $params = ['id' => $spaceId];
        foreach ($fields as $key => $value) {
            if (!array_key_exists($key, $allowed)) {
                continue;
            }
            $column = $allowed[$key];
            $sets[] = "$column = :$key";
            $params[$key] = $value === '' ? null : $value;
        }
        if ($sets !== []) {
            $sets[] = 'updated_at = NOW()';
            $sql = 'UPDATE spaces SET ' . implode(', ', $sets) . ' WHERE id = :id';
            $stmt = Database::connection()->prepare($sql);
            $stmt->execute($params);
        }
        $space = self::findById($spaceId);
        return $space ?? [];
    }

    private static function generateUniqueCode(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        do {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, $max)];
            }
        } while (self::findByCode($code) !== null);
        return $code;
    }
}
