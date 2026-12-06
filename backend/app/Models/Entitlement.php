<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Feature entitlements (per-couple overrides).
 */
final class Entitlement
{
    public static function upsert(int $coupleId, string $feature, bool $granted, ?string $reason = null, ?string $expiresAt = null, ?int $createdBy = null): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO entitlements (uuid, couple_id, feature, granted, reason, expires_at, created_by)
             VALUES (:uuid, :couple_id, :feature, :granted, :reason, :expires_at, :created_by)
             ON DUPLICATE KEY UPDATE granted = VALUES(granted), reason = VALUES(reason),
                                     expires_at = VALUES(expires_at), created_by = VALUES(created_by)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'couple_id' => $coupleId,
            'feature' => $feature,
            'granted' => $granted ? 1 : 0,
            'reason' => $reason,
            'expires_at' => $expiresAt,
            'created_by' => $createdBy,
        ]);
    }

    public static function delete(int $coupleId, string $feature): void
    {
        Database::connection()->prepare(
            'DELETE FROM entitlements WHERE couple_id = :couple_id AND feature = :feature'
        )->execute(['couple_id' => $coupleId, 'feature' => $feature]);
    }

    /**
     * All effective overrides for a couple: feature => granted (bool).
     *
     * @return array<string, bool>
     */
    public static function forCouple(int $coupleId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT feature, granted FROM entitlements
             WHERE couple_id = :couple_id AND (expires_at IS NULL OR expires_at >= CURDATE())'
        );
        $stmt->execute(['couple_id' => $coupleId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['feature']] = (int) $row['granted'] === 1;
        }
        return $out;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?int $coupleId = null, ?string $feature = null, int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($coupleId !== null && $coupleId > 0) {
            $where[] = 'couple_id = :couple';
            $bind['couple'] = $coupleId;
        }
        if ($feature !== null && $feature !== '') {
            $where[] = 'feature = :feature';
            $bind['feature'] = $feature;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM entitlements WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT e.*, a.email AS created_by_email FROM entitlements e
             LEFT JOIN admin_users a ON a.id = e.created_by
             WHERE ' . implode(' AND ', $where) . ' ORDER BY e.id DESC LIMIT :limit OFFSET :offset'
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
