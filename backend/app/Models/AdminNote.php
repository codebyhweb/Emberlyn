<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Internal admin notes attached to users/couples/tickets/reports/cases.
 */
final class AdminNote
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO admin_notes (uuid, admin_id, target_type, target_id, note, visibility)
             VALUES (:uuid, :admin_id, :target_type, :target_id, :note, :visibility)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_id' => $data['admin_id'],
            'target_type' => $data['target_type'],
            'target_id' => $data['target_id'],
            'note' => $data['note'],
            'visibility' => $data['visibility'] ?? 'internal',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT n.*, a.email AS admin_email FROM admin_notes n
             LEFT JOIN admin_users a ON a.id = n.admin_id
             WHERE n.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForTarget(string $targetType, int $targetId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT n.*, a.email AS admin_email FROM admin_notes n
             LEFT JOIN admin_users a ON a.id = n.admin_id
             WHERE n.target_type = :target_type AND n.target_id = :target_id
             ORDER BY n.id DESC LIMIT :limit'
        );
        $stmt->bindValue('target_type', $targetType, \PDO::PARAM_STR);
        $stmt->bindValue('target_id', $targetId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'admin_id' => $r['admin_id'] !== null ? (int) $r['admin_id'] : null,
                'admin_email' => $r['admin_email'],
                'target_type' => $r['target_type'],
                'target_id' => (int) $r['target_id'],
                'note' => $r['note'],
                'visibility' => $r['visibility'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }
}
