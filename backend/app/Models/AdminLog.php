<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Admin audit log.
 */
final class AdminLog
{
    public static function record(int $adminUserId, string $action, ?array $metadata = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO admin_logs (uuid, admin_user_id, action, metadata_json)
             VALUES (:uuid, :admin_user_id, :action, :metadata_json)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_user_id' => $adminUserId,
            'action' => $action,
            'metadata_json' => $metadata !== null ? json_encode($metadata) : null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list(int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT l.*, u.name AS admin_name FROM admin_logs l
             JOIN users u ON u.id = l.admin_user_id
             ORDER BY l.id DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static function (array $r): array {
            $metadata = json_decode((string) ($r['metadata_json'] ?? 'null'), true);
            return [
                'id' => (int) $r['id'],
                'admin_name' => $r['admin_name'],
                'action' => $r['action'],
                'metadata' => is_array($metadata) ? $metadata : null,
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $stmt->fetchAll());
    }
}
