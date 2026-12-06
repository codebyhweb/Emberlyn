<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AIUsageLog;
use Emberlyn\Models\NotificationQueue;
use Emberlyn\Models\QueueJob;
use Emberlyn\Models\SystemLog;
use Emberlyn\Models\SystemMetric;

/**
 * Phase 15 — System monitoring: collects application, DB, queue and AI
 * metrics, snapshots infrastructure (CPU/memory/disk/network), and serves
 * the observability dashboard.
 */
final class MonitoringService
{
    /* ------------------------------------------------------------------ */
    /* Metric capture                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Capture a single metric point.
     */
    public static function record(string $metricName, float $value, string $source = 'app'): void
    {
        SystemMetric::record($metricName, $value, $source);
    }

    /**
     * Snapshot infrastructure metrics (CPU, memory, disk) into system_metrics.
     *
     * @return array<string, float>
     */
    public static function snapshotInfrastructure(): array
    {
        $metrics = [];

        // CPU: 1-min load average normalized to 0..1.
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        if (is_array($load) && $load[0] !== false) {
            $hasProc = @file_get_contents('/proc/cpuinfo') !== false;
            $cpuCount = max(1, (int) (PHP_OS_FAMILY === 'Windows' ? 1 : ($hasProc ? 4 : 1)));
            $metrics['cpu_usage'] = round(min(1, (float) $load[0] / $cpuCount), 4);
        }

        // Memory + disk (Linux /proc).
        if (PHP_OS_FAMILY !== 'Windows' && is_readable('/proc/meminfo')) {
            $mem = @file_get_contents('/proc/meminfo');
            if ($mem !== false && preg_match('/MemTotal:\s+(\d+) kB/', $mem, $mt) && preg_match('/MemAvailable:\s+(\d+) kB/', $mem, $ma)) {
                $total = (int) $mt[1];
                $avail = (int) $ma[1];
                $metrics['memory_usage'] = $total > 0 ? round(1 - ($avail / $total), 4) : 0;
            }
        }
        $free = function_exists('disk_free_space') ? @disk_free_space(BASE_PATH) : false;
        $total = function_exists('disk_total_space') ? @disk_total_space(BASE_PATH) : false;
        if ($free !== false && $total !== false && $total > 0) {
            $metrics['disk_usage'] = round(1 - ($free / $total), 4);
        }

        foreach ($metrics as $name => $value) {
            SystemMetric::record($name, $value, 'infra');
        }
        return $metrics;
    }

    /**
     * Snapshot application metrics: error rate + latency derived from logs.
     *
     * @return array<string, float>
     */
    public static function snapshotAppMetrics(): array
    {
        $since = date('Y-m-d H:i:s', time() - 900); // last 15 min
        $counts = SystemLog::errorCountsSince($since);
        $total = (int) $counts['error'] + (int) $counts['critical'];
        $errorRate = $total > 100 ? min(1, $total / 1000) : ($total / 100);
        SystemMetric::record('error_rate', $errorRate, 'app');
        SystemMetric::record('error_count_15m', $total, 'app');
        return ['error_rate' => $errorRate, 'error_count_15m' => $total];
    }

    /**
     * Snapshot queue backlog.
     */
    public static function snapshotQueueMetrics(): void
    {
        $summary = QueueJob::summary();
        SystemMetric::record('queue_backlog', $summary['backlog'], 'queue');
        SystemMetric::record('queue_failed', $summary['failed_total'], 'queue');
    }

    /**
     * Snapshot AI metrics: avg latency + error count from ai_usage_logs.
     */
    public static function snapshotAiMetrics(): void
    {
        $since = date('Y-m-d H:i:s', time() - 900);
        $errors = AIUsageLog::errorCountSince($since);
        SystemMetric::record('ai_error_count_15m', $errors, 'ai');
    }

    /* ------------------------------------------------------------------ */
    /* Dashboard reads                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Infrastructure dashboard payload.
     *
     * @return array<string, mixed>
     */
    public static function infrastructure(): array
    {
        $current = self::snapshotInfrastructure();
        $thresholds = (array) config('monitoring.alert_thresholds', []);
        $status = [];
        foreach ($current as $name => $value) {
            $threshold = (float) ($thresholds[$name] ?? 0.9);
            $status[$name] = $value <= $threshold ? 'ok' : 'degraded';
        }
        return [
            'current' => $current,
            'status' => $status,
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'os_family' => PHP_OS_FAMILY,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => (int) ini_get('max_execution_time'),
        ];
    }

    /**
     * Metrics dashboard: aggregates + latest app metrics.
     *
     * @return array<string, mixed>
     */
    public static function metrics(string $from, string $to): array
    {
        self::snapshotAppMetrics();
        self::snapshotQueueMetrics();
        self::snapshotAiMetrics();
        return [
            'aggregates' => SystemMetric::aggregates($from, $to),
            'error_rate_series' => SystemMetric::series('error_rate', $from, $to),
            'queue_backlog_series' => SystemMetric::series('queue_backlog', $from, $to),
            'cpu_usage_series' => SystemMetric::series('cpu_usage', $from, $to),
            'memory_usage_series' => SystemMetric::series('memory_usage', $from, $to),
            'disk_usage' => SystemMetric::latest('disk_usage'),
            'latest' => [
                'error_rate' => SystemMetric::latest('error_rate'),
                'queue_backlog' => SystemMetric::latest('queue_backlog'),
                'ai_error_count' => SystemMetric::latest('ai_error_count_15m'),
            ],
        ];
    }

    /**
     * Database performance metrics.
     *
     * @return array<string, mixed>
     */
    public static function database(): array
    {
        $db = Database::connection();
        $out = [];
        try {
            $stmt = $db->query('SHOW STATUS LIKE "Threads_connected"');
            $out['connections'] = (int) $stmt->fetchColumn(1);
        } catch (\Throwable $e) {
            $out['connections'] = 0;
        }
        try {
            $stmt = $db->query('SHOW STATUS LIKE "Slow_queries"');
            $out['slow_queries'] = (int) $stmt->fetchColumn(1);
        } catch (\Throwable $e) {
            $out['slow_queries'] = 0;
        }
        try {
            $out['version'] = (string) $db->query('SELECT VERSION()')->fetchColumn();
        } catch (\Throwable $e) {
            $out['version'] = 'unknown';
        }
        return $out;
    }
}
