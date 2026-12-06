<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Investigation cases (tie users/couples/reports/tickets together).
 */
final class InvestigationCase
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO investigation_cases (uuid, case_type, related_entity_type, related_entity_id, assigned_admin_id, status)
             VALUES (:uuid, :case_type, :related_entity_type, :related_entity_id, :assigned_admin_id, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'case_type' => $data['case_type'] ?? 'other',
            'related_entity_type' => $data['related_entity_type'] ?? null,
            'related_entity_id' => $data['related_entity_id'] ?? null,
            'assigned_admin_id' => $data['assigned_admin_id'] ?? null,
            'status' => $data['status'] ?? 'open',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, a.email AS assigned_email FROM investigation_cases c
             LEFT JOIN admin_users a ON a.id = c.assigned_admin_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $caseType = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'c.status = :status';
            $bind['status'] = $status;
        }
        if ($caseType !== null && $caseType !== '') {
            $where[] = 'c.case_type = :type';
            $bind['type'] = $caseType;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM investigation_cases c WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT c.*, a.email AS assigned_email FROM investigation_cases c
             LEFT JOIN admin_users a ON a.id = c.assigned_admin_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY c.updated_at DESC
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
        Database::connection()->prepare('UPDATE investigation_cases SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'status' => $status]);
    }

    public static function assign(int $id, ?int $adminId): void
    {
        Database::connection()->prepare('UPDATE investigation_cases SET assigned_admin_id = :admin, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'admin' => $adminId]);
    }

    public static function countOpen(): int
    {
        $stmt = Database::connection()->query("SELECT COUNT(*) FROM investigation_cases WHERE status IN ('open','investigating')");
        return (int) $stmt->fetchColumn();
    }
}
