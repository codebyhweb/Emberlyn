<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Custom analytics dashboards.
 */
final class AnalyticsDashboard
{
    public static function create(string $name, string $type, ?int $createdBy = null, ?array $layout = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_dashboards (uuid, dashboard_name, dashboard_type, layout_json, created_by)
             VALUES (:uuid, :name, :type, :layout, :created_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $name,
            'type' => $type,
            'layout' => $layout !== null ? json_encode($layout) : null,
            'created_by' => $createdBy,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM analytics_dashboards WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function update(int $id, ?string $name = null, ?string $type = null, ?array $layout = null, ?bool $shared = null, ?bool $public = null): void
    {
        $db = Database::connection();
        $fields = [];
        $bind = ['id' => $id];
        if ($name !== null) {
            $fields[] = 'dashboard_name = :name';
            $bind['name'] = $name;
        }
        if ($type !== null) {
            $fields[] = 'dashboard_type = :type';
            $bind['type'] = $type;
        }
        if ($layout !== null) {
            $fields[] = 'layout_json = :layout';
            $bind['layout'] = json_encode($layout);
        }
        if ($shared !== null) {
            $fields[] = 'is_shared = :shared';
            $bind['shared'] = $shared ? 1 : 0;
        }
        if ($public !== null) {
            $fields[] = 'is_public = :public';
            $bind['public'] = $public ? 1 : 0;
        }
        if ($fields !== []) {
            $db->prepare('UPDATE analytics_dashboards SET ' . implode(', ', $fields) . ' WHERE id = :id')
                ->execute($bind);
        }
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM analytics_dashboards WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list(bool $includeMine = true, ?int $adminId = null, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $where = ['(is_shared = 1 OR is_public = 1)'];
        $bind = [];
        if ($includeMine && $adminId !== null) {
            $where[] = 'created_by = :admin';
            $bind['admin'] = $adminId;
            $where = ['(' . implode(' OR ', $where) . ')'];
        }
        $sql = 'SELECT * FROM analytics_dashboards WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit';
        $stmt = Database::connection()->prepare($sql);
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll());
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $layout = json_decode((string) $row['layout_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'dashboard_name' => $row['dashboard_name'],
            'dashboard_type' => $row['dashboard_type'],
            'layout' => is_array($layout) ? $layout : null,
            'created_by' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'is_shared' => (int) $row['is_shared'] === 1,
            'is_public' => (int) $row['is_public'] === 1,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
