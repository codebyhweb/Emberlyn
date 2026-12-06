<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 8 — Vault item (one encrypted file + metadata).
 * The stored path is a random UUID-based name; the original filename is
 * never persisted. Decryption keys/IV/tag live here (tag + IV only, the
 * master key lives in vault_keys and is never stored in plaintext).
 */
final class VaultItem
{
    public const TYPES = ['image', 'video', 'audio', 'document', 'note'];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO vault_items
                (uuid, pair_id, user_id, folder_id, title, description, file_type,
                 encrypted_file_path, thumbnail_path, file_size, mime_type,
                 encryption_iv, encryption_tag, thumbnail_iv, thumbnail_tag, is_locked)
             VALUES
                (:uuid, :pair_id, :user_id, :folder_id, :title, :description, :file_type,
                 :encrypted_file_path, :thumbnail_path, :file_size, :mime_type,
                 :encryption_iv, :encryption_tag, :thumbnail_iv, :thumbnail_tag, :is_locked)'
        );
        $stmt->execute([
            'uuid' => $data['uuid'],
            'pair_id' => $data['pair_id'],
            'user_id' => $data['user_id'],
            'folder_id' => $data['folder_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'file_type' => $data['file_type'],
            'encrypted_file_path' => $data['encrypted_file_path'],
            'thumbnail_path' => $data['thumbnail_path'] ?? null,
            'file_size' => (int) ($data['file_size'] ?? 0),
            'mime_type' => $data['mime_type'],
            'encryption_iv' => $data['encryption_iv'],
            'encryption_tag' => $data['encryption_tag'],
            'thumbnail_iv' => $data['thumbnail_iv'] ?? null,
            'thumbnail_tag' => $data['thumbnail_tag'] ?? null,
            'is_locked' => !empty($data['is_locked']) ? 1 : 0,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, u.name AS user_name, f.name AS folder_name
             FROM vault_items i
             LEFT JOIN users u ON u.id = i.user_id
             LEFT JOIN vault_folders f ON f.id = i.folder_id
             WHERE i.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM vault_items WHERE id = :id AND pair_id = :pair_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Items for a pair, newest first. Filterable by folder + type.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, ?int $folderId = null, ?string $type = null, int $limit = 200): array
    {
        $where = ['i.pair_id = :pair_id'];
        $bind = ['pair_id' => $pairId];
        if ($folderId !== null && $folderId > 0) {
            $where[] = 'i.folder_id = :folder_id';
            $bind['folder_id'] = $folderId;
        }
        if ($type !== null && $type !== 'all' && in_array($type, self::TYPES, true)) {
            $where[] = 'i.file_type = :type';
            $bind['type'] = $type;
        }
        $limit = max(1, min($limit, 1000));
        $stmt = Database::connection()->prepare(
            'SELECT i.*, u.name AS user_name, f.name AS folder_name
             FROM vault_items i
             LEFT JOIN users u ON u.id = i.user_id
             LEFT JOIN vault_folders f ON f.id = i.folder_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY i.created_at DESC
             LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    /**
     * Recent items across folders (for the vault home grid).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentForPair(int $pairId, int $limit = 30): array
    {
        return self::listForPair($pairId, null, null, $limit);
    }

    public static function countForPair(int $pairId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM vault_items WHERE pair_id = :pair_id');
        $stmt->execute(['pair_id' => $pairId]);
        return (int) $stmt->fetchColumn();
    }

    public static function countLockedForPair(int $pairId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM vault_items WHERE pair_id = :pair_id AND is_locked = 1'
        );
        $stmt->execute(['pair_id' => $pairId]);
        return (int) $stmt->fetchColumn();
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'folder_id', 'is_locked'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $key === 'is_locked' ? (!empty($fields[$key]) ? 1 : 0) : $fields[$key];
            }
        }
        if ($sets !== []) {
            Database::connection()->prepare(
                'UPDATE vault_items SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM vault_items WHERE id = :id')->execute(['id' => $id]);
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
            'user_id' => (int) $row['user_id'],
            'user_name' => $row['user_name'] ?? null,
            'folder_id' => $row['folder_id'] !== null ? (int) $row['folder_id'] : null,
            'folder_name' => $row['folder_name'] ?? null,
            'title' => $row['title'],
            'description' => $row['description'],
            'file_type' => $row['file_type'],
            'encrypted_file_path' => $row['encrypted_file_path'],
            'thumbnail_path' => $row['thumbnail_path'],
            'file_size' => (int) $row['file_size'],
            'mime_type' => $row['mime_type'],
            'is_locked' => (int) $row['is_locked'] === 1,
            'has_thumbnail' => $row['thumbnail_path'] !== null,
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
        ];
    }
}
