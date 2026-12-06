<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIUsage;

/**
 * Token + usage management for the AIE.
 *
 * Tracks every model call, enforces the per-pair hourly rate limit and
 * provides lightweight token estimation (no external tokenizer needed).
 */
final class AIUsageService
{
    /**
     * Estimated token count for a text blob. Rough heuristic: ~4 chars per
     * token for Latin text; CJK/emoji-heavy text costs more.
     */
    public static function estimateTokens(string $text): int
    {
        if ($text === '') {
            return 0;
        }
        $latin = preg_match_all('/[A-Za-z0-9\s.,!?;\'"()\-]/u', $text);
        $cjk = mb_strlen(preg_replace('/[A-Za-z0-9\s.,!?;\'"()\-]/u', '', $text) ?? '');
        return max(1, (int) ceil($latin / 4) + $cjk);
    }

    /**
     * Enforce the per-pair hourly request budget. Aborts with 429 when exceeded.
     */
    public static function enforceRateLimit(int $pairId): void
    {
        $limit = (int) config('ai.rate_limit.per_pair_per_hour', 60);
        $from = date('Y-m-d H:i:s', time() - 3600);
        $to = date('Y-m-d H:i:s');
        $count = AIUsage::countForPairBetween($pairId, $from, $to);
        if ($count >= $limit) {
            abort(429, 'AI request limit reached for this hour. Try again soon.', 'AI_RATE_LIMITED');
        }
    }

    public static function record(
        int $pairId,
        string $model,
        string $requestType = 'chat',
        int $tokens = 0,
        ?int $latencyMs = null
    ): void {
        AIUsage::record([
            'pair_id' => $pairId,
            'model_name' => $model,
            'request_type' => $requestType,
            'tokens_used' => max(0, $tokens),
            'latency_ms' => $latencyMs,
        ]);

        // Phase 15 — mirror into the ops/cost log (ai_usage_logs).
        try {
            \Emberlyn\Models\AIUsageLog::record([
                'couple_id' => $pairId,
                'feature' => in_array($requestType, (array) config('aiops.features', ['chat']), true) ? $requestType : 'chat',
                'model_name' => $model,
                'tokens_used' => max(0, $tokens),
                'cost' => \Emberlyn\Services\AIOpsService::costForRequest($model, max(0, $tokens)),
                'response_time' => $latencyMs,
                'status' => 'success',
            ]);
        } catch (\Throwable $e) {
            // Ops log must never break the AI request path.
        }
    }

    /**
     * Aggregate usage summary for the analytics endpoint.
     *
     * @return array{total_requests: int, total_tokens: int, today_requests: int, today_tokens: int, by_model: array<int, array{model_name: string, requests: int, tokens: int}>}
     */
    public static function summary(int $pairId): array
    {
        $from = date('Y-m-d 00:00:00');
        $to = date('Y-m-d 23:59:59');
        return [
            'total_requests' => AIUsage::countForPairBetween($pairId, '1970-01-01 00:00:00', $to),
            'total_tokens' => AIUsage::sumTokensForPairBetween($pairId, '1970-01-01 00:00:00', $to),
            'today_requests' => AIUsage::countForPairBetween($pairId, $from, $to),
            'today_tokens' => AIUsage::sumTokensForPairBetween($pairId, $from, $to),
            'by_model' => AIUsage::summaryForPair($pairId),
        ];
    }
}
