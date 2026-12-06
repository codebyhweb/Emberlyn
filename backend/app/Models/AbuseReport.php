<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Abuse reports (user-submitted, moderation-managed).
 */
final class AbuseReport
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO abuse_reports (uuid, reporter_user_id, reported_entity_type, reported_entity_id, reason, details, status)
             VALUES (:uuid, :reporter_user_id, :reported_entity_type, :reported_entity_id, :reason, :details, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'reporter_user_id' => $data['reporter_user_id'],
            'reported_entity_type' => $data['reported_entity_type'],
            'reported_entity_id' => $data['reported_entity_id'],
            'reason' => $data['reason'] ?? 'abuse',
            'details' => $data['details'] ?? null,
            'status' => $data['status'] ?? 'open',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, u.name AS reporter_name, u.email AS reporter_email, a.email AS assigned_email
             FROM abuse_reports r
             LEFT JOIN users u ON u.id = r.reporter_user_id
             LEFT JOIN admin_users a ON a.id = r.assigned_admin_id
             WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $entityType = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'r.status = :status';
            $bind['status'] = $status;
        }
        if ($entityType !== null && $entityType !== '') {
            $where[] = 'r.reported_entity_type = :entity';
            $bind['entity'] = $entityType;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM abuse_reports r WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT r.*, u.name AS reporter_name, u.email AS reporter_email
             FROM abuse_reports r
             LEFT JOIN users u ON u.id = r.reporter_user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    public static function updateStatus(int $id, string $status): void
    {
        Database::connection()->prepare('UPDATE abuse_reports SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'status' => $status]);
    }

    public static function assign(int $id, ?int $adminId): void
    {
        Database::connection()->prepare('UPDATE abuse_reports SET assigned_admin_id = :admin, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'admin' => $adminId]);
    }

    public static function countOpen(): int
    {
        $stmt = Database::connection()->query("SELECT COUNT(*) FROM abuse_reports WHERE status IN ('open','investigating')");
        return (int) $stmt->fetchColumn();
    }
}
