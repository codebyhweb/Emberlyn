<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Fraud signal ledger.
 */
final class FraudEvent
{
    public static function record(string $eventType, string $severity, ?int $userId = null, ?int $coupleId = null, ?int $paymentId = null, ?string $reason = null, ?array $metadata = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO fraud_events (uuid, event_type, severity, user_id, couple_id, payment_id, reason, metadata_json, status)
             VALUES (:uuid, :event_type, :severity, :user_id, :couple_id, :payment_id, :reason, :metadata, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'event_type' => $eventType,
            'severity' => $severity,
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'payment_id' => $paymentId,
            'reason' => $reason,
            'metadata' => $metadata !== null ? json_encode($metadata) : null,
            'status' => 'open',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM fraud_events WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function updateStatus(int $id, string $status, ?int $reviewedBy = null): void
    {
        Database::connection()->prepare(
            'UPDATE fraud_events SET status = :status, reviewed_by = :reviewed_by, reviewed_at = NOW() WHERE id = :id'
        )->execute(['id' => $id, 'status' => $status, 'reviewed_by' => $reviewedBy]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $severity = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 'status = :status';
            $bind['status'] = $status;
        }
        if ($severity !== null && $severity !== '') {
            $where[] = 'severity = :severity';
            $bind['severity'] = $severity;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM fraud_events WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM fraud_events WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $meta = json_decode((string) $row['metadata_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'event_type' => $row['event_type'],
            'severity' => $row['severity'],
            'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'couple_id' => $row['couple_id'] !== null ? (int) $row['couple_id'] : null,
            'payment_id' => $row['payment_id'] !== null ? (int) $row['payment_id'] : null,
            'reason' => $row['reason'],
            'metadata' => is_array($meta) ? $meta : null,
            'status' => $row['status'],
            'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
            'reviewed_at' => $row['reviewed_at'],
            'created_at' => $row['created_at'],
        ];
    }
}
