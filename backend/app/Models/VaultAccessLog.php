<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 8 — Vault audit log: every sensitive action is recorded.
 */
final class VaultAccessLog
{
    public const ACTIONS = ['view', 'download', 'upload', 'update', 'delete', 'unlock', 'lock', 'denied'];

    public static function record(int $userId, string $action, ?int $vaultItemId = null, ?string $ip = null): void
    {
        if (!in_array($action, self::ACTIONS, true)) {
            $action = 'view';
        }
        $stmt = Database::connection()->prepare(
            'INSERT INTO vault_access_logs (uuid, vault_item_id, user_id, action, ip_address)
             VALUES (:uuid, :vault_item_id, :user_id, :action, :ip_address)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'vault_item_id' => $vaultItemId,
            'user_id' => $userId,
            'action' => $action,
            'ip_address' => $ip,
        ]);
    }

    /**
     * Recent vault activity for a pair (by looking up the two member users).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $userAId, int $userBId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT l.*, u.name AS user_name, i.title AS item_title
             FROM vault_access_logs l
             LEFT JOIN users u ON u.id = l.user_id
             LEFT JOIN vault_items i ON i.id = l.vault_item_id
             WHERE l.user_id IN (:a, :b)
             ORDER BY l.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('a', $userAId, \PDO::PARAM_INT);
        $stmt->bindValue('b', $userBId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'user_name' => $r['user_name'],
                'item_title' => $r['item_title'],
                'action' => $r['action'],
                'ip_address' => $r['ip_address'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }
}
