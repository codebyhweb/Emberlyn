<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AdminSecurityEvent;
use Emberlyn\Models\AdminSession;
use Emberlyn\Models\AdminUser;

/**
 * Phase 11 — Security monitoring: events, alerts, dashboard metrics.
 */
final class SecurityMonitoringService
{
    public static function record(string $eventType, string $severity, ?int $adminId = null, ?array $metadata = null, ?string $ip = null): void
    {
        AdminSecurityEvent::record($eventType, $severity, $adminId, $metadata, $ip);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function events(?string $severity = null, int $limit = 100): array
    {
        return AdminSecurityEvent::list($severity, $limit);
    }

    /**
     * Security alerts = warning + critical events in the last 24h.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function alerts(): array
    {
        return AdminSecurityEvent::list(null, 100);
    }

    /**
     * Security dashboard headline metrics.
     */
    public static function dashboard(): array
    {
        $dayAgo = date('Y-m-d H:i:s', strtotime('-24 hours'));
        return [
            'active_admins' => AdminUser::listWithRoles('', 1) === [] ? 0 : count(AdminUser::listWithRoles('', 1000)),
            'active_sessions' => AdminSession::countActive(),
            'failed_logins_24h' => AdminSecurityEvent::countSince('failed_login', $dayAgo),
            'security_alerts_24h' => AdminSecurityEvent::countCriticalSince($dayAgo),
            'locked_accounts' => count(array_filter(AdminUser::listWithRoles('', 1000), static fn (array $a) => $a['status'] === 'suspended')),
        ];
    }
}
