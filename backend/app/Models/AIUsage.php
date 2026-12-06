<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — AI usage ledger: model, tokens, latency per request.
 * Drives rate limiting, cost/token analytics and future premium tiers.
 */
final class AIUsage
{
    public static function record(array $data): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO ai_usage (uuid, pair_id, model_name, request_type, tokens_used, latency_ms)
             VALUES (:uuid, :pair_id, :model_name, :request_type, :tokens_used, :latency_ms)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'model_name' => $data['model_name'],
            'request_type' => $data['request_type'] ?? 'chat',
            'tokens_used' => (int) ($data['tokens_used'] ?? 0),
            'latency_ms' => $data['latency_ms'] ?? null,
        ]);
    }

    /**
     * Number of AI requests for a pair within a window (rate limiting).
     */
    public static function countForPairBetween(int $pairId, string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) AS total FROM ai_usage WHERE pair_id = :pair_id AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Total tokens used by a pair within a window.
     */
    public static function sumTokensForPairBetween(int $pairId, string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(tokens_used), 0) AS total FROM ai_usage WHERE pair_id = :pair_id AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recentForPair(int $pairId, int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_usage WHERE pair_id = :pair_id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue('pair_id', $pairId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Per-model totals for a pair, used by the token/usage analytics screen.
     *
     * @return array<int, array{model_name: string, requests: int, tokens: int}>
     */
    public static function summaryForPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT model_name, COUNT(*) AS requests, COALESCE(SUM(tokens_used), 0) AS tokens
             FROM ai_usage WHERE pair_id = :pair_id GROUP BY model_name ORDER BY tokens DESC'
        );
        $stmt->execute(['pair_id' => $pairId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'model_name' => $row['model_name'],
                'requests' => (int) $row['requests'],
                'tokens' => (int) $row['tokens'],
            ];
        }
        return $out;
    }
}
