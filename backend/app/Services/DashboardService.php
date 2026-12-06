<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AnalyticsDashboard;
use Emberlyn\Models\AnalyticsDashboardWidget;

/**
 * Phase 13 — Custom dashboard builder: dashboards + widgets + widget data.
 */
final class DashboardService
{
    public static function create(string $name, string $type, int $adminId, ?array $layout = null): array
    {
        $dash = AnalyticsDashboard::create($name, $type, $adminId, $layout);
        ActivityLogService::log($adminId, 'analytics.dashboard_create', 'analytics_dashboard', (int) $dash['id'], ['name' => $name], $_SERVER['REMOTE_ADDR'] ?? null);
        return $dash;
    }

    public static function show(int $id): ?array
    {
        $dash = AnalyticsDashboard::findById($id);
        if ($dash === null) {
            return null;
        }
        $dash['widgets'] = AnalyticsDashboardWidget::forDashboard($id);
        return $dash;
    }

    public static function update(int $id, int $adminId, ?string $name = null, ?string $type = null, ?array $layout = null, ?bool $shared = null, ?bool $public = null): void
    {
        AnalyticsDashboard::update($id, $name, $type, $layout, $shared, $public);
        ActivityLogService::log($adminId, 'analytics.dashboard_update', 'analytics_dashboard', $id, [], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function delete(int $id, int $adminId): void
    {
        AnalyticsDashboard::delete($id);
        ActivityLogService::log($adminId, 'analytics.dashboard_delete', 'analytics_dashboard', $id, [], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function addWidget(int $dashboardId, int $adminId, array $data): array
    {
        $widget = AnalyticsDashboardWidget::create(
            $dashboardId,
            (string) ($data['widget_type'] ?? 'kpi'),
            (string) ($data['title'] ?? 'Widget'),
            (string) ($data['metric'] ?? 'dau'),
            isset($data['params']) && is_array($data['params']) ? $data['params'] : null,
            isset($data['position']) && is_array($data['position']) ? $data['position'] : null
        );
        ActivityLogService::log($adminId, 'analytics.widget_add', 'analytics_widget', (int) $widget['id'], ['dashboard_id' => $dashboardId], $_SERVER['REMOTE_ADDR'] ?? null);
        return $widget;
    }

    public static function removeWidget(int $widgetId, int $adminId): void
    {
        AnalyticsDashboardWidget::delete($widgetId);
        ActivityLogService::log($adminId, 'analytics.widget_remove', 'analytics_widget', $widgetId, [], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    /**
     * Resolve a widget's metric into data for rendering.
     *
     * @return array<string, mixed>
     */
    public static function widgetData(array $widget): array
    {
        $metric = $widget['metric'];
        $params = $widget['params'] ?? [];
        $to = (string) ($params['to'] ?? date('Y-m-d'));
        $from = (string) ($params['from'] ?? date('Y-m-d', strtotime('-29 days')));
        $days = (int) ($params['days'] ?? 30);

        return match ($metric) {
            'dau', 'wau', 'mau', 'active_couples', 'registrations', 'activations', 'revenue', 'retention_d30' => [
                'kind' => 'line',
                'labels' => array_keys(AnalyticsDailyMetric::series($metric, date('Y-m-d', strtotime('-' . ($days - 1) . ' days')), $to)),
                'values' => array_values(AnalyticsDailyMetric::series($metric, date('Y-m-d', strtotime('-' . ($days - 1) . ' days')), $to)),
            ],
            'mrr', 'arr' => [
                'kind' => 'line',
                'labels' => array_keys(MetricsAggregationService::mrrSeries()),
                'values' => array_values(MetricsAggregationService::mrrSeries()),
            ],
            'arpu' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::arpu(), 2)],
            'ltv' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::ltv(), 2)],
            'churn_rate' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::churnRate(), 4)],
            'conversion_rate' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::conversionRate(), 4)],
            'refund_rate' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::refundRate(), 4)],
            'd1_retention', 'd7_retention', 'd30_retention', 'd90_retention' => [
                'kind' => 'kpi',
                'value' => RetentionEngineService::windowValues()[str_replace('_retention', '', $metric)],
            ],
            'stickiness' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::executive($to)['engagement']['stickiness'], 4)],
            'avg_session_duration' => ['kind' => 'kpi', 'value' => round(MetricsAggregationService::engagement($from, $to)['avg_session_duration'], 1)],
            'feature_chat', 'feature_moments', 'feature_wellness', 'feature_planner', 'feature_finance', 'feature_ai', 'feature_vault' => [
                'kind' => 'kpi',
                'value' => MetricsAggregationService::featureUsage($from, $to)[str_replace('feature_', '', $metric)] ?? 0,
            ],
            default => ['kind' => 'table', 'data' => ['metric' => $metric, 'hint' => 'Metric not available']],
        };
    }
}
