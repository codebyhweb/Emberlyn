<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Widgets inside a custom analytics dashboard.
 */
final class AnalyticsDashboardWidget
{
    public static function create(int $dashboardId, string $widgetType, string $title, string $metric, ?array $params = null, ?array $position = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_dashboard_widgets
                (uuid, dashboard_id, widget_type, title, metric, params_json, position_json, sort_order)
             VALUES (:uuid, :dashboard_id, :widget_type, :title, :metric, :params, :position, :sort_order)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'dashboard_id' => $dashboardId,
            'widget_type' => $widgetType,
            'title' => $title,
            'metric' => $metric,
            'params' => $params !== null ? json_encode($params) : null,
            'position' => $position !== null ? json_encode($position) : null,
            'sort_order' => self::nextSortOrder($dashboardId),
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    private static function nextSortOrder(int $dashboardId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM analytics_dashboard_widgets WHERE dashboard_id = :dashboard_id'
        );
        $stmt->execute(['dashboard_id' => $dashboardId]);
        return (int) $stmt->fetchColumn();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM analytics_dashboard_widgets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forDashboard(int $dashboardId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM analytics_dashboard_widgets WHERE dashboard_id = :dashboard_id ORDER BY sort_order ASC'
        );
        $stmt->execute(['dashboard_id' => $dashboardId]);
        return array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll());
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM analytics_dashboard_widgets WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $params = json_decode((string) $row['params_json'], true);
        $position = json_decode((string) $row['position_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'dashboard_id' => (int) $row['dashboard_id'],
            'widget_type' => $row['widget_type'],
            'title' => $row['title'],
            'metric' => $row['metric'],
            'params' => is_array($params) ? $params : null,
            'position' => is_array($position) ? $position : null,
            'sort_order' => (int) $row['sort_order'],
            'created_at' => $row['created_at'],
        ];
    }
}
