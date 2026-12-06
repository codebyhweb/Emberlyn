<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AnalyticsDailyMetric;
use Emberlyn\Models\AnalyticsEvent;
use Emberlyn\Models\Payment;
use Emberlyn\Models\Subscription;

/**
 * Phase 10 — Product analytics engine.
 *
 * Ingests events (AnalyticsEvent), computes daily snapshots (DAU/WAU/MAU,
 * registrations, activations, pairs, retention, revenue, feature counts)
 * into analytics_daily_metrics, and serves metric series for the admin
 * dashboard and the in-app analytics screen.
 */
final class AnalyticsService
{
    /**
     * Track a product event (idempotent-ish: raw append).
     */
    public static function track(string $eventName, string $category, ?int $userId = null, ?int $coupleId = null, ?array $metadata = null): void
    {
        AnalyticsEvent::record($eventName, $category, $userId, $coupleId, $metadata);
    }

    /**
     * Compute and persist today's daily metrics snapshot.
     */
    public static function snapshotDaily(string $date): void
    {
        $today = $date . ' 00:00:00';
        $end = $date . ' 23:59:59';

        // Active users/couples.
        AnalyticsDailyMetric::upsert('dau', $date, AnalyticsEvent::distinctUsersOn($date));
        AnalyticsDailyMetric::upsert('wcu', $date, AnalyticsEvent::distinctUsersBetween(date('Y-m-d', strtotime($date . ' -6 days')), $date));
        AnalyticsDailyMetric::upsert('mcu', $date, AnalyticsEvent::distinctUsersBetween(date('Y-m-d', strtotime($date . ' -29 days')), $date));
        AnalyticsDailyMetric::upsert('active_couples', $date, AnalyticsEvent::distinctCouplesOn($date));

        // Growth events.
        AnalyticsDailyMetric::upsert('registrations', $date, AnalyticsEvent::countBetween('register', $today, $end));
        AnalyticsDailyMetric::upsert('activations', $date, AnalyticsEvent::countBetween('pair_created', $today, $end));

        // Feature usage.
        foreach ((array) config('analytics.feature_events', []) as $featureEvent) {
            AnalyticsDailyMetric::upsert(
                'feature_' . $featureEvent,
                $date,
                AnalyticsEvent::countBetween($featureEvent, $today, $end)
            );
        }

        // Revenue (completed payments).
        AnalyticsDailyMetric::upsert(
            'revenue',
            $date,
            (int) round(Payment::sumCompletedSince($today))
        );

        // Retention: users active today who were also active on the anchor day (day-30).
        AnalyticsDailyMetric::upsert('retention_d30', $date, self::retentionForDate($date, 30));
    }

    /**
     * Metric series for the admin dashboard.
     *
     * @return array<string, array<string, int>>
     */
    public static function series(array $metrics, int $days = 30): array
    {
        $from = date('Y-m-d', strtotime('-' . max(1, $days) . ' days'));
        $to = date('Y-m-d');
        $out = [];
        foreach ($metrics as $metric) {
            $out[$metric] = AnalyticsDailyMetric::series($metric, $from, $to);
        }
        return $out;
    }

    /**
     * Latest values for headline metrics.
     */
    public static function headline(string $date): array
    {
        $names = ['dau', 'wcu', 'mcu', 'active_couples', 'registrations', 'activations', 'revenue', 'retention_d30'];
        $out = [];
        foreach ($names as $name) {
            $out[$name] = AnalyticsDailyMetric::get($name, $date);
        }
        return $out;
    }

    /**
     * In-app couple analytics: per-feature counts for the last N days.
     */
    public static function coupleUsage(int $coupleId, int $days = 14): array
    {
        $since = date('Y-m-d H:i:s', strtotime('-' . max(1, $days) . ' days'));
        return [
            'since' => $since,
            'usage' => AnalyticsEvent::usageForCouple($coupleId, $since),
        ];
    }

    private static function retentionForDate(string $date, int $daysAgo): int
    {
        $anchor = date('Y-m-d', strtotime($date . ' -' . $daysAgo . ' days'));
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT a.user_id) FROM analytics_events a
             WHERE a.created_at BETWEEN :d1 AND :d2
               AND a.user_id IN (
                   SELECT DISTINCT user_id FROM analytics_events
                   WHERE created_at BETWEEN :a1 AND :a2 AND user_id IS NOT NULL
               )'
        );
        $stmt->execute([
            'd1' => $date . ' 00:00:00',
            'd2' => $date . ' 23:59:59',
            'a1' => $anchor . ' 00:00:00',
            'a2' => $anchor . ' 23:59:59',
        ]);
        return (int) $stmt->fetchColumn();
    }
}
