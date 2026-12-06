<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Analytics session (device/os/version/country + duration).
 */
final class AnalyticsSession
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_sessions
                (uuid, user_id, couple_id, started_at, ended_at, duration_seconds, device, os, app_version, country_code)
             VALUES (:uuid, :user_id, :couple_id, :started_at, :ended_at, :duration_seconds, :device, :os, :app_version, :country_code)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $data['user_id'] ?? null,
            'couple_id' => $data['couple_id'] ?? null,
            'started_at' => $data['started_at'],
            'ended_at' => $data['ended_at'] ?? null,
            'duration_seconds' => (int) ($data['duration_seconds'] ?? 0),
            'device' => $data['device'] ?? null,
            'os' => $data['os'] ?? null,
            'app_version' => $data['app_version'] ?? null,
            'country_code' => $data['country_code'] ?? null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM analytics_sessions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function end(int $id, string $endedAt, int $durationSeconds): void
    {
        Database::connection()->prepare(
            'UPDATE analytics_sessions SET ended_at = :ended_at, duration_seconds = :duration_seconds WHERE id = :id'
        )->execute(['id' => $id, 'ended_at' => $endedAt, 'duration_seconds' => $durationSeconds]);
    }

    /**
     * @return array<string, int> date => sessions
     */
    public static function series(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DATE(started_at) AS d, COUNT(*) AS total
             FROM analytics_sessions
             WHERE started_at BETWEEN :from AND :to
             GROUP BY DATE(started_at) ORDER BY d ASC'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['d']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Average session duration (seconds) over a window.
     */
    public static function avgDurationBetween(string $from, string $to): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(AVG(duration_seconds), 0)
             FROM analytics_sessions
             WHERE duration_seconds > 0 AND started_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        return (float) $stmt->fetchColumn();
    }

    /**
     * Distinct users with ≥1 session in a window (DAU-ish for sessions).
     */
    public static function distinctUsersBetween(string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT user_id) FROM analytics_sessions
             WHERE user_id IS NOT NULL AND started_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Breakdown by column (device|os|app_version|country_code).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function breakdown(string $column, string $from, string $to, int $limit = 20): array
    {
        $column = in_array($column, ['device', 'os', 'app_version', 'country_code'], true) ? $column : 'os';
        $limit = max(1, min($limit, 100));
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(NULLIF(" . $column . ", ''), 'unknown') AS label, COUNT(*) AS total
             FROM analytics_sessions
             WHERE started_at BETWEEN :from AND :to
             GROUP BY label ORDER BY total DESC LIMIT :limit"
        );
        $stmt->bindValue('from', $from . ' 00:00:00');
        $stmt->bindValue('to', $to . ' 23:59:59');
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
