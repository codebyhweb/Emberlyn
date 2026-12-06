<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\BillingEvent;
use Emberlyn\Models\Payment;
use Emberlyn\Models\Refund;
use Emberlyn\Models\RevenueLedger;

/**
 * Phase 14 — Refund workflow: create, approve, process.
 */
final class RefundService
{
    /**
     * Create a refund request (full or partial) for a payment.
     */
    public static function create(int $paymentId, float $amount, string $reason, string $reasonCode, int $requestedBy): array
    {
        $payment = Payment::findById($paymentId);
        if ($payment === null) {
            abort(404, 'Payment not found.', 'NOT_FOUND');
        }
        if ($payment['status'] !== 'completed') {
            abort(422, 'Only completed payments can be refunded.', 'INVALID_PAYMENT');
        }
        if ($amount <= 0 || $amount > (float) $payment['amount']) {
            abort(422, 'Refund amount must be between 0 and the payment amount.', 'INVALID_AMOUNT');
        }

        $refund = Refund::create([
            'payment_id' => $paymentId,
            'subscription_id' => (int) $payment['subscription_id'],
            'amount' => $amount,
            'currency' => $payment['currency'],
            'reason' => $reason,
            'reason_code' => $reasonCode,
            'requested_by' => $requestedBy,
        ]);
        BillingEvent::record('refund.requested', (int) $payment['subscription_id'], $paymentId, ['refund_id' => (int) $refund['id'], 'amount' => $amount, 'reason' => $reason]);

        // Auto-process if it's a mock gateway (no external refund API).
        if (PaymentService::provider() === 'mock') {
            self::process((int) $refund['id']);
        }
        return Refund::findById((int) $refund['id']) ?? $refund;
    }

    /**
     * Approve a pending refund.
     */
    public static function approve(int $refundId, int $adminId): array
    {
        $refund = Refund::findById($refundId);
        if ($refund === null) {
            abort(404, 'Refund not found.', 'NOT_FOUND');
        }
        Refund::approve($refundId, $adminId);
        self::process($refundId);
        BillingEvent::record('refund.approved', $refund['subscription_id'], (int) $refund['payment_id'], ['refund_id' => $refundId, 'admin_id' => $adminId]);
        return Refund::findById($refundId) ?? $refund;
    }

    /**
     * Reject a refund.
     */
    public static function reject(int $refundId, int $adminId): array
    {
        Refund::reject($refundId, $adminId);
        return Refund::findById($refundId) ?? ['id' => $refundId];
    }

    /**
     * Process a refund: mark payment refunded, post negative ledger entry,
     * and mark linked invoices refunded.
     */
    public static function process(int $refundId): void
    {
        $refund = Refund::findById($refundId);
        if ($refund === null) {
            return;
        }
        Refund::process($refundId);
        Payment::markRefunded((int) $refund['payment_id']);
        RevenueLedger::record('refund', -1 * (float) $refund['amount'], $refund['currency'], 'refund', $refundId, 'Refund ' . $refund['reason']);

        // Refund the most recent unpaid/paid invoice for the subscription.
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            "SELECT id FROM invoices WHERE subscription_id = :sid AND status IN ('issued','paid') ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['sid' => $refund['subscription_id']]);
        $invoiceId = $stmt->fetchColumn();
        if ($invoiceId !== false) {
            \Emberlyn\Config\Database::connection()->prepare("UPDATE invoices SET status = 'refunded' WHERE id = :id")
                ->execute(['id' => (int) $invoiceId]);
        }
        BillingEvent::record('refund.processed', $refund['subscription_id'], (int) $refund['payment_id'], ['refund_id' => $refundId, 'amount' => $refund['amount']]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, int $limit = 50, int $offset = 0): array
    {
        return Refund::list($status, $limit, $offset);
    }
}
