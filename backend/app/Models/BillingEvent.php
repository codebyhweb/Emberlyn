<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Billing event audit trail.
 */
final class BillingEvent
{
    public static function record(string $eventType, ?int $subscriptionId = null, ?int $paymentId = null, ?array $metadata = null): void
    {
        Database::connection()->prepare(
            'INSERT INTO billing_events (uuid, event_type, subscription_id, payment_id, metadata_json)
             VALUES (:uuid, :event_type, :subscription_id, :payment_id, :metadata)'
        )->execute([
            'uuid' => uuid(),
            'event_type' => $eventType,
            'subscription_id' => $subscriptionId,
            'payment_id' => $paymentId,
            'metadata' => $metadata !== null ? json_encode($metadata) : null,
        ]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $eventType = null, int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($eventType !== null && $eventType !== '') {
            $where[] = 'event_type = :type';
            $bind['type'] = $eventType;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM billing_events WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM billing_events WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }
}
