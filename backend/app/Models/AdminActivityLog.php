<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin activity audit trail.
 */
final class AdminActivityLog
{
    public static function record(?int $adminId, string $action, ?string $targetType = null, ?int $targetId = null, ?array $metadata = null, ?string $ip = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO admin_activity_logs (uuid, admin_id, action, target_type, target_id, metadata_json, ip_address)
             VALUES (:uuid, :admin_id, :action, :target_type, :target_id, :metadata_json, :ip_address)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_id' => $adminId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'metadata_json' => $metadata !== null ? json_encode($metadata) : null,
            'ip_address' => $ip,
        ]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $action = null, ?int $adminId = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($action !== null && $action !== '') {
            $where[] = 'l.action = :action';
            $bind['action'] = $action;
        }
        if ($adminId !== null && $adminId > 0) {
            $where[] = 'l.admin_id = :admin_id';
            $bind['admin_id'] = $adminId;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM admin_activity_logs l WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT l.*, a.email AS admin_email, a.first_name AS admin_first, a.last_name AS admin_last
             FROM admin_activity_logs l
             LEFT JOIN admin_users a ON a.id = l.admin_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY l.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(static function (array $r): array {
            $metadata = json_decode((string) ($r['metadata_json'] ?? 'null'), true);
            return [
                'id' => (int) $r['id'],
                'admin_id' => $r['admin_id'] !== null ? (int) $r['admin_id'] : null,
                'admin_email' => $r['admin_email'],
                'admin_name' => trim(($r['admin_first'] ?? '') . ' ' . ($r['admin_last'] ?? '')),
                'action' => $r['action'],
                'target_type' => $r['target_type'],
                'target_id' => $r['target_id'] !== null ? (int) $r['target_id'] : null,
                'metadata' => is_array($metadata) ? $metadata : null,
                'ip_address' => $r['ip_address'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $stmt->fetchAll());

        return ['items' => $items, 'total' => (int) $count->fetchColumn()];
    }
}
