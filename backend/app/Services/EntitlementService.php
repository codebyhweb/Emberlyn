<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\Entitlement;
use Emberlyn\Models\Subscription;
use Emberlyn\Models\SubscriptionPlan;

/**
 * Phase 14 — Feature entitlement system.
 *
 * Effective access = plan features (from the active subscription) overlaid
 * with per-couple admin overrides (grant/deny a feature until a date).
 * Keeps FeatureGate as the enforcement point; this adds admin control.
 */
final class EntitlementService
{
    /**
     * Effective feature map for a couple: feature => granted (bool).
     *
     * @return array<string, bool>
     */
    public static function effectiveFeatures(int $coupleId): array
    {
        $features = (array) config('monetization.entitlements', []);
        // Default: everything denied unless granted.
        $effective = [];
        foreach ($features as $feature) {
            $effective[$feature] = false;
        }

        // Plan grants.
        $subscription = Subscription::activeForCouple($coupleId);
        if ($subscription !== null) {
            $plan = SubscriptionPlan::findById((int) $subscription['plan_id']);
            if ($plan !== null) {
                if (in_array('premium', $plan['features'], true)) {
                    foreach ($effective as $k => $v) {
                        $effective[$k] = true; // premium inherits all
                    }
                } else {
                    foreach ($plan['features'] as $feature) {
                        if (array_key_exists($feature, $effective)) {
                            $effective[$feature] = true;
                        }
                    }
                }
            }
        }

        // Admin overrides.
        foreach (Entitlement::forCouple($coupleId) as $feature => $granted) {
            if (array_key_exists($feature, $effective)) {
                $effective[$feature] = $granted;
            }
        }
        return $effective;
    }

    public static function allows(int $coupleId, string $feature): bool
    {
        return self::effectiveFeatures($coupleId)[$feature] ?? false;
    }

    public static function setOverride(int $coupleId, string $feature, bool $granted, ?string $reason = null, ?string $expiresAt = null, ?int $adminId = null): void
    {
        Entitlement::upsert($coupleId, $feature, $granted, $reason, $expiresAt, $adminId);
        ActivityLogService::log($adminId, 'entitlements.update', 'couple', $coupleId, [
            'feature' => $feature,
            'granted' => $granted,
            'expires_at' => $expiresAt,
            'reason' => $reason,
        ], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function clearOverride(int $coupleId, string $feature): void
    {
        Entitlement::delete($coupleId, $feature);
    }

    /**
     * @return array{features: array<string, bool>, overrides: array<int, array<string, mixed>>}
     */
    public static function overviewForCouple(int $coupleId): array
    {
        return [
            'features' => self::effectiveFeatures($coupleId),
            'overrides' => Entitlement::list($coupleId)['items'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function featureCatalog(): array
    {
        return (array) config('monetization.entitlements', []);
    }
}
