<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\Payment;
use Emberlyn\Models\Subscription;

/**
 * Phase 10 — Payment provider abstraction.
 *
 * One interface for any provider: mock (dev), Paystack, Flutterwave,
 * Stripe, Apple IAP, Google Play. Today the mock provider issues a
 * checkout reference and auto-verifies; real providers plug in with a
 * single provider class per integration.
 */
final class PaymentService
{
    /**
     * Active provider name from config.
     */
    public static function provider(): string
    {
        return (string) config('monetization.payment.provider', 'mock');
    }

    /**
     * Generate a provider-scoped transaction reference.
     */
    public static function reference(string $provider): string
    {
        return strtoupper($provider) . '-' . strtoupper(bin2hex(random_bytes(8)));
    }

    /**
     * Create a checkout intent. Returns provider-specific payment details.
     *
     * @return array{provider: string, reference: string, amount: float, currency: string, checkout_url: ?string, status: string}
     */
    public static function checkout(int $coupleId, int $subscriptionId, float $amount, string $period): array
    {
        $provider = self::provider();
        $reference = self::reference($provider);
        $currency = (string) config('monetization.currency', 'USD');

        \Emberlyn\Models\Payment::create($subscriptionId, $amount, $currency, $provider, $reference, 'pending');

        // Mock provider: complete immediately (dev/demo). Real providers
        // return a checkout URL / IAP payload and await a webhook.
        if ($provider === 'mock') {
            self::completePayment($reference);
            return [
                'provider' => $provider,
                'reference' => $reference,
                'amount' => $amount,
                'currency' => $currency,
                'checkout_url' => null,
                'status' => 'completed',
            ];
        }

        return [
            'provider' => $provider,
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'checkout_url' => null,
            'status' => 'pending',
        ];
    }

    /**
     * Verify + complete a payment (webhook or immediate for mock).
     */
    public static function completePayment(string $reference): bool
    {
        $payment = Payment::findByReference($reference);
        if ($payment === null) {
            return false;
        }
        if ($payment['status'] === 'completed') {
            return true;
        }
        Payment::markCompleted((int) $payment['id']);
        // Keep the linked subscription active (it already is; extend on renew).
        return true;
    }
}
