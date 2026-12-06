<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIUsageLog;
use Emberlyn\Models\QueueJob;
use Emberlyn\Models\SystemLog;
use Emberlyn\Models\SystemMetric;

/**
 * Phase 15 — Alerting engine: evaluates threshold rules, records alerts as
 * system log critical entries + system metrics, and (for SEV1/SEV2) can
 * auto-create incidents.
 */
final class AlertService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function evaluateAll(bool $autoIncident = true): array
    {
        $alerts = [];
        $thresholds = (array) config('monitoring.alert_thresholds', []);

        // Error rate.
        $errorRate = SystemMetric::latest('error_rate') ?? self::computeErrorRate();
        if ($errorRate > (float) ($thresholds['error_rate'] ?? 0.05)) {
            $alerts[] = self::fire('system_down', 'High error rate', 'error_rate', $errorRate, 'critical');
        }

        // API latency (placeholder — captured by app instrumentation).
        $apiLatency = SystemMetric::latest('api_latency_ms') ?? 0;
        if ($apiLatency > (int) ($thresholds['api_latency_ms'] ?? 800)) {
            $alerts[] = self::fire('api_latency', 'High API latency', 'api_latency_ms', $apiLatency, 'warning');
        }

        // AI latency + failure spike.
        $aiLatency = self::latestAiLatency();
        if ($aiLatency > (int) ($thresholds['ai_latency_ms'] ?? 30000)) {
            $alerts[] = self::fire('ai_latency', 'Slow AI responses', 'ai_latency_ms', $aiLatency, 'warning');
        }
        $since = date('Y-m-d H:i:s', time() - 600);
        $aiErrors = AIUsageLog::errorCountSince($since);
        if ($aiErrors >= 10) {
            $alerts[] = self::fire('ai_failure_spike', 'AI failure spike', 'ai_error_count', $aiErrors, 'critical');
        }

        // Queue backlog.
        $backlog = (int) (QueueJob::summary()['backlog'] ?? 0);
        if ($backlog > (int) ($thresholds['queue_backlog'] ?? 500)) {
            $alerts[] = self::fire('queue_backlog', 'Queue backlog high', 'queue_backlog', $backlog, 'warning');
        }

        // Payment failure spike (payment logs).
        $payErrors = self::paymentErrorCountSince($since);
        if ($payErrors >= 10) {
            $alerts[] = self::fire('payment_failure_spike', 'Payment failure spike', 'payment_error_count', $payErrors, 'critical');
        }

        // Infrastructure.
        $cpu = SystemMetric::latest('cpu_usage') ?? 0;
        if ($cpu > (float) ($thresholds['cpu_usage'] ?? 0.8)) {
            $alerts[] = self::fire('cpu_high', 'High CPU usage', 'cpu_usage', $cpu, 'warning');
        }
        $mem = SystemMetric::latest('memory_usage') ?? 0;
        if ($mem > (float) ($thresholds['memory_usage'] ?? 0.85)) {
            $alerts[] = self::fire('memory_high', 'High memory usage', 'memory_usage', $mem, 'warning');
        }

        // Auto-create incidents for critical alerts.
        if ($autoIncident) {
            foreach ($alerts as $alert) {
                if ($alert['severity'] === 'critical') {
                    IncidentService::fromAlert('SEV2', $alert['title'], $alert['description'], ['metric' => $alert['metric'], 'value' => $alert['value']]);
                }
            }
        }

        return $alerts;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recent(int $limit = 50): array
    {
        $since = date('Y-m-d H:i:s', time() - 24 * 3600);
        $logs = SystemLog::list('app', 'critical', 20, 0);
        // Combine critical logs + alert metrics for the dashboard.
        $out = [];
        foreach ($logs['items'] as $log) {
            $context = json_decode((string) $log['context_json'], true);
            if (is_array($context) && isset($context['alert'])) {
                $out[] = [
                    'id' => (int) $log['id'],
                    'title' => $log['message'],
                    'severity' => $log['level'] === 'critical' ? 'critical' : 'warning',
                    'metric' => $context['alert']['metric'] ?? null,
                    'value' => $context['alert']['value'] ?? null,
                    'created_at' => $log['created_at'],
                ];
            }
        }
        return array_slice($out, 0, $limit);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    private static function fire(string $metric, string $title, string $metricKey, float $value, string $severity): array
    {
        SystemLog::write('app', $severity === 'critical' ? 'critical' : 'warning', $title . ' — ' . $metricKey . ' = ' . round($value, 4), null, [
            'alert' => ['metric' => $metricKey, 'value' => $value],
        ]);
        SystemMetric::record('alert.' . $metric, 1, 'app');
        return [
            'metric' => $metricKey,
            'title' => $title,
            'value' => round($value, 4),
            'severity' => $severity,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    private static function computeErrorRate(): float
    {
        $since = date('Y-m-d H:i:s', time() - 900);
        $counts = SystemLog::errorCountsSince($since);
        $errors = (int) $counts['error'] + (int) $counts['critical'];
        return $errors / 100;
    }

    private static function latestAiLatency(): float
    {
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT COALESCE(AVG(response_time), 0) FROM ai_usage_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );
        $stmt->execute();
        return (float) $stmt->fetchColumn();
    }

    private static function paymentErrorCountSince(string $since): int
    {
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            "SELECT COUNT(*) FROM system_logs WHERE log_type = 'payment' AND level = 'error' AND created_at >= :since"
        );
        $stmt->execute(['since' => $since]);
        return (int) $stmt->fetchColumn();
    }
}
