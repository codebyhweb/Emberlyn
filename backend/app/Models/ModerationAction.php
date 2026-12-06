<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Moderation action ledger.
 */
final class ModerationAction
{
    public static function record(?int $adminId, string $entityType, int $entityId, string $action, ?string $reason = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO moderation_actions (uuid, admin_id, entity_type, entity_id, action, reason)
             VALUES (:uuid, :admin_id, :entity_type, :entity_id, :action, :reason)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_id' => $adminId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list(?string $entityType = null, int $limit = 100): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($entityType !== null && $entityType !== '') {
            $where[] = 'm.entity_type = :entity';
            $bind['entity'] = $entityType;
        }
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT m.*, a.email AS admin_email FROM moderation_actions m
             LEFT JOIN admin_users a ON a.id = m.admin_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY m.id DESC LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'admin_id' => $r['admin_id'] !== null ? (int) $r['admin_id'] : null,
                'admin_email' => $r['admin_email'],
                'entity_type' => $r['entity_type'],
                'entity_id' => (int) $r['entity_id'],
                'action' => $r['action'],
                'reason' => $r['reason'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function historyForEntity(string $entityType, int $entityId, int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT m.*, a.email AS admin_email FROM moderation_actions m
             LEFT JOIN admin_users a ON a.id = m.admin_id
             WHERE m.entity_type = :entity AND m.entity_id = :id
             ORDER BY m.id DESC LIMIT :limit'
        );
        $stmt->bindValue('entity', $entityType, \PDO::PARAM_STR);
        $stmt->bindValue('id', $entityId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
