<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AnalyticsDailyMetric;
use Emberlyn\Models\AnalyticsPeriodMetric;
use Emberlyn\Models\AnalyticsSession;
use Emberlyn\Models\Payment;

/**
 * Phase 13 — Metrics aggregation & business intelligence math.
 *
 * Pure computation (plus light DB reads) that powers the executive, product,
 * user, revenue and retention dashboards. All heavy lifting is done against
 * the Phase 10 daily metrics table and raw events/sessions/payments.
 */
final class MetricsAggregationService
{
    /* ------------------------------------------------------------------ */
    /* Executive metrics                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Headline growth + engagement metrics.
     *
     * @return array<string, mixed>
     */
    public static function executive(string $date): array
    {
        $db = Database::connection();
        $from = date('Y-m-d', strtotime($date . ' -29 days'));

        $totalUsers = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $totalCouples = (int) $db->query('SELECT COUNT(*) FROM pairs WHERE status = "accepted"')->fetchColumn();

        $dau = AnalyticsDailyMetric::get('dau', $date);
        $wau = AnalyticsDailyMetric::get('wcu', $date);
        $mau = AnalyticsDailyMetric::get('mcu', $date);
        $activeCouples = AnalyticsDailyMetric::get('active_couples', $date);
        $newRegistrations = AnalyticsDailyMetric::get('registrations', $date);

        $mrr = self::mrr();
        $arr = self::arr();

        $revenueToday = AnalyticsDailyMetric::get('revenue', $date);
        $revenueYesterday = AnalyticsDailyMetric::get('revenue', date('Y-m-d', strtotime($date . ' -1 day')));
        $revenueGrowth = $revenueYesterday > 0 ? (($revenueToday - $revenueYesterday) / $revenueYesterday) : 0;

        $d7 = self::retentionSnapshot(7, $date);

        return [
            'date' => $date,
            'growth' => [
                'total_users' => $totalUsers,
                'total_couples' => $totalCouples,
                'active_couples' => $activeCouples,
                'new_registrations' => $newRegistrations,
            ],
            'revenue' => [
                'mrr' => round($mrr, 2),
                'arr' => round($arr, 2),
                'revenue_today' => $revenueToday,
                'revenue_growth' => round($revenueGrowth, 4),
            ],
            'engagement' => [
                'dau' => $dau,
                'wau' => $wau,
                'mau' => $mau,
                'stickiness' => $mau > 0 ? round($dau / $mau, 4) : 0,
            ],
            'retention' => [
                'd1' => self::retentionSnapshot(1, $date),
                'd7' => $d7,
                'd30' => self::retentionSnapshot(30, $date),
                'd90' => self::retentionSnapshot(90, $date),
            ],
            'period_days' => 30,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Revenue analytics                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Monthly recurring revenue from active subscriptions (sum of plan prices).
     */
    public static function mrr(): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(p.monthly_price), 0)
             FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.status IN ("active", "trialing") AND s.expires_at >= CURDATE()'
        );
        $stmt->execute();
        return (float) $stmt->fetchColumn();
    }

    public static function arr(): float
    {
        return self::mrr() * 12;
    }

    /**
     * Average revenue per user (MRR / active users).
     */
    public static function arpu(int $activeUsers = 0): float
    {
        if ($activeUsers <= 0) {
            $activeUsers = AnalyticsDailyMetric::get('mcu', date('Y-m-d'));
        }
        $mrr = self::mrr();
        return $activeUsers > 0 ? $mrr / $activeUsers : 0;
    }

    /**
     * Approximate lifetime value: ARPU / monthly churn.
     */
    public static function ltv(int $activeUsers = 0): float
    {
        $churn = self::churnRate();
        if ($churn <= 0) {
            return 0;
        }
        return self::arpu($activeUsers) / $churn;
    }

    /**
     * Monthly churn: cancellations + expirations vs active base.
     */
    public static function churnRate(string $month = ''): float
    {
        $month = $month !== '' ? $month : date('Y-m');
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM subscriptions
             WHERE status IN ("cancelled", "expired") AND updated_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $monthStart . ' 00:00:00', 'to' => $monthEnd . ' 23:59:59']);
        $lost = (int) $stmt->fetchColumn();

        $base = self::mrr();
        if ($base <= 0) {
            return 0;
        }
        $monthlyBase = Database::connection()->prepare(
            'SELECT COUNT(*) FROM subscriptions WHERE status IN ("active", "trialing")'
        );
        $monthlyBase->execute();
        $count = (int) $monthlyBase->fetchColumn();
        if ($count <= 0) {
            return 0;
        }
        return $lost / $count;
    }

    /**
     * Trial → paid conversion rate.
     */
    public static function conversionRate(): float
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(DISTINCT couple_id) FROM subscriptions WHERE status = 'active'"
        );
        $stmt->execute();
        $paid = (int) $stmt->fetchColumn();

        $all = (int) Database::connection()->query(
            "SELECT COUNT(DISTINCT couple_id) FROM subscriptions WHERE status IN ('active','trialing','expired','cancelled')"
        )->fetchColumn();

        return $all > 0 ? $paid / $all : 0;
    }

    /**
     * Refund rate: refunded payments / completed payments (latest 90d).
     */
    public static function refundRate(): float
    {
        $since = date('Y-m-d', strtotime('-90 days')) . ' 00:00:00';
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM payments WHERE status = "completed" AND created_at >= :since'
        );
        $stmt->execute(['since' => $since]);
        $completed = (int) $stmt->fetchColumn();

        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM payments WHERE status = "refunded" AND created_at >= :since'
        );
        $stmt->execute(['since' => $since]);
        $refunded = (int) $stmt->fetchColumn();

        return $completed > 0 ? $refunded / $completed : 0;
    }

    /**
     * Full revenue dashboard payload.
     *
     * @return array<string, mixed>
     */
    public static function revenueOverview(): array
    {
        $activeUsers = AnalyticsDailyMetric::get('mcu', date('Y-m-d'));
        $churn = self::churnRate();
        return [
            'mrr' => round(self::mrr(), 2),
            'arr' => round(self::arr(), 2),
            'arpu' => round(self::arpu($activeUsers), 2),
            'ltv' => round(self::ltv($activeUsers), 2),
            'churn_rate' => round($churn, 4),
            'conversion_rate' => round(self::conversionRate(), 4),
            'refund_rate' => round(self::refundRate(), 4),
            'revenue_growth' => round(self::revenueGrowthRate(), 4),
            'mrr_series' => self::mrrSeries(),
            'arr_series' => self::arrSeries(),
            'monthly_revenue' => self::monthlyComparisons(),
        ];
    }

    public static function revenueGrowthRate(): float
    {
        $now = self::mrr();
        $prevStmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(p.monthly_price), 0)
             FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.status IN ('active','trialing') AND s.expires_at >= CURDATE()
               AND s.created_at < DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
        );
        $prevStmt->execute();
        $prev = (float) $prevStmt->fetchColumn();
        return $prev > 0 ? (($now - $prev) / $prev) : 0;
    }

    /**
     * @return array<string, float>
     */
    public static function mrrSeries(int $months = 12): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $month = date('Y-m', strtotime('-' . $i . ' months'));
            $out[$month] = round(self::mrrForMonth($month), 2);
        }
        return $out;
    }

    /**
     * @return array<string, float>
     */
    public static function arrSeries(int $years = 3): array
    {
        $out = [];
        for ($i = $years - 1; $i >= 0; $i--) {
            $year = (int) date('Y') - $i;
            $out[(string) $year] = round(self::mrrForMonth($year . '-12') * 12, 2);
        }
        return $out;
    }

    private static function mrrForMonth(string $month): float
    {
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(p.monthly_price), 0)
             FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.status IN ("active", "trialing")
               AND s.created_at <= :end AND s.expires_at >= :start'
        );
        $stmt->execute(['start' => $monthStart, 'end' => $monthEnd . ' 23:59:59']);
        return (float) $stmt->fetchColumn();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function monthlyComparisons(int $months = 12): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $month = date('Y-m', strtotime('-' . $i . ' months'));
            $stmt = Database::connection()->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE status = "completed" AND created_at BETWEEN :from AND :to'
            );
            $from = $month . '-01 00:00:00';
            $to = date('Y-m-t', strtotime($month)) . ' 23:59:59';
            $stmt->execute(['from' => $from, 'to' => $to]);
            $out[] = ['month' => $month, 'revenue' => round((float) $stmt->fetchColumn(), 2)];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Product analytics                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Feature usage over a window: module => count (sum of its events).
     *
     * @return array<string, int>
     */
    public static function featureUsage(string $from, string $to): array
    {
        $groups = (array) config('analytics.feature_groups', []);
        $out = [];
        foreach ($groups as $module => $events) {
            $in = implode(',', array_fill(0, count($events), '?'));
            $stmt = Database::connection()->prepare(
                'SELECT COUNT(*) FROM analytics_events WHERE event_name IN (' . $in . ') AND created_at BETWEEN ? AND ?'
            );
            $stmt->execute(array_merge($events, [$from . ' 00:00:00', $to . ' 23:59:59']));
            $out[$module] = (int) $stmt->fetchColumn();
        }
        return $out;
    }

    /**
     * Activation funnel: sequential conversion rates.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function funnel(string $from, string $to): array
    {
        $steps = (array) config('analytics.funnel', []);
        $db = Database::connection();
        $results = [];
        $prev = null;
        foreach ($steps as $event) {
            $stmt = $db->prepare(
                'SELECT COUNT(DISTINCT user_id) FROM analytics_events
                 WHERE event_name = :event AND user_id IS NOT NULL AND created_at BETWEEN :from AND :to'
            );
            $stmt->execute(['event' => $event, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
            $users = (int) $stmt->fetchColumn();
            $conversion = $prev !== null && $prev > 0 ? $users / $prev : null;
            $results[] = [
                'step' => $event,
                'users' => $users,
                'conversion' => $conversion !== null ? round($conversion, 4) : null,
            ];
            $prev = $users;
        }
        return $results;
    }

    /**
     * Engagement metrics: sessions/day + average session duration.
     *
     * @return array<string, mixed>
     */
    public static function engagement(string $from, string $to): array
    {
        return [
            'sessions' => AnalyticsSession::series($from, $to),
            'avg_session_duration' => round(AnalyticsSession::avgDurationBetween($from, $to), 1),
            'active_users' => AnalyticsSession::distinctUsersBetween($from, $to),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* User analytics                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    public static function userAnalytics(string $from, string $to): array
    {
        return [
            'growth_series' => self::userGrowthSeries($from, $to),
            'active_series' => AnalyticsDailyMetric::series('dau', $from, $to),
            'geographic' => AnalyticsSession::breakdown('country_code', $from, $to),
            'devices' => AnalyticsSession::breakdown('device', $from, $to),
            'os' => AnalyticsSession::breakdown('os', $from, $to),
            'versions' => AnalyticsSession::breakdown('app_version', $from, $to),
            'total_users' => (int) Database::connection()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        ];
    }

    /**
     * @return array<string, int> date => new users
     */
    public static function userGrowthSeries(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DATE(created_at) AS d, COUNT(*) AS total
             FROM users
             WHERE created_at BETWEEN :from AND :to
             GROUP BY DATE(created_at) ORDER BY d ASC'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['d']] = (int) $row['total'];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Period rollups (scheduled aggregation)                              */
    /* ------------------------------------------------------------------ */

    /**
     * Roll a daily metric up into period aggregates for a date range.
     * period_type: weekly | monthly | quarterly | annual.
     */
    public static function rollupDailyMetric(string $metricName, string $periodType, string $from, string $to): void
    {
        $series = AnalyticsDailyMetric::series($metricName, $from, $to);
        $buckets = self::bucketize($periodType, $series);
        foreach ($buckets as $bucket => $value) {
            [$start, $end] = explode('|', $bucket);
            AnalyticsPeriodMetric::upsert($metricName, $periodType, $start, $end, $value);
        }
    }

    /**
     * @param array<string, int> $series date => value
     * @return array<string, float> "start|end" => aggregated value
     */
    private static function bucketize(string $periodType, array $series): array
    {
        $out = [];
        foreach ($series as $date => $value) {
            switch ($periodType) {
                case 'weekly':
                    $start = date('Y-m-d', strtotime('last monday', strtotime($date)));
                    $start = $start < $date ? $start : date('Y-m-d', strtotime($date . ' -6 days'));
                    $end = date('Y-m-d', strtotime($start . ' +6 days'));
                    break;
                case 'monthly':
                    $start = date('Y-m-01', strtotime($date));
                    $end = date('Y-m-t', strtotime($date));
                    break;
                case 'quarterly':
                    $q = (int) floor(((int) date('n', strtotime($date)) - 1) / 3);
                    $start = date('Y-m-01', mktime(0, 0, 0, $q * 3 + 1, 1, (int) date('Y', strtotime($date))));
                    $end = date('Y-m-t', mktime(0, 0, 0, $q * 3 + 3, 1, (int) date('Y', strtotime($date))));
                    break;
                case 'annual':
                default:
                    $start = date('Y-01-01', strtotime($date));
                    $end = date('Y-12-31', strtotime($date));
                    break;
            }
            $key = $start . '|' . $end;
            $out[$key] = ($out[$key] ?? 0) + $value;
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Latest retention rate at a given day offset (from analytics_retention).
     */
    private static function retentionSnapshot(int $dayN, string $date): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.retention_rate
             FROM analytics_retention r
             JOIN analytics_cohorts c ON c.id = r.cohort_id
             WHERE r.day_n = :day_n AND c.cohort_date <= :date
             ORDER BY c.cohort_date DESC LIMIT 1'
        );
        $stmt->execute(['day_n' => $dayN, 'date' => $date]);
        $value = $stmt->fetchColumn();
        return $value === false ? 0 : (float) $value;
    }
}
