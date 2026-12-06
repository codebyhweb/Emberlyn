<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

/**
 * Collections let couples group memories (Trips, Anniversaries, …).
 */
final class MomentCollection
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO moment_collections (uuid, pair_id, title, description, cover_image, created_by)
             VALUES (:uuid, :pair_id, :title, :description, :cover_image, :created_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'cover_image' => $data['cover_image'] ?? null,
            'created_by' => $data['created_by'],
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM moment_collections WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM moment_collections WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Collections for a pair with their moment counts.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM collection_items ci WHERE ci.collection_id = c.id) AS moment_count
             FROM moment_collections c
             WHERE c.pair_id = :pair_id
             ORDER BY c.created_at DESC'
        );
        $stmt->execute(['pair_id' => $pairId]);
        return $stmt->fetchAll();
    }

    public static function addMoment(int $collectionId, int $momentId): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO collection_items (collection_id, moment_id) VALUES (:collection_id, :moment_id)'
        );
        $stmt->execute(['collection_id' => $collectionId, 'moment_id' => $momentId]);
    }

    public static function removeMoment(int $collectionId, int $momentId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM collection_items WHERE collection_id = :collection_id AND moment_id = :moment_id'
        );
        $stmt->execute(['collection_id' => $collectionId, 'moment_id' => $momentId]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM moment_collections WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Collection membership links keyed by moment_id.
     *
     * @return array<int, array<int, array{id: int, title: string}>>
     */
    public static function momentCollectionLinks(array $momentIds): array
    {
        if ($momentIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($momentIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT ci.moment_id, c.id, c.title
             FROM collection_items ci
             JOIN moment_collections c ON c.id = ci.collection_id
             WHERE ci.moment_id IN (' . $in . ')
             ORDER BY c.title ASC'
        );
        $stmt->execute($momentIds);
        $links = [];
        foreach ($stmt->fetchAll() as $row) {
            $links[(int) $row['moment_id']][] = ['id' => (int) $row['id'], 'title' => $row['title']];
        }
        return $links;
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
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'cover_image' => $row['cover_image'],
            'created_by' => (int) $row['created_by'],
            'moment_count' => isset($row['moment_count']) ? (int) $row['moment_count'] : 0,
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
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
