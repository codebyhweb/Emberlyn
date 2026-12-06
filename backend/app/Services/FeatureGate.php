<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;
use Emberlyn\Models\Subscription;

/**
 * Phase 10 — Centralized premium feature gating.
 *
 * When monetization.gating_enabled is true, features not covered by the
 * couple's active subscription are denied. Gating defaults to OFF so the
 * app is fully usable in development.
 */
final class FeatureGate
{
    /**
     * Features gated behind Premium. Free plan grants the base features.
     */
    public const PREMIUM_FEATURES = ['ai', 'vault', 'analytics', 'finance_reports', 'themes', 'priority'];

    /**
     * Does the couple have access to a feature?
     */
    public static function allows(int $coupleId, string $feature): bool
    {
        if (!(bool) config('monetization.gating_enabled', false)) {
            return true;
        }
        $subscription = Subscription::activeForCouple($coupleId);
        if ($subscription === null) {
            return false;
        }
        $plan = \Emberlyn\Models\SubscriptionPlan::findById((int) $subscription['plan_id']);
        $features = $plan['features'] ?? [];
        if (in_array('premium', $features, true)) {
            return true; // premium_plus inherits everything
        }
        return in_array($feature, $features, true);
    }

    /**
     * Deny (403) when the couple lacks a premium feature.
     */
    public static function requirePremium(int $coupleId, string $feature): void
    {
        if (!self::allows($coupleId, $feature)) {
            Response::error(
                'This is a Premium feature. Upgrade to unlock it.',
                'FEATURE_REQUIRED',
                403
            );
        }
    }
}
