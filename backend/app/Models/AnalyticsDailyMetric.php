<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Aggregated daily metrics (DAU/WAU/MAU/revenue/retention…).
 */
final class AnalyticsDailyMetric
{
    public static function upsert(string $metricName, string $date, int $value): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_daily_metrics (metric_name, metric_date, metric_value)
             VALUES (:name, :date, :value)
             ON DUPLICATE KEY UPDATE metric_value = VALUES(metric_value)'
        );
        $stmt->execute(['name' => $metricName, 'date' => $date, 'value' => $value]);
    }

    public static function get(string $metricName, string $date): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT metric_value FROM analytics_daily_metrics WHERE metric_name = :name AND metric_date = :date LIMIT 1'
        );
        $stmt->execute(['name' => $metricName, 'date' => $date]);
        $value = $stmt->fetchColumn();
        return $value === false ? 0 : (int) $value;
    }

    /**
     * @return array<string, int> date => value (ascending)
     */
    public static function series(string $metricName, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT metric_date, metric_value FROM analytics_daily_metrics
             WHERE metric_name = :name AND metric_date BETWEEN :from AND :to
             ORDER BY metric_date ASC'
        );
        $stmt->execute(['name' => $metricName, 'from' => $from, 'to' => $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['metric_date']] = (int) $row['metric_value'];
        }
        return $out;
    }
}
