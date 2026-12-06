<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIUsageLog;
use Emberlyn\Models\QueueJob;
use Emberlyn\Models\SystemLog;
use Emberlyn\Models\SystemMetric;

/**
 * Phase 15 — System health intelligence engine.
 *
 * Produces a 0–100 overall health score plus per-subsystem scores from
 * API uptime, error rate, AI latency, queue backlog and DB performance.
 */
final class HealthScoreService
{
    /**
     * Full health payload.
     *
     * @return array<string, mixed>
     */
    public static function health(): array
    {
        $subsystems = [
            'api_uptime' => self::apiUptime(),
            'error_rate' => self::errorRate(),
            'ai_latency' => self::aiLatency(),
            'queue_backlog' => self::queueBacklog(),
            'db_performance' => self::dbPerformance(),
            'cache' => 100.0,
        ];
        $weights = (array) config('monitoring.health_weights', []);
        $score = 0.0;
        foreach ($weights as $key => $weight) {
            $score += (float) ($subsystems[$key] ?? 0) * ((float) $weight / 100);
        }
        $score = (int) round(max(0, min(100, $score)));

        return [
            'overall' => $score,
            'level' => $score >= 90 ? 'healthy' : ($score >= 70 ? 'degraded' : ($score >= 50 ? 'critical' : 'down')),
            'subsystems' => $subsystems,
            'checked_at' => date('Y-m-d H:i:s'),
            'degraded_subsystems' => array_keys(array_filter($subsystems, static fn (float $s) => $s < 70)),
        ];
    }

    /**
     * Health score only (0-100) — lightweight endpoint for the panel.
     */
    public static function score(): int
    {
        return self::health()['overall'];
    }

    private static function apiUptime(): float
    {
        // Tracked as a metric; fall back to 100 (we're serving this request).
        $value = SystemMetric::latest('api_uptime');
        if ($value === null) {
            SystemMetric::record('api_uptime', 100, 'app');
            return 100.0;
        }
        return (float) $value;
    }

    private static function errorRate(): float
    {
        $rate = SystemMetric::latest('error_rate') ?? 0;
        $threshold = (float) config('monitoring.alert_thresholds.error_rate', 0.05);
        if ($rate <= 0) {
            return 100.0;
        }
        if ($rate >= $threshold) {
            return 30.0;
        }
        return 100.0 - ($rate / $threshold) * 70;
    }

    private static function aiLatency(): float
    {
        $threshold = (int) config('monitoring.alert_thresholds.ai_latency_ms', 30000);
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT COALESCE(AVG(response_time), 0) FROM ai_usage_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );
        $stmt->execute();
        $latency = (float) $stmt->fetchColumn();
        if ($latency <= 0) {
            return 100.0;
        }
        if ($latency >= $threshold) {
            return 30.0;
        }
        return 100.0 - ($latency / $threshold) * 70;
    }

    private static function queueBacklog(): float
    {
        $backlog = (int) (QueueJob::summary()['backlog'] ?? 0);
        $threshold = (int) config('monitoring.alert_thresholds.queue_backlog', 500);
        if ($backlog <= 0) {
            return 100.0;
        }
        if ($backlog >= $threshold) {
            return 20.0;
        }
        return 100.0 - ($backlog / $threshold) * 80;
    }

    private static function dbPerformance(): float
    {
        $slow = (int) (SystemMetric::latest('db_slow_queries') ?? 0);
        $threshold = (int) config('monitoring.alert_thresholds.db_slow_queries', 20);
        if ($slow <= 0) {
            return 100.0;
        }
        if ($slow >= $threshold) {
            return 30.0;
        }
        return 100.0 - ($slow / $threshold) * 70;
    }
}
