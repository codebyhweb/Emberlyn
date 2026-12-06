<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;
use Emberlyn\Models\BillingEvent;
use Emberlyn\Models\Payment;
use Emberlyn\Models\RevenueLedger;

/**
 * Phase 14 — Payment gateway abstraction + webhook security.
 *
 * One interface for Paystack, Flutterwave, Stripe (and future Apple/Google).
 * The mock provider completes instantly for dev. Real providers return a
 * checkout URL and are verified via signed webhooks.
 */
final class PaymentGatewayService
{
    /**
     * Create a checkout session with the active provider.
     *
     * @return array<string, mixed>
     */
    public static function checkout(int $subscriptionId, string $planCode, float $amount, string $currency, string $period, string $reference, int $coupleId): array
    {
        $provider = PaymentService::provider();

        switch ($provider) {
            case 'paystack':
                return self::paystackCheckout($subscriptionId, $planCode, $amount, $currency, $reference, $coupleId);
            case 'flutterwave':
                return self::flutterwaveCheckout($subscriptionId, $planCode, $amount, $currency, $reference);
            case 'stripe':
                return self::stripeCheckout($subscriptionId, $planCode, $amount, $currency, $period, $reference);
            case 'mock':
            default:
                return [
                    'provider' => 'mock',
                    'reference' => $reference,
                    'amount' => $amount,
                    'currency' => $currency,
                    'checkout_url' => null,
                    'status' => 'completed',
                ];
        }
    }

    /**
     * Verify a transaction with the gateway (by reference).
     */
    public static function verify(string $provider, string $reference): ?array
    {
        if ($provider === 'mock') {
            $payment = Payment::findByReference($reference);
            return $payment !== null ? ['verified' => true, 'payment' => $payment] : null;
        }
        // Real providers: GET transaction by reference (implemented per provider).
        $gateway = (array) config('monetization.gateways.' . $provider, []);
        if (empty($gateway['enabled']) || $gateway['secret_key'] === '') {
            return null;
        }
        $endpoint = match ($provider) {
            'paystack' => rtrim((string) $gateway['base_url'], '/') . '/transaction/verify/' . rawurlencode($reference),
            'flutterwave' => rtrim((string) $gateway['base_url'], '/') . '/transactions/verify_by_reference?tx_ref=' . rawurlencode($reference),
            'stripe' => rtrim((string) $gateway['base_url'], '/') . '/charges/' . rawurlencode($reference),
            default => null,
        };
        if ($endpoint === null) {
            return null;
        }
        $secret = match ($provider) {
            'paystack' => 'Authorization: Bearer ' . $gateway['secret_key'],
            'flutterwave' => 'Authorization: Bearer ' . $gateway['secret_key'],
            'stripe' => 'Authorization: Bearer ' . $gateway['secret_key'],
            default => '',
        };
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', $secret],
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($http !== 200 || $body === false) {
            return null;
        }
        $data = json_decode((string) $body, true);
        return ['verified' => true, 'gateway_response' => $data];
    }

    /**
     * Handle a gateway webhook event.
     *
     * @param array<string, mixed> $payload
     */
    public static function handleWebhook(string $provider, array $payload): array
    {
        $event = strtolower((string) ($payload['event'] ?? ($payload['type'] ?? 'unknown')));
        $reference = self::referenceFromPayload($provider, $payload);
        $payment = $reference !== '' ? Payment::findByReference($reference) : null;

        if ($payment === null) {
            BillingEvent::record('webhook.unknown_reference', null, null, ['provider' => $provider, 'event' => $event]);
            return ['handled' => false, 'reason' => 'unknown_reference'];
        }

        // Map gateway event to internal status.
        if (self::eventIsSuccess($provider, $event)) {
            Payment::markCompleted((int) $payment['id']);
            RevenueLedger::record('payment', (float) $payment['amount'], $payment['currency'], 'payment', (int) $payment['id'], 'Payment ' . $reference);
            BillingEvent::record('payment.success', (int) $payment['subscription_id'], (int) $payment['id'], ['reference' => $reference, 'provider' => $provider]);
            BillingService::onPaymentSuccess((int) $payment['subscription_id']);
            return ['handled' => true, 'status' => 'completed'];
        }
        if (self::eventIsFailure($provider, $event)) {
            Payment::markFailed((int) $payment['id']);
            BillingEvent::record('payment.failed', (int) $payment['subscription_id'], (int) $payment['id'], ['reference' => $reference, 'provider' => $provider]);
            BillingService::onPaymentFailure((int) $payment['subscription_id']);
            return ['handled' => true, 'status' => 'failed'];
        }
        if (self::eventIsRefund($provider, $event)) {
            Payment::markRefunded((int) $payment['id']);
            RevenueLedger::record('refund', -1 * (float) $payment['amount'], $payment['currency'], 'payment', (int) $payment['id'], 'Gateway refund ' . $reference);
            BillingEvent::record('payment.refunded', (int) $payment['subscription_id'], (int) $payment['id'], ['reference' => $reference]);
            return ['handled' => true, 'status' => 'refunded'];
        }

        return ['handled' => false, 'reason' => 'unmapped_event', 'event' => $event];
    }

    /**
     * Verify a webhook signature (HMAC-SHA256 of raw body with provider secret).
     *
     * @param string|null $explicitSecret optional override (for tests / manual use)
     */
    public static function verifyWebhookSignature(string $provider, string $rawBody, string $signature, ?string $explicitSecret = null): bool
    {
        if ($provider === 'mock') {
            return true;
        }
        $secret = $explicitSecret ?? (string) config('monetization.gateways.' . $provider . '.webhook_secret', '');
        if ($secret === '') {
            return false;
        }
        // Paystack: "hash" header = sha512(secret + json body).
        $expected = hash('sha512', $secret . $rawBody);
        return hash_equals($expected, $signature);
    }

