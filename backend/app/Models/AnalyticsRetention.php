<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Retention curve points per cohort.
 */
final class AnalyticsRetention
{
    public static function upsert(int $cohortId, int $dayN, int $cohortSize, int $retained, float $rate): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_retention (cohort_id, day_n, cohort_size, retained, retention_rate)
             VALUES (:cohort_id, :day_n, :cohort_size, :retained, :rate)
             ON DUPLICATE KEY UPDATE cohort_size = VALUES(cohort_size), retained = VALUES(retained), retention_rate = VALUES(retention_rate)'
        );
        $stmt->execute([
            'cohort_id' => $cohortId,
            'day_n' => $dayN,
            'cohort_size' => $cohortSize,
            'retained' => $retained,
            'rate' => $rate,
        ]);
    }

    /**
     * All curve points for a cohort: day_n => rate.
     *
     * @return array<int, float>
     */
    public static function curveForCohort(int $cohortId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT day_n, retention_rate FROM analytics_retention WHERE cohort_id = :cohort_id ORDER BY day_n ASC'
        );
        $stmt->execute(['cohort_id' => $cohortId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['day_n']] = (float) $row['retention_rate'];
        }
        return $out;
    }

    /**
     * Cohort-table: cohort_id => [day_n => retention_rate].
     *
     * @return array<int, array<int, float>>
     */
    public static function heatmap(int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT r.cohort_id, r.day_n, r.retention_rate
             FROM analytics_retention r
             JOIN (SELECT DISTINCT cohort_id FROM analytics_retention ORDER BY cohort_id DESC LIMIT :limit) c ON c.cohort_id = r.cohort_id
             ORDER BY r.cohort_id ASC, r.day_n ASC'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['cohort_id']][(int) $row['day_n']] = (float) $row['retention_rate'];
        }
        return $out;
    }

    /**
     * Retention value for a specific day across all cohorts (recent first).
     *
     * @return array<int, array{cohort_id: int, day_n: int, rate: float}>
     */
    public static function atDay(int $dayN, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT cohort_id, day_n, retention_rate FROM analytics_retention
             WHERE day_n = :day_n ORDER BY cohort_id DESC LIMIT :limit'
        );
        $stmt->bindValue('day_n', $dayN, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static function (array $r): array {
            return [
                'cohort_id' => (int) $r['cohort_id'],
                'day_n' => (int) $r['day_n'],
                'rate' => (float) $r['retention_rate'],
            ];
        }, $stmt->fetchAll());
    }
}
