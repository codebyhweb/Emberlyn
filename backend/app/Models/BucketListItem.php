<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class BucketListItem
{
    public const STATUS_PLANNED = 'planned';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO bucket_list_items (uuid, pair_id, title, description, status, target_date, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :description, :status, :target_date, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'] ?? self::STATUS_PLANNED,
            'target_date' => $data['target_date'] ?? null,
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT b.*, u.name AS completed_by_name FROM bucket_list_items b
             LEFT JOIN users u ON u.id = b.completed_by
             WHERE b.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM bucket_list_items WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'status', 'target_date'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets !== []) {
            Database::connection()->prepare(
                'UPDATE bucket_list_items SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    public static function complete(int $id, int $userId, ?string $note): ?array
    {
        $stmt = Database::connection()->prepare(
            'UPDATE bucket_list_items
             SET status = :status, completed_at = NOW(), completed_by = :user, completed_note = :note, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'status' => self::STATUS_COMPLETED,
            'user' => $userId,
            'note' => $note,
            'id' => $id,
        ]);
        return self::findById($id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT b.*, u.name AS completed_by_name FROM bucket_list_items b
             LEFT JOIN users u ON u.id = b.completed_by
             WHERE b.pair_id = :pair_id
             ORDER BY FIELD(b.status, \'planned\', \'in_progress\', \'completed\'), b.target_date IS NULL, b.target_date ASC'
        );
        $stmt->execute(['pair_id' => $pairId]);
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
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
            'status' => $row['status'],
            'target_date' => $row['target_date'],
            'completed_at' => Goal::toIso($row['completed_at']),
            'completed_by' => $row['completed_by'] !== null ? (int) $row['completed_by'] : null,
            'completed_by_name' => $row['completed_by_name'] ?? null,
            'completed_note' => $row['completed_note'],
            'created_by' => (int) $row['created_by'],
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
