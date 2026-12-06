<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Payment;
use Emberlyn\Models\Subscription;
use Emberlyn\Models\SubscriptionPlan;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\BillingService;
use Emberlyn\Services\FraudDetectionService;
use Emberlyn\Services\PaymentGatewayService;
use Emberlyn\Services\PaymentService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\Validator;

/**
 * Phase 10 — Payments (provider-agnostic checkout + webhook).
 * Phase 14 — Admin payments + secure webhook handling.
 */
final class PaymentController
{
    /**
     * POST /payments/checkout — { plan_code, period }
     */
    public function checkout(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'plan_code' => 'required|string|max:30',
            'period' => 'in:monthly,yearly',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $plan = SubscriptionPlan::findByCode((string) $request->input('plan_code'));
        if ($plan === null) {
            Response::error('Unknown plan.', 'INVALID_PLAN', 422);
        }
        $period = (string) $request->input('period', 'monthly');
        $months = $period === 'yearly' ? 12 : 1;
        $subscription = Subscription::create(
            (int) $pair['id'],
            (int) $plan['id'],
            Subscription::STATUS_ACTIVE,
            date('Y-m-d'),
            date('Y-m-d', strtotime('+' . $months . ' months'))
        );
        $amount = $period === 'yearly' ? $plan['yearly_price'] : $plan['monthly_price'];
        $checkout = PaymentService::checkout((int) $pair['id'], (int) $subscription['id'], (float) $amount, $period);
        Response::success($checkout, 'Checkout created.');
    }

    /**
     * POST /payments/webhook — secure gateway webhook.
     * Verifies signature (sha512 secret+body) and handles events idempotently.
     */
    public function webhook(Request $request): void
    {
        $rawBody = file_get_contents('php://input') ?: '{}';
        $provider = (string) $request->input('provider', PaymentService::provider());
        $signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? $_SERVER['HTTP_VERIF_HASH'] ?? '');

        // Mock provider: legacy {provider, reference} flow.
        if ($provider === 'mock') {
            $reference = (string) $request->input('reference', '');
            if ($reference === '') {
                Response::error('reference is required.', 'VALIDATION_ERROR', 422);
            }
            $ok = PaymentService::completePayment($reference);
            if ($ok) {
                $payment = Payment::findByReference($reference);
                if ($payment !== null) {
                    BillingService::onPaymentSuccess((int) $payment['subscription_id'], $reference);
                }
            }
            Response::success(['verified' => $ok], $ok ? 'Payment completed.' : 'Payment not found.', $ok ? 200 : 404);
        }

        // Real gateways: verify signature.
        if ($signature === '') {
            Response::error('Missing webhook signature.', 'UNAUTHORIZED', 401);
        }
        if (!PaymentGatewayService::verifyWebhookSignature($provider, $rawBody, $signature)) {
            Response::error('Invalid webhook signature.', 'UNAUTHORIZED', 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            Response::error('Invalid webhook payload.', 'VALIDATION_ERROR', 422);
        }
        $result = PaymentGatewayService::handleWebhook($provider, $payload);
        Response::success($result, 'Webhook handled.');
    }

    /**
     * POST /admin/payments/verify  {reference, provider?}
     */
    public function adminVerify(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'payments.manage');
        $reference = (string) $request->input('reference');
        $provider = (string) $request->input('provider', PaymentService::provider());
        $result = PaymentGatewayService::verify($provider, $reference);
        if ($result === null) {
            Response::error('Payment verification failed.', 'NOT_FOUND', 404);
        }
        if (!empty($result['verified']) && isset($result['payment'])) {
            Payment::markCompleted((int) $result['payment']['id']);
            BillingService::onPaymentSuccess((int) $result['payment']['subscription_id'], $reference);
        }
        ActivityLogService::log((int) $request->admin['id'], 'payments.verify', 'payment', null, ['reference' => $reference, 'provider' => $provider], $request->ip());
        Response::success(['verified' => true, 'result' => $result], 'Payment verified.');
    }

    /**
     * GET /admin/payments?status=&provider=&subscription_id=&limit=&offset=
     */
    public function adminIndex(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'payments.view');
        $status = (string) $request->input('status', '');
        $provider = (string) $request->input('provider', '');
        $subscriptionId = (int) $request->input('subscription_id', 0);
        $data = Payment::list(
            $status !== '' ? $status : null,
            $provider !== '' ? $provider : null,
            $subscriptionId > 0 ? $subscriptionId : null,
            (int) $request->input('limit', 50),
            (int) $request->input('offset', 0)
        );
        Response::success($data);
    }

    /**
     * POST /admin/payments/flag-fraud  {payment_id, user_id, couple_id, ip, device}
     */
    public function adminFlagFraud(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'fraud.view');
        FraudDetectionService::evaluatePayment(
            (int) $request->input('payment_id'),
            (int) $request->input('user_id'),
            (int) $request->input('couple_id'),
            (string) $request->input('ip', $request->ip()),
            (string) $request->input('device', '')
        );
        Response::success(['message' => 'Fraud signals evaluated.']);
    }

    /**
     * GET /payments/history (mobile)
     */
    public function history(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(['payments' => Payment::listForCouple((int) $pair['id'])]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
