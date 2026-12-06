<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — Feature flags (global/user/couple/percentage scopes).
 */
final class FeatureFlag
{
    public static function set(string $key, string $value, string $scope = 'global', ?int $entityId = null, int $percentage = 100, ?string $description = null, ?int $updatedBy = null): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO feature_flags (uuid, flag_key, flag_value, scope, entity_id, percentage, description, updated_by)
             VALUES (:uuid, :key, :value, :scope, :entity_id, :percentage, :description, :updated_by)
             ON DUPLICATE KEY UPDATE flag_value = VALUES(flag_value), percentage = VALUES(percentage),
                                     description = VALUES(description), updated_by = VALUES(updated_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'key' => $key,
            'value' => $value,
            'scope' => $scope,
            'entity_id' => $entityId,
            'percentage' => max(0, min(100, $percentage)),
            'description' => $description,
            'updated_by' => $updatedBy,
        ]);
    }

    /**
     * Resolve a flag for a scope+entity. Returns value or null when absent.
     */
    public static function resolve(string $key, string $scope = 'global', ?int $entityId = null): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT flag_value, percentage FROM feature_flags
             WHERE flag_key = :key AND scope = :scope AND (entity_id IS NULL OR entity_id = :entity_id)
             ORDER BY entity_id DESC LIMIT 1'
        );
        $stmt->execute(['key' => $key, 'scope' => $scope, 'entity_id' => $entityId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        // Percentage rollouts: deterministic hash so it's stable per entity.
        if ($scope === 'percentage' && $entityId !== null && (int) $row['percentage'] < 100) {
            $hash = (int) (crc32($key . ':' . $entityId) % 100);
            if ($hash >= (int) $row['percentage']) {
                return 'off';
            }
        }
        return (string) $row['flag_value'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(int $limit = 500): array
    {
        $limit = max(1, min($limit, 2000));
        $stmt = Database::connection()->prepare(
            'SELECT f.*, a.email AS updated_by_email FROM feature_flags f
             LEFT JOIN admin_users a ON a.id = f.updated_by
             ORDER BY f.flag_key ASC, f.scope ASC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
