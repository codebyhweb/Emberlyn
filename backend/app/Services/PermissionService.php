<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminUser;

/**
 * Phase 11 — Permission engine (RBAC).
 *
 * Permissions are the union of all roles assigned to an admin. The
 * super_admin role bypasses every check.
 */
final class PermissionService
{
    public const SUPER_ADMIN = 'super_admin';

    /**
     * All permission keys granted to an admin (union across roles).
     *
     * @return array<int, string>
     */
    public static function keysFor(int $adminId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT p.permission_key
             FROM admin_permissions p
             JOIN admin_role_permissions rp ON rp.permission_id = p.id
             JOIN admin_user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.admin_id = :admin_id'
        );
        $stmt->execute(['admin_id' => $adminId]);
        return array_map(static fn (array $r) => (string) $r['permission_key'], $stmt->fetchAll());
    }

    public static function isSuperAdmin(int $adminId): bool
    {
        return in_array(self::SUPER_ADMIN, AdminUser::roleNamesFor($adminId), true);
    }

    public static function hasPermission(int $adminId, string $permission): bool
    {
        if (self::isSuperAdmin($adminId)) {
            return true;
        }
        return in_array($permission, self::keysFor($adminId), true);
    }

    /**
     * Deny (403) when the admin lacks the permission.
     */
    public static function requirePermission(array $admin, string $permission): void
    {
        if (!self::hasPermission((int) $admin['id'], $permission)) {
            ActivityLogService::log(
                (int) $admin['id'],
                'security.permission_denied',
                'permission',
                null,
                ['permission' => $permission],
                $_SERVER['REMOTE_ADDR'] ?? null
            );
            SecurityMonitoringService::record(
                'permission_denied',
                'warning',
                (int) $admin['id'],
                ['permission' => $permission],
                $_SERVER['REMOTE_ADDR'] ?? null
            );
            Response::error('You do not have permission for this action.', 'FORBIDDEN', 403);
        }
    }
}
