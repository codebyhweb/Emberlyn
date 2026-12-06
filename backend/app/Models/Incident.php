<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — Incidents (SEV1..SEV4 lifecycle).
 */
final class Incident
{
    public const SEVERITIES = ['SEV1', 'SEV2', 'SEV3', 'SEV4'];
    public const STATUSES = ['detected', 'acknowledged', 'investigating', 'resolved', 'closed'];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO incidents
                (uuid, severity, status, title, description, assigned_admin_id, detected_by, started_at, metadata_json)
             VALUES (:uuid, :severity, :status, :title, :description, :assigned_admin_id, :detected_by, :started_at, :metadata)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'severity' => in_array($data['severity'], self::SEVERITIES, true) ? $data['severity'] : 'SEV3',
            'status' => 'detected',
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assigned_admin_id' => $data['assigned_admin_id'] ?? null,
            'detected_by' => $data['detected_by'] ?? 'admin',
            'started_at' => $data['started_at'] ?? date('Y-m-d H:i:s'),
            'metadata' => isset($data['metadata']) && is_array($data['metadata']) ? json_encode($data['metadata']) : null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, a.email AS assigned_email FROM incidents i
             LEFT JOIN admin_users a ON a.id = i.assigned_admin_id
             WHERE i.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function update(int $id, array $data): void
    {
        $db = Database::connection();
        $fields = [];
        $bind = ['id' => $id];
        if (isset($data['status']) && in_array($data['status'], self::STATUSES, true)) {
            $fields[] = 'status = :status';
            $bind['status'] = $data['status'];
            if ($data['status'] === 'acknowledged') {
                $fields[] = 'acknowledged_at = COALESCE(acknowledged_at, NOW())';
            }
            if ($data['status'] === 'resolved') {
                $fields[] = 'resolved_at = COALESCE(resolved_at, NOW())';
            }
        }
        if (isset($data['severity']) && in_array($data['severity'], self::SEVERITIES, true)) {
            $fields[] = 'severity = :severity';
            $bind['severity'] = $data['severity'];
        }
        if (isset($data['title'])) {
            $fields[] = 'title = :title';
            $bind['title'] = $data['title'];
        }
        if (isset($data['description'])) {
            $fields[] = 'description = :description';
            $bind['description'] = $data['description'];
        }
        if (isset($data['assigned_admin_id'])) {
            $fields[] = 'assigned_admin_id = :assigned';
            $bind['assigned'] = $data['assigned_admin_id'] !== null && (int) $data['assigned_admin_id'] > 0 ? (int) $data['assigned_admin_id'] : null;
        }
        if (isset($data['postmortem'])) {
            $fields[] = 'postmortem = :postmortem';
            $bind['postmortem'] = $data['postmortem'];
        }
        if ($fields !== []) {
            $db->prepare('UPDATE incidents SET ' . implode(', ', $fields) . ' WHERE id = :id')->execute($bind);
        }
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $severity = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'i.status = :status';
            $bind['status'] = $status;
        }
        if ($severity !== null && $severity !== '') {
            $where[] = 'i.severity = :severity';
            $bind['severity'] = $severity;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM incidents i WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT i.*, a.email AS assigned_email FROM incidents i
             LEFT JOIN admin_users a ON a.id = i.assigned_admin_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY i.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll()), 'total' => (int) $count->fetchColumn()];
    }

    public static function countOpen(): int
    {
        return (int) Database::connection()->query(
            "SELECT COUNT(*) FROM incidents WHERE status NOT IN ('resolved','closed')"
        )->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $meta = json_decode((string) $row['metadata_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'severity' => $row['severity'],
            'status' => $row['status'],
            'title' => $row['title'],
            'description' => $row['description'],
            'assigned_admin_id' => $row['assigned_admin_id'] !== null ? (int) $row['assigned_admin_id'] : null,
            'assigned_email' => $row['assigned_email'] ?? null,
            'detected_by' => $row['detected_by'],
            'started_at' => $row['started_at'],
            'acknowledged_at' => $row['acknowledged_at'],
            'resolved_at' => $row['resolved_at'],
            'postmortem' => $row['postmortem'],
            'metadata' => is_array($meta) ? $meta : null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
