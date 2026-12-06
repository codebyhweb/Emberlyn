<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\BillingEvent;
use Emberlyn\Models\Invoice;
use Emberlyn\Models\Payment;
use Emberlyn\Models\PaymentRetry;
use Emberlyn\Models\RevenueLedger;
use Emberlyn\Models\Subscription;
use Emberlyn\Models\SubscriptionPlan;

/**
 * Phase 14 — Billing engine.
 *
 * Owns subscription lifecycle: create/upgrade/downgrade (with proration),
 * recurring renewal, payment retries (dunning), and the ledger + invoice
 * side effects of every financial event.
 */
final class BillingService
{
    /* ------------------------------------------------------------------ */
    /* Subscription lifecycle                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Create a subscription + payment (used by checkout).
     *
     * @return array{subscription: array<string, mixed>, payment: array<string, mixed>, checkout: array<string, mixed>}
     */
    public static function createSubscription(int $coupleId, string $planCode, string $period, string $provider): array
    {
        $plan = SubscriptionPlan::findByCode($planCode);
        if ($plan === null) {
            abort(422, 'Unknown plan.', 'INVALID_PLAN');
        }
        $cycle = $period === 'yearly' ? 'yearly' : 'monthly';
        $months = $cycle === 'yearly' ? 12 : 1;
        $today = date('Y-m-d');
        $expires = date('Y-m-d', strtotime('+' . $months . ' months'));

        $subscription = Subscription::create($coupleId, (int) $plan['id'], Subscription::STATUS_ACTIVE, $today, $expires, $cycle, true);
        $amount = $cycle === 'yearly' ? $plan['yearly_price'] : $plan['monthly_price'];
        $reference = PaymentService::reference($provider);

        $payment = Payment::create((int) $subscription['id'], (float) $amount, (string) config('monetization.currency', 'USD'), $provider, $reference, 'pending');
        $checkout = PaymentGatewayService::checkout((int) $subscription['id'], $planCode, (float) $amount, (string) config('monetization.currency', 'USD'), $cycle, $reference, $coupleId);

        BillingEvent::record('subscription.created', (int) $subscription['id'], (int) $payment['id'], ['plan' => $planCode, 'cycle' => $cycle]);
        InvoiceService::generateForSubscription((int) $subscription['id'], $planCode, (float) $amount, $cycle, $today, $expires, null);

        // Mock provider completes instantly.
        if ($provider === 'mock' && ($checkout['status'] ?? '') === 'completed') {
            self::onPaymentSuccess((int) $subscription['id'], $reference);
        }

        return ['subscription' => $subscription, 'payment' => $payment, 'checkout' => $checkout];
    }

