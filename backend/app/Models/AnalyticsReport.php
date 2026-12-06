<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Generated report ledger (CSV/XLSX/PDF).
 */
final class AnalyticsReport
{
    public static function create(string $name, string $reportType, string $format, ?int $createdBy = null, ?array $params = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_reports (uuid, report_name, report_type, format, file_path, params_json, created_by, generated_at)
             VALUES (:uuid, :name, :type, :format, NULL, :params, :created_by, NOW())'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $name,
            'type' => $reportType,
            'format' => $format,
            'params' => $params !== null ? json_encode($params) : null,
            'created_by' => $createdBy,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM analytics_reports WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function setFilePath(int $id, string $filePath): void
    {
        Database::connection()->prepare(
            'UPDATE analytics_reports SET file_path = :file_path WHERE id = :id'
        )->execute(['id' => $id, 'file_path' => $filePath]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $reportType = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($reportType !== null && $reportType !== '') {
            $where[] = 'report_type = :type';
            $bind['type'] = $reportType;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM analytics_reports WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT r.*, a.email AS created_by_email
             FROM analytics_reports r
             LEFT JOIN admin_users a ON a.id = r.created_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll()),
            'total' => (int) $count->fetchColumn(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $params = json_decode((string) $row['params_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'report_name' => $row['report_name'],
            'report_type' => $row['report_type'],
            'format' => $row['format'],
            'file_path' => $row['file_path'],
            'params' => is_array($params) ? $params : null,
            'created_by' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'created_by_email' => $row['created_by_email'] ?? null,
            'generated_at' => $row['generated_at'],
            'created_at' => $row['created_at'],
        ];
    }
}
