<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — AI usage logs (ops/cost view across all AI features).
 */
final class AIUsageLog
{
    public static function record(array $data): void
    {
        Database::connection()->prepare(
            'INSERT INTO ai_usage_logs
                (uuid, user_id, couple_id, feature, model_name, tokens_used, cost, response_time, status)
             VALUES (:uuid, :user_id, :couple_id, :feature, :model_name, :tokens_used, :cost, :response_time, :status)'
        )->execute([
            'uuid' => uuid(),
            'user_id' => $data['user_id'] ?? null,
            'couple_id' => $data['couple_id'] ?? null,
            'feature' => $data['feature'] ?? 'chat',
            'model_name' => $data['model_name'],
            'tokens_used' => (int) ($data['tokens_used'] ?? 0),
            'cost' => (float) ($data['cost'] ?? 0),
            'response_time' => $data['response_time'] ?? null,
            'status' => $data['status'] ?? 'success',
        ]);
    }

    /**
     * Aggregate usage over a window grouped by model.
     *
     * @return array<int, array{model_name: string, requests: int, tokens: int, cost: float, avg_response_time: float}>
     */
    public static function byModel(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT model_name, COUNT(*) AS requests, COALESCE(SUM(tokens_used), 0) AS tokens,
                    COALESCE(SUM(cost), 0) AS cost, COALESCE(AVG(response_time), 0) AS avg_response_time
             FROM ai_usage_logs
             WHERE created_at BETWEEN :from AND :to
             GROUP BY model_name ORDER BY cost DESC'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        return array_map(static function (array $r): array {
            return [
                'model_name' => $r['model_name'],
                'requests' => (int) $r['requests'],
                'tokens' => (int) $r['tokens'],
                'cost' => (float) $r['cost'],
                'avg_response_time' => (float) $r['avg_response_time'],
            ];
        }, $stmt->fetchAll());
    }

    /**
     * Aggregate usage by feature over a window.
     *
     * @return array<int, array{feature: string, requests: int, cost: float}>
     */
    public static function byFeature(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT feature, COUNT(*) AS requests, COALESCE(SUM(cost), 0) AS cost
             FROM ai_usage_logs
             WHERE created_at BETWEEN :from AND :to
             GROUP BY feature ORDER BY cost DESC'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        return $stmt->fetchAll();
    }

    /**
     * Daily cost series: date => cost.
     *
     * @return array<string, float>
     */
    public static function dailyCost(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DATE(created_at) AS d, COALESCE(SUM(cost), 0) AS cost
             FROM ai_usage_logs
             WHERE created_at BETWEEN :from AND :to
             GROUP BY DATE(created_at) ORDER BY d ASC'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['d']] = (float) $row['cost'];
        }
        return $out;
    }

    public static function totals(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS requests, COALESCE(SUM(tokens_used), 0) AS tokens,
                    COALESCE(SUM(cost), 0) AS cost, COALESCE(AVG(response_time), 0) AS avg_response_time
             FROM ai_usage_logs WHERE created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        $row = $stmt->fetch();
        return [
            'requests' => (int) ($row['requests'] ?? 0),
            'tokens' => (int) ($row['tokens'] ?? 0),
            'cost' => (float) ($row['cost'] ?? 0),
            'avg_response_time' => (float) ($row['avg_response_time'] ?? 0),
        ];
    }

    public static function errorCountSince(string $since): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_usage_logs WHERE status IN ('error','timeout') AND created_at >= :since"
        );
        $stmt->execute(['since' => $since]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Total spend for a couple (all time).
     */
    public static function costForCouple(int $coupleId): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(cost), 0) FROM ai_usage_logs WHERE couple_id = :couple_id'
        );
        $stmt->execute(['couple_id' => $coupleId]);
        return (float) $stmt->fetchColumn();
    }
}
