<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIUsageLog;
use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — AI operations: usage, cost governance, model switching,
 * circuit breakers and feature-level usage caps.
 */
final class AIOpsService
{
    /**
     * Cost per request for a model (USD) from the pricing table.
     */
    public static function costForRequest(string $model, int $tokens): float
    {
        $per1k = (float) config('aiops.model_costs.' . $model, 0.001);
        return round($per1k * ($tokens / 1000), 6);
    }

    /**
     * Record a full AI usage entry (Phase 15 log + Phase 7 pair ledger).
     */
    public static function recordUsage(
        string $feature,
        string $model,
        int $tokens,
        ?int $responseTimeMs = null,
        ?int $userId = null,
        ?int $coupleId = null,
        string $status = 'success'
    ): void {
        AIUsageLog::record([
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'feature' => $feature,
            'model_name' => $model,
            'tokens_used' => $tokens,
            'cost' => self::costForRequest($model, $tokens),
            'response_time' => $responseTimeMs,
            'status' => $status,
        ]);
        if ($userId !== null && $coupleId !== null) {
            \Emberlyn\Services\AIUsageService::record($coupleId, $model, $feature, $tokens, $responseTimeMs);
        }
    }

    /**
     * AI ops dashboard payload.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(string $from, string $to): array
    {
        return [
            'totals' => AIUsageLog::totals($from, $to),
            'by_model' => AIUsageLog::byModel($from, $to),
            'by_feature' => AIUsageLog::byFeature($from, $to),
            'daily_cost' => AIUsageLog::dailyCost($from, $to),
            'feature_caps' => (array) config('aiops.feature_caps', []),
            'model_costs' => (array) config('aiops.model_costs', []),
            'current_models' => [
                'fast' => ModelRouterService::modelForTier('fast'),
                'reasoning' => ModelRouterService::modelForTier('reasoning'),
                'summary' => ModelRouterService::modelForTier('summary'),
                'planning' => ModelRouterService::modelForTier('planning'),
            ],
        ];
    }

    /**
     * Cost governance: returns recommended model switches when daily spend
     * exceeds the threshold (cost control rules).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function costRecommendations(): array
    {
        if (!(bool) config('aiops.cost_control.enabled', true)) {
            return [];
        }
        $threshold = (float) config('aiops.cost_control.daily_spend_threshold', 10.0);
        $today = date('Y-m-d');
        $daily = AIUsageLog::dailyCost($today . ' 00:00:00', $today . ' 23:59:59');
        $spend = (float) ($daily[$today] ?? 0);
        if ($spend <= $threshold) {
            return [];
        }
        $fallback = (array) config('aiops.fallback_chain', []);
        $byModel = AIUsageLog::byModel($today . ' 00:00:00', $today . ' 23:59:59');
        $recommendations = [];
        foreach ($byModel as $row) {
            $model = $row['model_name'];
            if (isset($fallback[$model]) && $fallback[$model] !== $model) {
                $recommendations[] = [
                    'model' => $model,
                    'switch_to' => $fallback[$model],
                    'savings_per_1k_tokens' => (float) config('aiops.model_costs.' . $model, 0) - (float) config('aiops.model_costs.' . $fallback[$model], 0),
                    'reason' => 'Daily AI spend $' . round($spend, 2) . ' exceeds threshold $' . round($threshold, 2),
                ];
            }
        }
        return $recommendations;
    }

    /**
     * Apply a manual model override by writing to config-ish override.
     * Persists via feature flag so the running system reads it.
     */
    public static function switchModel(string $tier, string $model): void
    {
        $known = ['fast', 'reasoning', 'summary', 'planning'];
        if (!in_array($tier, $known, true)) {
            abort(422, 'Unknown model tier.', 'INVALID_TIER');
        }
        // Persist as a feature flag override read by ModelRouter at request time.
        FeatureFlagService::set('model.' . $tier, $model, 'global', null, 100, 'AI model override');
        SystemLog::write('ai', 'info', "Model switched: {$tier} → {$model}", null, ['tier' => $tier, 'model' => $model]);
    }

    /**
     * Circuit breaker check: is the model in a failing/over-threshold state?
     */
    public static function circuitOpen(string $model): bool
    {
        $window = (int) config('aiops.circuit_breaker.window_minutes', 10);
        $threshold = (int) config('aiops.circuit_breaker.failure_threshold', 5);
        $since = date('Y-m-d H:i:s', time() - $window * 60);
        $errors = AIUsageLog::errorCountSince($since);
        // Global error burst (all models) tripped.
        if ($errors >= $threshold * 3) {
            return true;
        }
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_usage_logs WHERE model_name = :model AND status IN ('error','timeout') AND created_at >= :since"
        );
        $stmt->execute(['model' => $model, 'since' => $since]);
        return (int) $stmt->fetchColumn() >= $threshold;
    }

    /**
     * Resolve the effective model for a task honoring overrides + fallback.
     */
    public static function effectiveModel(string $task, string $tier): string
    {
        $override = FeatureFlagService::get('model.' . $tier);
        if ($override !== null && $override !== '' && $override !== 'off') {
            return $override;
        }
        return ModelRouterService::forTask($task);
    }

    /**
     * Enforce per-feature daily usage cap. Returns true when within cap.
     */
    public static function withinFeatureCap(string $feature, int $coupleId): bool
    {
        $cap = (int) config('aiops.feature_caps.' . $feature, 0);
        if ($cap <= 0) {
            return true;
        }
        $today = date('Y-m-d');
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT COUNT(*) FROM ai_usage_logs
             WHERE feature = :feature AND couple_id = :couple_id AND created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['feature' => $feature, 'couple_id' => $coupleId, 'from' => $today . ' 00:00:00', 'to' => $today . ' 23:59:59']);
        return (int) $stmt->fetchColumn() < $cap;
    }
}
