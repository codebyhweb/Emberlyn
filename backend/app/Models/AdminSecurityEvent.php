<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin security events (failed logins, lockouts, IP changes…).
 */
final class AdminSecurityEvent
{
    public static function record(string $eventType, string $severity, ?int $adminId = null, ?array $metadata = null, ?string $ip = null): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO admin_security_events (uuid, admin_id, event_type, severity, metadata_json, ip_address)
             VALUES (:uuid, :admin_id, :event_type, :severity, :metadata_json, :ip_address)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_id' => $adminId,
            'event_type' => $eventType,
            'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info',
            'metadata_json' => $metadata !== null ? json_encode($metadata) : null,
            'ip_address' => $ip,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list(?string $severity = null, int $limit = 100): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($severity !== null && $severity !== 'all' && in_array($severity, ['info', 'warning', 'critical'], true)) {
            $where[] = 'e.severity = :severity';
            $bind['severity'] = $severity;
        }
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT e.*, a.email AS admin_email FROM admin_security_events e
             LEFT JOIN admin_users a ON a.id = e.admin_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY e.id DESC LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            $metadata = json_decode((string) ($r['metadata_json'] ?? 'null'), true);
            return [
                'id' => (int) $r['id'],
                'admin_id' => $r['admin_id'] !== null ? (int) $r['admin_id'] : null,
                'admin_email' => $r['admin_email'],
                'event_type' => $r['event_type'],
                'severity' => $r['severity'],
                'metadata' => is_array($metadata) ? $metadata : null,
                'ip_address' => $r['ip_address'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }

    public static function countSince(string $eventType, string $since): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM admin_security_events WHERE event_type = :type AND created_at >= :since'
        );
        $stmt->execute(['type' => $eventType, 'since' => $since]);
        return (int) $stmt->fetchColumn();
    }

    public static function countCriticalSince(string $since): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM admin_security_events WHERE severity = "critical" AND created_at >= :since'
        );
        $stmt->execute(['since' => $since]);
        return (int) $stmt->fetchColumn();
    }
}
