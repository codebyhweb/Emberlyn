<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIUsageLog;
use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — AI cost & usage governance.
 *
 * Enforces cost-control rules (switch to cheaper model when daily spend
 * exceeds a threshold), tracks cost per feature/user/couple/model, and
 * applies feature-level usage caps.
 */
final class CostControlService
{
    /**
     * Run cost governance: if daily spend exceeds threshold, apply model
     * switches (log + feature-flag override). Returns applied actions.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function enforce(): array
    {
        if (!(bool) config('aiops.cost_control.enabled', true)) {
            return [];
        }
        $applied = [];
        $recommendations = AIOpsService::costRecommendations();
        foreach ($recommendations as $rec) {
            $tier = self::tierForModel($rec['model']);
            if ($tier !== null && $tier !== 'fast') {
                // Switch the expensive tier to its fallback.
                $fallback = (string) ($rec['switch_to'] ?? '');
                if ($fallback !== '') {
                    FeatureFlagService::set('model.' . $tier, $fallback, 'global', null, 100, 'Auto cost-control switch');
                    SystemLog::write('ai', 'warning', "Cost control: {$tier} → {$fallback}", null, ['savings_per_1k' => $rec['savings_per_1k_tokens'] ?? 0]);
                    $applied[] = ['tier' => $tier, 'from' => $rec['model'], 'to' => $fallback];
                }
            }
        }
        return $applied;
    }

    /**
     * Cost breakdown by dimension.
     *
     * @return array<string, mixed>
     */
    public static function breakdown(string $from, string $to): array
    {
        $db = \Emberlyn\Config\Database::connection();

        $byFeature = AIUsageLog::byFeature($from, $to);
        $byModel = AIUsageLog::byModel($from, $to);

        $byUser = [];
        $stmt = $db->prepare(
            'SELECT user_id, COUNT(*) AS requests, COALESCE(SUM(cost), 0) AS cost
             FROM ai_usage_logs WHERE user_id IS NOT NULL AND created_at BETWEEN :from AND :to
             GROUP BY user_id ORDER BY cost DESC LIMIT 20'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        foreach ($stmt->fetchAll() as $row) {
            $byUser[] = ['user_id' => (int) $row['user_id'], 'requests' => (int) $row['requests'], 'cost' => (float) $row['cost']];
        }

        $byCouple = [];
        $stmt = $db->prepare(
            'SELECT couple_id, COUNT(*) AS requests, COALESCE(SUM(cost), 0) AS cost
             FROM ai_usage_logs WHERE couple_id IS NOT NULL AND created_at BETWEEN :from AND :to
             GROUP BY couple_id ORDER BY cost DESC LIMIT 20'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        foreach ($stmt->fetchAll() as $row) {
            $byCouple[] = ['couple_id' => (int) $row['couple_id'], 'requests' => (int) $row['requests'], 'cost' => (float) $row['cost']];
        }

        return [
            'by_feature' => $byFeature,
            'by_model' => $byModel,
            'by_user' => $byUser,
            'by_couple' => $byCouple,
            'daily_spend' => AIUsageLog::dailyCost($from, $to),
            'daily_threshold' => (float) config('aiops.cost_control.daily_spend_threshold', 10.0),
            'recommendations' => AIOpsService::costRecommendations(),
        ];
    }

    /**
     * Feature usage caps enforcement.
     */
    public static function featureCaps(): array
    {
        return (array) config('aiops.feature_caps', []);
    }

    private static function tierForModel(string $model): ?string
    {
        foreach (['fast', 'reasoning', 'summary', 'planning'] as $tier) {
            if (ModelRouterService::modelForTier($tier) === $model) {
                return $tier;
            }
        }
        return null;
    }
}
