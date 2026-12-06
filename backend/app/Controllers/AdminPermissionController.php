<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminPermission;
use Emberlyn\Models\AdminRole;
use Emberlyn\Models\AdminUser;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\Validator;

/**
 * Phase 11 — Permission management & role/user assignment.
 */
final class AdminPermissionController
{
    /**
     * GET /admin/permissions — full catalog (grouped) + role mappings.
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'permissions.manage');
        $permissions = AdminPermission::all();
        $roles = AdminRole::all();
        $rolePermissions = [];
        foreach ($roles as $role) {
            $rolePermissions[(int) $role['id']] = AdminRole::permissionIdsFor((int) $role['id']);
        }
        Response::success([
            'permissions' => AdminPermission::grouped(),
            'flat' => $permissions,
            'roles' => $roles,
            'role_permissions' => $rolePermissions,
        ]);
    }

    /**
     * POST /admin/permissions/assign — { role_id, permission_ids: int[] }
     */
    public function assign(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'permissions.manage');
        $errors = Validator::validate($request->all(), ['role_id' => 'required|integer']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $roleId = (int) $request->input('role_id');
        $role = AdminRole::findById($roleId);
        if ($role === null) {
            Response::error('Role not found.', 'ROLE_NOT_FOUND', 404);
        }
        if ((int) $role['is_system'] === 1) {
            Response::error('System role permissions are fixed.', 'SYSTEM_ROLE', 403);
        }
        $permissionIds = $request->input('permission_ids');
        $permissionIds = is_array($permissionIds) ? array_map('intval', $permissionIds) : [];
        AdminRole::assignPermissions($roleId, $permissionIds);
        ActivityLogService::log(
            (int) $request->admin['id'],
            'permissions.assign',
            'admin_role',
            $roleId,
            ['role_name' => $role['role_name'], 'permissions' => $permissionIds],
            $request->ip()
        );
        Response::success(['role_permissions' => AdminRole::permissionIdsFor($roleId)], 'Permissions updated.');
    }

    /**
     * POST /admin/permissions/user-roles — { admin_id, role_ids: int[] }
     * Assign roles to an admin user.
     */
    public function userRoles(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'admins.manage');
        $errors = Validator::validate($request->all(), ['admin_id' => 'required|integer']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $adminId = (int) $request->input('admin_id');
        $target = AdminUser::findById($adminId);
        if ($target === null) {
            Response::error('Admin not found.', 'ADMIN_NOT_FOUND', 404);
        }
        $roleIds = $request->input('role_ids');
        $roleIds = is_array($roleIds) ? array_map('intval', $roleIds) : [];

        $db = \Emberlyn\Config\Database::connection();
        $db->prepare('DELETE FROM admin_user_roles WHERE admin_id = :admin_id')->execute(['admin_id' => $adminId]);
        $stmt = $db->prepare('INSERT IGNORE INTO admin_user_roles (admin_id, role_id) VALUES (:admin_id, :role_id)');
        foreach (array_unique($roleIds) as $roleId) {
            if (AdminRole::findById($roleId) !== null) {
                $stmt->execute(['admin_id' => $adminId, 'role_id' => $roleId]);
            }
        }
        ActivityLogService::log((int) $request->admin['id'], 'admins.roles', 'admin_user', $adminId, ['roles' => $roleIds], $request->ip());
        Response::success(['roles' => AdminUser::roleNamesFor($adminId)], 'Roles updated.');
    }
}
