<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\FraudEvent;

/**
 * Phase 14 — Fraud detection signals.
 *
 * Flags suspicious patterns: multi-account exploitation, unusual payment
 * frequency, repeated failed payments, refund-rate abuse, IP/device mismatches.
 * Records into fraud_events for admin triage.
 */
final class FraudDetectionService
{
    /**
     * Evaluate a payment event for fraud signals.
     */
    public static function evaluatePayment(int $paymentId, int $userId, int $coupleId, string $ip, string $device = ''): void
    {
        self::checkPaymentFrequency($userId, $coupleId);
        self::checkFailedPayments($userId, $coupleId);
        self::checkRefundPattern($userId, $coupleId);
        self::checkMultiAccount($userId, $coupleId, $ip, $device);
        self::checkIpMismatch($userId, $coupleId, $ip);
    }

    /**
     * Unusual payment frequency: > N payments in an hour for a user.
     */
    public static function checkPaymentFrequency(int $userId, int $coupleId): void
    {
        $max = (int) config('monetization.fraud.max_payments_per_hour', 10);
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM payments p JOIN subscriptions s ON s.id = p.subscription_id
             WHERE s.couple_id = :couple_id AND p.status != 'failed' AND p.created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        $stmt->execute(['couple_id' => $coupleId]);
        if ((int) $stmt->fetchColumn() > $max) {
            FraudEvent::record('payment_frequency', 'high', $userId, $coupleId, null, 'Unusual payment frequency', ['threshold' => $max]);
        }
    }

    /**
     * Repeated failed payments.
     */
    public static function checkFailedPayments(int $userId, int $coupleId): void
    {
        $max = (int) config('monetization.fraud.max_failed_payments_per_day', 5);
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM payments p JOIN subscriptions s ON s.id = p.subscription_id
             WHERE s.couple_id = :couple_id AND p.status = 'failed' AND p.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );
        $stmt->execute(['couple_id' => $coupleId]);
        if ((int) $stmt->fetchColumn() > $max) {
            FraudEvent::record('failed_payments', 'medium', $userId, $coupleId, null, 'Repeated failed payments', ['threshold' => $max]);
        }
    }

    /**
     * Refund-rate abuse: a user with a suspiciously high refund share.
     */
    public static function checkRefundPattern(int $userId, int $coupleId): void
    {
        $threshold = (float) config('monetization.fraud.refund_rate_threshold', 0.3);
        $db = Database::connection();
        $stmt = $db->prepare(
            "SELECT
                (SELECT COUNT(*) FROM payments p JOIN subscriptions s ON s.id = p.subscription_id
                 WHERE s.couple_id = :couple_id AND p.status = 'refunded') AS refunded,
                (SELECT COUNT(*) FROM payments p JOIN subscriptions s ON s.id = p.subscription_id
                 WHERE s.couple_id = :couple_id AND p.status = 'completed') AS completed"
        );
        $stmt->execute(['couple_id' => $coupleId]);
        $row = $stmt->fetch();
        $refunded = (int) ($row['refunded'] ?? 0);
        $completed = (int) ($row['completed'] ?? 0);
        if ($completed > 0 && ($refunded / ($completed + $refunded)) > $threshold) {
            FraudEvent::record('refund_pattern', 'medium', $userId, $coupleId, null, 'High refund rate', ['rate' => round($refunded / ($completed + $refunded), 4)]);
        }
    }

    /**
     * Multi-account exploitation: same device/IP active across many couples.
     */
    public static function checkMultiAccount(int $userId, int $coupleId, string $ip, string $device): void
    {
        if ($device === '' && $ip === '') {
            return;
        }
        $maxPairs = (int) config('monetization.fraud.max_active_pairs_per_device', 3);
        $db = Database::connection();
        $ident = $device !== '' ? $device : $ip;
        $stmt = $db->prepare(
            'SELECT COUNT(DISTINCT couple_id) FROM sessions s
             WHERE (s.device_info = :ident OR s.ip_address = :ident) AND s.revoked = 0
               AND s.couple_id IS NOT NULL'
        );
        $stmt->execute(['ident' => $ident]);
        $count = (int) $stmt->fetchColumn();
        if ($count > $maxPairs) {
            FraudEvent::record('multi_account', 'high', $userId, $coupleId, null, 'Multiple couples from one device/IP', ['couples' => $count, 'ident' => $ident]);
        }
    }

    /**
     * IP mismatch: user whose billing country differs from login IP region.
     * (Stub — requires geo-IP service; signals when enabled.)
     */
    public static function checkIpMismatch(int $userId, int $coupleId, string $ip): void
    {
        if (!(bool) config('monetization.fraud.ip_mismatch', true)) {
            return;
        }
        // Placeholder: flag when a user has payments from >1 distinct IP quickly.
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT s.ip_address) FROM sessions s
             JOIN subscriptions sub ON sub.couple_id = s.couple_id
             WHERE s.user_id = :user_id AND s.ip_address IS NOT NULL AND s.ip_address != ""'
        );
        $stmt->execute(['user_id' => $userId]);
        if ((int) $stmt->fetchColumn() >= 4) {
            FraudEvent::record('ip_mismatch', 'low', $userId, $coupleId, null, 'Many distinct login IPs', ['ip' => $ip]);
        }
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $severity = null, int $limit = 50, int $offset = 0): array
    {
        return FraudEvent::list($status, $severity, $limit, $offset);
    }

    public static function setStatus(int $id, string $status, int $adminId): void
    {
        FraudEvent::updateStatus($id, $status, $adminId);
        ActivityLogService::log($adminId, 'fraud.update_status', 'fraud_event', $id, ['status' => $status], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function dashboard(): array
    {
        return [
            'open' => FraudEvent::list('open', null, 100, 0)['total'],
            'high' => FraudEvent::list(null, 'high', 100, 0)['total'],
            'critical' => FraudEvent::list(null, 'critical', 100, 0)['total'],
        ];
    }
}
