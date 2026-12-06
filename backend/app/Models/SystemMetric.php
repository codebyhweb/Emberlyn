<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — System metrics time-series.
 */
final class SystemMetric
{
    public static function record(string $metricName, float $value, string $source = 'app', ?string $recordedAt = null): void
    {
        Database::connection()->prepare(
            'INSERT INTO system_metrics (uuid, metric_name, metric_value, source, recorded_at)
             VALUES (:uuid, :name, :value, :source, :recorded_at)'
        )->execute([
            'uuid' => uuid(),
            'name' => $metricName,
            'value' => $value,
            'source' => $source,
            'recorded_at' => $recordedAt ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Latest value for a metric.
     */
    public static function latest(string $metricName): ?float
    {
        $stmt = Database::connection()->prepare(
            'SELECT metric_value FROM system_metrics WHERE metric_name = :name ORDER BY recorded_at DESC LIMIT 1'
        );
        $stmt->execute(['name' => $metricName]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (float) $value;
    }

    /**
     * @return array<string, float> recorded_at => value
     */
    public static function series(string $metricName, string $from, string $to, int $limit = 500): array
    {
        $limit = max(1, min($limit, 2000));
        $stmt = Database::connection()->prepare(
            'SELECT recorded_at, metric_value FROM system_metrics
             WHERE metric_name = :name AND recorded_at BETWEEN :from AND :to
             ORDER BY recorded_at ASC LIMIT :limit'
        );
        $stmt->bindValue('name', $metricName);
        $stmt->bindValue('from', $from);
        $stmt->bindValue('to', $to);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['recorded_at']] = (float) $row['metric_value'];
        }
        return $out;
    }

    /**
     * Aggregate over a window: avg/max/count per metric name.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function aggregates(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT metric_name, source,
                    ROUND(AVG(metric_value), 4) AS avg_value,
                    ROUND(MAX(metric_value), 4) AS max_value,
                    COUNT(*) AS samples
             FROM system_metrics
             WHERE recorded_at BETWEEN :from AND :to
             GROUP BY metric_name, source
             ORDER BY metric_name ASC'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        return $stmt->fetchAll();
    }

    /**
     * Purge metrics older than N days (retention).
     */
    public static function purgeOlderThan(int $days): int
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM system_metrics WHERE recorded_at < DATE_SUB(NOW(), INTERVAL :days DAY)'
        );
        $stmt->bindValue('days', $days, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }
}
