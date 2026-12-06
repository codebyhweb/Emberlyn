<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AnalyticsCohort;
use Emberlyn\Models\AnalyticsRetention;

/**
 * Phase 13 — Retention engine.
 *
 * Computes day-N retention curves per cohort from the raw event stream and
 * persists them into analytics_retention for fast dashboard reads. Supports
 * D1/D7/D30/D90 reporting, retention curves, and heatmaps.
 */
final class RetentionEngineService
{
    /**
     * Recompute retention for a single cohort (registration or plan).
     *
     * @param array<int> $memberIds optional precomputed member set
     */
    public static function computeForCohort(array $cohort, ?array $memberIds = null, int $maxDays = 90): array
    {
        $cohortId = (int) $cohort['id'];
        $ids = $memberIds ?? CohortAnalysisService::memberUserIds($cohort);
        $cohortSize = count($ids);
        $baseDate = $cohort['cohort_date'];

        $db = Database::connection();
        $in = $ids === [] ? 'NULL' : implode(',', array_fill(0, count($ids), '?'));

        // day 0 = cohort start (the cohort date itself).
        $day0 = self::countActiveUsers($db, $ids, $in, $baseDate, 0);
        AnalyticsRetention::upsert($cohortId, 0, $cohortSize, $day0, $cohortSize > 0 ? $day0 / $cohortSize : 0);

        $curve = [];
        for ($d = 1; $d <= $maxDays; $d++) {
            $active = self::countActiveUsers($db, $ids, $in, $baseDate, $d);
            $rate = $cohortSize > 0 ? $active / $cohortSize : 0;
            AnalyticsRetention::upsert($cohortId, $d, $cohortSize, $active, $rate);
            $curve[$d] = round($rate, 4);
        }

        return [
            'cohort_id' => $cohortId,
            'cohort_name' => $cohort['cohort_name'],
            'cohort_date' => $baseDate,
            'cohort_size' => $cohortSize,
            'day_0' => $day0,
            'curve' => $curve,
        ];
    }

    /**
     * Recompute all monthly registration cohorts (and plan cohorts) for the
     * last N months. Returns per-cohort results.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recomputeAll(int $months = 12, int $maxDays = 90): array
    {
        $results = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $month = date('Y-m', strtotime('-' . $i . ' months'));
            $cohort = CohortAnalysisService::ensureMonthlyCohort($month);
            $results[] = self::computeForCohort($cohort, null, $maxDays);
        }
        return $results;
    }

    /**
     * Retention payload for the dashboard: curves per cohort + heatmap.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $limit = 60): array
    {
        $cohorts = AnalyticsCohort::all(null, $limit);
        $curves = [];
        foreach ($cohorts as $cohort) {
            $curves[] = [
                'cohort_id' => (int) $cohort['id'],
                'cohort_name' => $cohort['cohort_name'],
                'cohort_date' => $cohort['cohort_date'],
                'cohort_type' => $cohort['cohort_type'],
                'curve' => AnalyticsRetention::curveForCohort((int) $cohort['id']),
            ];
        }
        return [
            'curves' => $curves,
            'heatmap' => self::heatmap(),
            'windows' => self::windowValues($limit),
        ];
    }

    /**
     * D1/D7/D30/D90 average retention across recent cohorts.
     *
     * @return array<string, float>
     */
    public static function windowValues(int $limit = 20): array
    {
        $windows = (array) config('analytics.retention_windows', [1, 7, 30, 90]);
        $out = [];
        foreach ($windows as $w) {
            $rows = AnalyticsRetention::atDay((int) $w, $limit);
            if ($rows === []) {
                $out['d' . $w] = 0;
                continue;
            }
            $sum = 0;
            foreach ($rows as $r) {
                $sum += $r['rate'];
            }
            $out['d' . $w] = round($sum / count($rows), 4);
        }
        return $out;
    }

    /**
     * Heatmap: cohort_id => [day_n => rate] for the most recent cohorts.
     *
     * @return array<int, array<int, float>>
     */
    public static function heatmap(int $limit = 60): array
    {
        return AnalyticsRetention::heatmap($limit);
    }

    private static function countActiveUsers(\PDO $db, array $ids, string $in, string $baseDate, int $dayOffset): int
    {
        if ($ids === []) {
            return 0;
        }
        $date = date('Y-m-d', strtotime($baseDate . ' +' . $dayOffset . ' days'));
        $stmt = $db->prepare(
            'SELECT COUNT(DISTINCT user_id) FROM analytics_events
             WHERE user_id IN (' . $in . ') AND created_at BETWEEN ? AND ?'
        );
        $stmt->execute(array_merge($ids, [$date . ' 00:00:00', $date . ' 23:59:59']));
        return (int) $stmt->fetchColumn();
    }
}