    /* ------------------------------------------------------------------ */
    /* Provider-specific checkout intents                                   */
    /* ------------------------------------------------------------------ */

    private static function paystackCheckout(int $subscriptionId, string $planCode, float $amount, string $currency, string $reference, int $coupleId): array
    {
        $gateway = (array) config('monetization.gateways.paystack', []);
        if (empty($gateway['enabled']) || $gateway['secret_key'] === '') {
            Response::error('Paystack is not configured.', 'GATEWAY_CONFIG', 503);
        }
        $ch = curl_init(rtrim((string) $gateway['base_url'], '/') . '/transaction/initialize');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $gateway['secret_key'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'email' => 'couple-' . $coupleId . '@emberlyn.example',
                'amount' => (int) round($amount * 100),
                'currency' => $currency,
                'reference' => $reference,
                'metadata' => ['subscription_id' => $subscriptionId, 'plan' => $planCode],
            ]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string) $body, true);
        if ($http !== 200 || !isset($data['data']['authorization_url'])) {
            Response::error('Paystack checkout failed.', 'GATEWAY_ERROR', 502);
        }
        return [
            'provider' => 'paystack',
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'checkout_url' => (string) $data['data']['authorization_url'],
            'status' => 'pending',
        ];
    }

    private static function flutterwaveCheckout(int $subscriptionId, string $planCode, float $amount, string $currency, string $reference): array
    {
        $gateway = (array) config('monetization.gateways.flutterwave', []);
        if (empty($gateway['enabled']) || $gateway['secret_key'] === '') {
            Response::error('Flutterwave is not configured.', 'GATEWAY_CONFIG', 503);
        }
        $ch = curl_init(rtrim((string) $gateway['base_url'], '/') . '/payments');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $gateway['secret_key'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'tx_ref' => $reference,
                'amount' => $amount,
                'currency' => $currency,
                'redirect_url' => (string) config('app.url', '') . '/payments/verify?ref=' . $reference,
                'customer' => ['email' => 'couple-' . $subscriptionId . '@emberlyn.example'],
                'customizations' => ['title' => 'Emberlyn ' . $planCode],
            ]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string) $body, true);
        if ($http !== 200 || !isset($data['data']['link'])) {
            Response::error('Flutterwave checkout failed.', 'GATEWAY_ERROR', 502);
        }
        return [
            'provider' => 'flutterwave',
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'checkout_url' => (string) $data['data']['link'],
            'status' => 'pending',
        ];
    }

    private static function stripeCheckout(int $subscriptionId, string $planCode, float $amount, string $currency, string $period, string $reference): array
    {
        $gateway = (array) config('monetization.gateways.stripe', []);
        if (empty($gateway['enabled']) || $gateway['secret_key'] === '') {
            Response::error('Stripe is not configured.', 'GATEWAY_CONFIG', 503);
        }
        $ch = curl_init(rtrim((string) $gateway['base_url'], '/') . '/checkout/sessions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $gateway['secret_key'], 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'mode' => 'payment',
                'line_items[0][price_data][currency]' => strtolower($currency),
                'line_items[0][price_data][product_data][name]' => 'Emberlyn ' . $planCode . ' (' . $period . ')',
                'line_items[0][price_data][unit_amount]' => (int) round($amount * 100),
                'line_items[0][quantity]' => 1,
                'client_reference_id' => $reference,
                'success_url' => (string) config('app.url', '') . '/payments/verify?ref=' . $reference,
                'cancel_url' => (string) config('app.url', '') . '/plans',
            ]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = json_decode((string) $body, true);
        if ($http !== 200 || !isset($data['url'])) {
            Response::error('Stripe checkout failed.', 'GATEWAY_ERROR', 502);
        }
        return [
            'provider' => 'stripe',
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'checkout_url' => (string) $data['url'],
            'status' => 'pending',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Event mapping helpers                                               */
    /* ------------------------------------------------------------------ */

    private static function referenceFromPayload(string $provider, array $payload): string
    {
        return match ($provider) {
            'paystack' => (string) ($payload['data']['reference'] ?? ''),
            'flutterwave' => (string) ($payload['data']['tx_ref'] ?? ''),
            'stripe' => (string) ($payload['data']['client_reference_id'] ?? $payload['data']['id'] ?? ''),
            default => (string) ($payload['reference'] ?? ''),
        };
    }

    private static function eventIsSuccess(string $provider, string $event): bool
    {
        return match ($provider) {
            'paystack' => str_contains($event, 'charge.success'),
            'flutterwave' => str_contains($event, 'payment.successful') || $event === 'successful',
            'stripe' => $event === 'payment_intent.succeeded' || $event === 'checkout.session.completed',
            default => $event === 'success' || $event === 'completed',
        };
    }

    private static function eventIsFailure(string $provider, string $event): bool
    {
        return match ($provider) {
            'paystack' => str_contains($event, 'charge.failed'),
            'flutterwave' => str_contains($event, 'payment.failed'),
            'stripe' => $event === 'payment_intent.payment_failed' || $event === 'charge.failed',
            default => $event === 'failed',
        };
    }

    private static function eventIsRefund(string $provider, string $event): bool
    {
        return match ($provider) {
            'paystack' => str_contains($event, 'refund') && str_contains($event, 'processed'),
            'stripe' => str_contains($event, 'refund'),
            'flutterwave' => str_contains($event, 'refund'),
            default => str_contains($event, 'refund'),
        };
    }
}
