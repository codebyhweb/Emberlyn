<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class MomentComment
{
    public static function create(int $momentId, int $userId, string $comment): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO moment_comments (uuid, moment_id, user_id, comment)
             VALUES (:uuid, :moment_id, :user_id, :comment)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'moment_id' => $momentId,
            'user_id' => $userId,
            'comment' => $comment,
        ]);
        return self::hydrate(self::findById((int) $db->lastInsertId()));
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM moment_comments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Comments for a moment with author names, oldest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forMoment(int $momentId, int $limit = 100): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.uuid, c.moment_id, c.user_id, c.comment, c.created_at,
                    u.name AS user_name, u.email AS user_email
             FROM moment_comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.moment_id = :moment_id
             ORDER BY c.created_at ASC
             LIMIT :limit'
        );
        $stmt->bindValue('moment_id', $momentId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * Comment counts keyed by moment_id.
     *
     * @return array<int, int>
     */
    public static function countForMoments(array $momentIds): array
    {
        if ($momentIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($momentIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT moment_id, COUNT(*) AS cnt FROM moment_comments WHERE moment_id IN (' . $in . ') GROUP BY moment_id'
        );
        $stmt->execute($momentIds);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['moment_id']] = (int) $row['cnt'];
        }
        return $counts;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM moment_comments WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'] ?? null,
            'moment_id' => (int) $row['moment_id'],
            'user_id' => (int) $row['user_id'],
            'comment' => $row['comment'],
            'user_name' => $row['user_name'] ?? null,
            'user_email' => $row['user_email'] ?? null,
            'created_at' => self::toIso($row['created_at']),
        ];
    }

    private static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s.u', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
