<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\Subscription;
use Emberlyn\Models\SubscriptionPlan;

/**
 * Phase 10 — Subscription lifecycle + entitlements.
 */
final class SubscriptionService
{
    /**
     * @return array{active: bool, subscription: array<string, mixed>|null, entitlements: array<int, string>}
     */
    public static function status(int $coupleId): array
    {
        $subscription = Subscription::activeForCouple($coupleId);
        $entitlements = [];
        if ($subscription !== null) {
            $plan = SubscriptionPlan::findById((int) $subscription['plan_id']);
            if ($plan !== null) {
                $entitlements = $plan['features'];
            }
        }
        return [
            'active' => $subscription !== null,
            'subscription' => $subscription,
            'entitlements' => $entitlements,
        ];
    }

    /**
     * Create (or renew) a subscription for a couple.
     */
    public static function subscribe(int $coupleId, string $planCode, string $period, string $provider): array
    {
        $plan = SubscriptionPlan::findByCode($planCode);
        if ($plan === null) {
            abort(422, 'Unknown plan.', 'INVALID_PLAN');
        }
        $months = $period === 'yearly' ? 12 : 1;

        $started = date('Y-m-d');
        $expires = date('Y-m-d', strtotime('+' . $months . ' months'));

        $subscription = Subscription::create($coupleId, (int) $plan['id'], Subscription::STATUS_ACTIVE, $started, $expires);

        $amount = $period === 'yearly' ? $plan['yearly_price'] : $plan['monthly_price'];
        $reference = PaymentService::reference($provider);

        $payment = \Emberlyn\Models\Payment::create(
            (int) $subscription['id'],
            (float) $amount,
            (string) config('monetization.currency', 'USD'),
            $provider,
            $reference,
            'pending'
        );

        AnalyticsService::track('subscription_purchased', 'revenue', null, $coupleId, [
            'plan' => $planCode,
            'period' => $period,
            'amount' => $amount,
        ]);

        return ['subscription' => $subscription, 'payment' => $payment];
    }

    public static function cancel(int $coupleId): ?array
    {
        $subscription = Subscription::activeForCouple($coupleId);
        if ($subscription === null) {
            return null;
        }
        Subscription::updateStatus((int) $subscription['id'], Subscription::STATUS_CANCELLED);
        return $subscription;
    }
}
