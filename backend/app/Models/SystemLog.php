<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — Central log aggregation (app/error/ai/security/payment/admin).
 */
final class SystemLog
{
    public const TYPES = ['app', 'error', 'ai', 'security', 'payment', 'admin'];
    public const LEVELS = ['debug', 'info', 'warning', 'error', 'critical'];

    public static function write(string $logType, string $level, string $message, ?string $correlationId = null, ?array $context = null): void
    {
        Database::connection()->prepare(
            'INSERT INTO system_logs (uuid, log_type, level, message, correlation_id, context_json, created_at)
             VALUES (:uuid, :log_type, :level, :message, :correlation_id, :context, NOW())'
        )->execute([
            'uuid' => uuid(),
            'log_type' => in_array($logType, self::TYPES, true) ? $logType : 'app',
            'level' => in_array($level, self::LEVELS, true) ? $level : 'info',
            'message' => mb_substr($message, 0, 4000),
            'correlation_id' => $correlationId,
            'context' => $context !== null ? json_encode($context) : null,
        ]);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $logType = null, ?string $level = null, int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($logType !== null && $logType !== '') {
            $where[] = 'log_type = :type';
            $bind['type'] = $logType;
        }
        if ($level !== null && $level !== '') {
            $where[] = 'level = :level';
            $bind['level'] = $level;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM system_logs WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM system_logs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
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
     * Full-text search over messages.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function search(string $query, ?string $logType = null, ?string $level = null, int $limit = 100, int $offset = 0): array
    {
        $where = ['message LIKE :q'];
        $bind = ['q' => '%' . $query . '%'];
        if ($logType !== null && $logType !== '') {
            $where[] = 'log_type = :type';
            $bind['type'] = $logType;
        }
        if ($level !== null && $level !== '') {
            $where[] = 'level = :level';
            $bind['level'] = $level;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $sql = 'SELECT COUNT(*) FROM system_logs WHERE ' . implode(' AND ', $where);
        $count = Database::connection()->prepare($sql);
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM system_logs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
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
     * Trace logs by correlation id.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function byCorrelation(string $correlationId, int $limit = 200): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM system_logs WHERE correlation_id = :correlation_id ORDER BY id ASC LIMIT :limit'
        );
        $stmt->bindValue('correlation_id', $correlationId, \PDO::PARAM_STR);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Error counts per level in the last N hours (alerting).
     *
     * @return array<string, int>
     */
    public static function errorCountsSince(string $since): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT level, COUNT(*) AS total FROM system_logs
             WHERE level IN ("warning","error","critical") AND created_at >= :since
             GROUP BY level'
        );
        $stmt->execute(['since' => $since]);
        $out = ['warning' => 0, 'error' => 0, 'critical' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['level']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * Purge logs older than N days (retention).
     */
    public static function purgeOlderThan(int $days): int
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM system_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)'
        );
        $stmt->bindValue('days', $days, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }
}