    /**
     * Upgrade/downgrade a subscription mid-cycle with proration.
     */
    public static function changePlan(int $subscriptionId, string $newPlanCode): array
    {
        $subscription = Subscription::findById($subscriptionId);
        if ($subscription === null) {
            abort(404, 'Subscription not found.', 'NOT_FOUND');
        }
        $newPlan = SubscriptionPlan::findByCode($newPlanCode);
        if ($newPlan === null) {
            abort(422, 'Unknown plan.', 'INVALID_PLAN');
        }
        $oldPlan = SubscriptionPlan::findById((int) $subscription['plan_id']);

        $cycle = $subscription['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly';
        $oldPrice = $oldPlan !== null ? ($cycle === 'yearly' ? $oldPlan['yearly_price'] : $oldPlan['monthly_price']) : 0;
        $newPrice = $cycle === 'yearly' ? $newPlan['yearly_price'] : $newPlan['monthly_price'];

        // Prorated charge/credit based on remaining days in the cycle.
        $remainingDays = max(0, (int) ((strtotime((string) $subscription['expires_at']) - time()) / 86400));
        $totalDays = max(1, (int) ((strtotime((string) $subscription['expires_at']) - strtotime((string) $subscription['started_at'])) / 86400));
        $proratedOld = $oldPrice * ($remainingDays / $totalDays);
        $proratedNew = $newPrice * ($remainingDays / $totalDays);
        $delta = $proratedNew - $proratedOld;

        Subscription::updateStatus($subscriptionId, Subscription::STATUS_ACTIVE);
        $db = \Emberlyn\Config\Database::connection();
        $db->prepare('UPDATE subscriptions SET plan_id = :plan_id, updated_at = NOW() WHERE id = :id')
            ->execute(['plan_id' => (int) $newPlan['id'], 'id' => $subscriptionId]);

        $refreshed = Subscription::findById($subscriptionId);

        if ($delta > 0 && (bool) config('monetization.billing.proration', true)) {
            // Upgrade → prorated extra charge.
            $provider = PaymentService::provider();
            $reference = PaymentService::reference($provider);
            $payment = Payment::create($subscriptionId, round($delta, 2), (string) config('monetization.currency', 'USD'), $provider, $reference, 'pending');
            $checkout = PaymentGatewayService::checkout($subscriptionId, $newPlanCode, round($delta, 2), (string) config('monetization.currency', 'USD'), $cycle, $reference, (int) $subscription['couple_id']);
            if ($provider === 'mock' && ($checkout['status'] ?? '') === 'completed') {
                self::onPaymentSuccess($subscriptionId, $reference);
            }
            BillingEvent::record('subscription.upgrade_prorated', $subscriptionId, (int) $payment['id'], ['delta' => round($delta, 2)]);
        } elseif ($delta < 0 && (bool) config('monetization.billing.downgrade_credit', true)) {
            // Downgrade → credit balance (ledger credit, no charge).
            RevenueLedger::record('credit', abs(round($delta, 2)), (string) config('monetization.currency', 'USD'), 'subscription', $subscriptionId, 'Downgrade credit ' . $oldPlan['code'] . ' → ' . $newPlanCode);
            BillingEvent::record('subscription.downgrade_credit', $subscriptionId, null, ['credit' => abs(round($delta, 2))]);
        } else {
            BillingEvent::record('subscription.plan_changed', $subscriptionId, null, ['from' => $oldPlan['code'] ?? null, 'to' => $newPlanCode]);
        }

        return ['subscription' => $refreshed, 'delta' => round($delta, 2)];
    }

    /**
     * Cancel a subscription (stop auto-renew).
     */
    public static function cancel(int $subscriptionId): array
    {
        $subscription = Subscription::findById($subscriptionId);
        if ($subscription === null) {
            abort(404, 'Subscription not found.', 'NOT_FOUND');
        }
        Subscription::markCancelled($subscriptionId);
        BillingEvent::record('subscription.cancelled', $subscriptionId, null, []);
        return Subscription::findById($subscriptionId) ?? $subscription;
    }

    /* ------------------------------------------------------------------ */
    /* Recurring billing (worker)                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Process subscriptions due for renewal.
     *
     * @return array{renewed: int, failed: int, retries_scheduled: int}
     */
    public static function processRenewals(int $limit = 100): array
    {
        $due = Subscription::renewalDue($limit);
        $renewed = 0;
        $failed = 0;
        $retriesScheduled = 0;

        foreach ($due as $subscription) {
            $result = self::renewOne($subscription);
            if ($result === 'renewed') {
                $renewed++;
            } elseif ($result === 'retry') {
                $retriesScheduled++;
            } else {
                $failed++;
            }
        }
        return ['renewed' => $renewed, 'failed' => $failed, 'retries_scheduled' => $retriesScheduled];
    }

    private static function renewOne(array $subscription): string
    {
        $id = (int) $subscription['id'];
        $cycle = $subscription['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly';
        $months = $cycle === 'yearly' ? 12 : 1;
        $amount = $cycle === 'yearly' ? (float) $subscription['yearly_price'] : (float) $subscription['monthly_price'];
        $planCode = (string) $subscription['plan_code'];

        $provider = PaymentService::provider();
        $reference = PaymentService::reference($provider);
        $payment = Payment::create($id, $amount, (string) config('monetization.currency', 'USD'), $provider, $reference, 'pending');
        $checkout = PaymentGatewayService::checkout($id, $planCode, $amount, (string) config('monetization.currency', 'USD'), $cycle, $reference, (int) $subscription['couple_id']);

        BillingEvent::record('billing.renewal_attempt', $id, (int) $payment['id'], ['reference' => $reference]);

        // Mock completes instantly → success path.
        if ($provider === 'mock' && ($checkout['status'] ?? '') === 'completed') {
            self::onPaymentSuccess($id, $reference);
            return 'renewed';
        }
        if (($checkout['status'] ?? '') === 'pending') {
            // Real gateway: mark retry scheduled — pending webhook decides.
            return 'retry';
        }
        return 'failed';
    }

    /**
     * Process due payment retries (dunning).
     *
     * @return array{processed: int, succeeded: int, gave_up: int}
     */
    public static function processRetries(int $limit = 100): array
    {
        $due = PaymentRetry::dueNow($limit);
        $processed = 0;
        $succeeded = 0;
        $gaveUp = 0;

        foreach ($due as $retry) {
            $subscription = Subscription::findById((int) $retry['subscription_id']);
            if ($subscription === null) {
                PaymentRetry::mark((int) $retry['id'], 'failed', 'Subscription missing');
                $processed++;
                continue;
            }
            $cycle = $subscription['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly';
            $amount = $cycle === 'yearly' ? (float) $subscription['yearly_price'] : (float) $subscription['monthly_price'];
            $provider = PaymentService::provider();
            $reference = PaymentService::reference($provider);
            $payment = Payment::create((int) $retry['subscription_id'], $amount, (string) config('monetization.currency', 'USD'), $provider, $reference, 'pending');
            $checkout = PaymentGatewayService::checkout((int) $retry['subscription_id'], (string) $subscription['plan_code'], $amount, (string) config('monetization.currency', 'USD'), $cycle, $reference, (int) $subscription['couple_id']);

            PaymentRetry::mark((int) $retry['id'], 'processing');
            if ($provider === 'mock' && ($checkout['status'] ?? '') === 'completed') {
                self::onPaymentSuccess((int) $retry['subscription_id'], $reference);
                PaymentRetry::mark((int) $retry['id'], 'succeeded');
                $succeeded++;
            } else {
                PaymentRetry::mark((int) $retry['id'], 'failed', 'Gateway pending/failed');
                $retries = Subscription::incrementPastDueRetries((int) $retry['subscription_id']);
                if ($retries >= (int) config('monetization.billing.retry_attempts', 3)) {
                    Subscription::markPastDue((int) $retry['subscription_id']);
                    BillingEvent::record('billing.gave_up', (int) $retry['subscription_id'], (int) $payment['id'], ['retries' => $retries]);
                    $gaveUp++;
                } else {
                    self::scheduleRetry((int) $retry['subscription_id'], $retries);
                }
            }
            $processed++;
        }
        return ['processed' => $processed, 'succeeded' => $succeeded, 'gave_up' => $gaveUp];
    }

    /* ------------------------------------------------------------------ */
    /* Payment outcome callbacks (from gateway webhook / mock)              */
    /* ------------------------------------------------------------------ */

    public static function onPaymentSuccess(int $subscriptionId, ?string $reference = null): void
    {
        $subscription = Subscription::findById($subscriptionId);
        if ($subscription === null) {
            return;
        }
        $cycle = $subscription['billing_cycle'] === 'yearly' ? 'yearly' : 'monthly';
        $months = $cycle === 'yearly' ? 12 : 1;

        // Extend from max(today, current expiry).
        $base = max(strtotime((string) $subscription['expires_at']), time());
        $newExpiry = date('Y-m-d', strtotime('+' . $months . ' months', $base));
        Subscription::extendExpiry($subscriptionId, $newExpiry);
        Subscription::updateStatus($subscriptionId, Subscription::STATUS_ACTIVE);

        BillingEvent::record('billing.payment_success', $subscriptionId, null, ['reference' => $reference, 'expires' => $newExpiry]);

        // Mark any open invoice paid.
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            "SELECT id FROM invoices WHERE subscription_id = :subscription_id AND status IN ('draft','issued') ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['subscription_id' => $subscriptionId]);
        $invoiceId = $stmt->fetchColumn();
        if ($invoiceId !== false) {
            Invoice::markPaid((int) $invoiceId);
        }
    }

    public static function onPaymentFailure(int $subscriptionId): void
    {
        $subscription = Subscription::findById($subscriptionId);
        if ($subscription === null) {
            return;
        }
        $retries = Subscription::incrementPastDueRetries($subscriptionId);
        $maxRetries = (int) config('monetization.billing.retry_attempts', 3);
        if ($retries >= $maxRetries) {
            Subscription::markPastDue($subscriptionId);
            BillingEvent::record('billing.subscription_past_due', $subscriptionId, null, ['retries' => $retries]);
        } else {
            self::scheduleRetry($subscriptionId, $retries);
        }
    }

    private static function scheduleRetry(int $subscriptionId, int $attemptNumber): void
    {
        $delays = (array) config('monetization.billing.retry_delays_days', [3, 5, 7]);
        $idx = min($attemptNumber - 1, count($delays) - 1);
        $days = (int) ($delays[$idx] ?? 3);
        $scheduled = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        PaymentRetry::enqueue($subscriptionId, $attemptNumber, $scheduled);
        BillingEvent::record('billing.retry_scheduled', $subscriptionId, null, ['attempt' => $attemptNumber, 'scheduled' => $scheduled]);
    }
}
