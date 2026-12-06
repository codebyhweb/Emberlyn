<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AnalyticsCohort;
use Emberlyn\Models\AnalyticsRetention;

/**
 * Phase 13 — Cohort analysis: define cohorts, compute member sets, and
 * track retention / engagement / monetization per cohort.
 */
final class CohortAnalysisService
{
    /**
     * Create (or fetch) a monthly registration cohort for a given month.
     */
    public static function ensureMonthlyCohort(string $month): array
    {
        $date = $month . '-01';
        $name = 'Registered ' . $month;
        $existing = AnalyticsCohort::findByUnique($name, $date);
        if ($existing !== null) {
            return $existing;
        }
        return AnalyticsCohort::create($name, $date, 'registration', ['period' => 'monthly']);
    }

    /**
     * Create a plan cohort: couples subscribed to a plan at a snapshot date.
     */
    public static function createPlanCohort(string $planCode, string $date): array
    {
        $name = 'Plan ' . $planCode . ' ' . $date;
        $existing = AnalyticsCohort::findByUnique($name, $date);
        if ($existing !== null) {
            return $existing;
        }
        return AnalyticsCohort::create($name, $date, 'plan', ['plan' => $planCode]);
    }

    /**
     * Distinct user ids belonging to a cohort (based on cohort type).
     *
     * @return array<int, int>
     */
    public static function memberUserIds(array $cohort): array
    {
        $type = $cohort['cohort_type'];
        $date = $cohort['cohort_date'];
        $meta = $cohort['metadata'] ?? [];

        if ($type === 'plan') {
            $plan = (string) ($meta['plan'] ?? 'premium');
            $stmt = Database::connection()->prepare(
                'SELECT DISTINCT u.id
                 FROM subscriptions s
                 JOIN subscription_plans p ON p.id = s.plan_id
                 JOIN pairs pa ON pa.id = s.couple_id
                 JOIN users u ON u.id IN (pa.user_a_id, pa.user_b_id)
                 WHERE p.code = :plan AND s.status = "active" AND s.expires_at >= :date'
            );
            $stmt->execute(['plan' => $plan, 'date' => $date]);
        } else {
            // registration: users created within the cohort month.
            $start = $date . ' 00:00:00';
            $end = date('Y-m-t', strtotime($date)) . ' 23:59:59';
            $stmt = Database::connection()->prepare(
                'SELECT id FROM users WHERE created_at BETWEEN :start AND :end'
            );
            $stmt->execute(['start' => $start, 'end' => $end]);
        }
        return array_map(static fn (array $r) => (int) $r['id'], $stmt->fetchAll());
    }

    /**
     * Cohort table: each cohort + retention curve + engagement + monetization.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cohortTable(?string $type = null, int $limit = 100): array
    {
        $cohorts = AnalyticsCohort::all($type, $limit);
        $out = [];
        foreach ($cohorts as $cohort) {
            $curve = AnalyticsRetention::curveForCohort((int) $cohort['id']);
            $out[] = [
                'cohort' => $cohort,
                'retention_curve' => $curve,
                'members' => count(self::memberUserIds($cohort)),
                'engagement' => self::cohortEngagement($cohort),
                'monetization' => self::cohortMonetization($cohort),
            ];
        }
        return $out;
    }

    /**
     * Engagement summary for a cohort (avg events/user over first 30d).
     *
     * @return array<string, mixed>
     */
    private static function cohortEngagement(array $cohort): array
    {
        $ids = self::memberUserIds($cohort);
        if ($ids === []) {
            return ['avg_events_per_user' => 0, 'active_users' => 0];
        }
        $date = $cohort['cohort_date'];
        $from = $date . ' 00:00:00';
        $to = date('Y-m-d', strtotime($date . ' +30 days')) . ' 23:59:59';
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*), COUNT(DISTINCT user_id) FROM analytics_events
             WHERE user_id IN (' . $in . ') AND created_at BETWEEN ? AND ?'
        );
        $stmt->execute(array_merge($ids, [$from, $to]));
        $row = $stmt->fetch();
        $total = (int) $row[0];
        $active = (int) $row[1];
        $members = count($ids);
        return [
            'avg_events_per_user' => $members > 0 ? round($total / $members, 2) : 0,
            'active_users' => $active,
            'activation_rate' => $members > 0 ? round($active / $members, 4) : 0,
        ];
    }

    /**
     * Monetization summary for a cohort (revenue from cohort couples).
     *
     * @return array<string, mixed>
     */
    private static function cohortMonetization(array $cohort): array
    {
        $ids = self::memberUserIds($cohort);
        if ($ids === []) {
            return ['revenue' => 0, 'paying_couples' => 0];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(p.amount), 0) AS rev,
                    COUNT(DISTINCT p.subscription_id) AS subs
             FROM payments p
             JOIN subscriptions s ON s.id = p.subscription_id
             JOIN pairs pa ON pa.id = s.couple_id
             WHERE p.status = "completed"
               AND (pa.user_a_id IN (' . $in . ') OR pa.user_b_id IN (' . $in . '))'
        );
        $stmt->execute($ids);
        $row = $stmt->fetch();
        return [
            'revenue' => round((float) $row['rev'], 2),
            'paying_subscriptions' => (int) $row['subs'],
        ];
    }
}
