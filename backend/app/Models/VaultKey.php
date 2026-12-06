<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 8 — Wrapped per-couple vault master key storage.
 * The actual encryption/decryption lives in KeyManagementService.
 */
final class VaultKey
{
    public static function findByPair(int $pairId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM vault_keys WHERE pair_id = :pair_id LIMIT 1');
        $stmt->execute(['pair_id' => $pairId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function create(int $pairId, string $encryptedMasterKey, int $version = 1): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO vault_keys (uuid, pair_id, encrypted_master_key, key_version)
             VALUES (:uuid, :pair_id, :encrypted_master_key, :key_version)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $pairId,
            'encrypted_master_key' => $encryptedMasterKey,
            'key_version' => $version,
        ]);
        return self::findByPair($pairId);
    }

    public static function updateWrapped(int $id, string $encryptedMasterKey, int $version): void
    {
        Database::connection()->prepare(
            'UPDATE vault_keys SET encrypted_master_key = :key, key_version = :version, updated_at = NOW() WHERE id = :id'
        )->execute(['key' => $encryptedMasterKey, 'version' => $version, 'id' => $id]);
    }

    public static function deleteForPair(int $pairId): void
    {
        Database::connection()->prepare('DELETE FROM vault_keys WHERE pair_id = :pair_id')->execute(['pair_id' => $pairId]);
    }
}
