<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 8 — Vault folder (a collection/album/hidden archive inside the vault).
 */
final class VaultFolder
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO vault_folders (uuid, pair_id, name, description, is_locked, created_by)
             VALUES (:uuid, :pair_id, :name, :description, :is_locked, :created_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_locked' => !empty($data['is_locked']) ? 1 : 0,
            'created_by' => $data['created_by'],
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM vault_folders WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM vault_folders WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT f.*, (SELECT COUNT(*) FROM vault_items i WHERE i.folder_id = f.id) AS item_count
             FROM vault_folders f
             WHERE f.pair_id = :pair_id
             ORDER BY f.created_at ASC'
        );
        $stmt->execute(['pair_id' => $pairId]);
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['name', 'description', 'is_locked'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $key === 'is_locked' ? (!empty($fields[$key]) ? 1 : 0) : $fields[$key];
            }
        }
        if ($sets === []) {
            return self::findById($id);
        }
        Database::connection()->prepare(
            'UPDATE vault_folders SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
        )->execute($bind);
        return self::findById($id);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM vault_folders WHERE id = :id')->execute(['id' => $id]);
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
            'name' => $row['name'],
            'description' => $row['description'],
            'is_locked' => (int) $row['is_locked'] === 1,
            'item_count' => (int) ($row['item_count'] ?? 0),
            'created_by' => (int) $row['created_by'],
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
