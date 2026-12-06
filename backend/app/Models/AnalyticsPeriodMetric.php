<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Period-level metric rollups for reporting.
 */
final class AnalyticsPeriodMetric
{
    public static function upsert(string $metricName, string $periodType, string $periodStart, string $periodEnd, float $value): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_period_metrics (metric_name, period_type, period_start, period_end, metric_value)
             VALUES (:name, :type, :start, :end, :value)
             ON DUPLICATE KEY UPDATE metric_value = VALUES(metric_value)'
        );
        $stmt->execute([
            'name' => $metricName,
            'type' => $periodType,
            'start' => $periodStart,
            'end' => $periodEnd,
            'value' => $value,
        ]);
    }

    /**
     * Series over periods: period_start => value.
     *
     * @return array<string, float>
     */
    public static function series(string $metricName, string $periodType, int $limit = 24): array
    {
        $limit = max(1, min($limit, 100));
        $stmt = Database::connection()->prepare(
            'SELECT period_start, metric_value FROM analytics_period_metrics
             WHERE metric_name = :name AND period_type = :type
             ORDER BY period_start ASC LIMIT :limit'
        );
        $stmt->bindValue('name', $metricName);
        $stmt->bindValue('type', $periodType);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['period_start']] = (float) $row['metric_value'];
        }
        return $out;
    }

    public static function latest(string $metricName, string $periodType): ?float
    {
        $stmt = Database::connection()->prepare(
            'SELECT metric_value FROM analytics_period_metrics
             WHERE metric_name = :name AND period_type = :type
             ORDER BY period_start DESC LIMIT 1'
        );
        $stmt->execute(['name' => $metricName, 'type' => $periodType]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (float) $value;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function monthlyComparisons(string $metricName, int $months = 12): array
    {
        $months = max(1, min($months, 60));
        $stmt = Database::connection()->prepare(
            'SELECT period_start, period_end, metric_value FROM analytics_period_metrics
             WHERE metric_name = :name AND period_type = "monthly"
             ORDER BY period_start DESC LIMIT :months'
        );
        $stmt->bindValue('name', $metricName);
        $stmt->bindValue('months', $months, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_reverse($rows);
    }
}
