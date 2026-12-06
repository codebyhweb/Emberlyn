<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminRole;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\Validator;

/**
 * Phase 11 — Role management (RBAC).
 */
final class AdminRoleController
{
    /**
     * GET /admin/roles
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'roles.manage');
        Response::success(['roles' => AdminRole::all()]);
    }

    /**
     * POST /admin/roles/create — { role_name, description? }
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'roles.manage');
        $errors = Validator::validate($request->all(), [
            'role_name' => 'required|string|max:80',
            'description' => 'string|max:255',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $name = trim((string) $request->input('role_name'));
        if (AdminRole::findByName($name) !== null) {
            Response::error('A role with this name already exists.', 'ROLE_EXISTS', 409);
        }
        $role = AdminRole::create($name, $request->input('description') !== null ? (string) $request->input('description') : null);
        ActivityLogService::log((int) $request->admin['id'], 'roles.create', 'admin_role', (int) $role['id'], ['role_name' => $name], $request->ip());
        Response::success(['role' => $role], 'Role created.', 201);
    }

    /**
     * PUT /admin/roles/update — { id, role_name?, description? }
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'roles.manage');
        $id = (int) $request->input('id', 0);
        $role = AdminRole::findById($id);
        if ($role === null) {
            Response::error('Role not found.', 'ROLE_NOT_FOUND', 404);
        }
        if ((int) $role['is_system'] === 1) {
            Response::error('System roles cannot be edited.', 'SYSTEM_ROLE', 403);
        }
        $errors = Validator::validate($request->all(), [
            'role_name' => 'string|max:80',
            'description' => 'string|max:255',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $fields = [];
        foreach (['role_name', 'description'] as $key) {
            if (array_key_exists($key, $request->all())) {
                $fields[$key] = $request->input($key);
            }
        }
        AdminRole::update($id, $fields);
        ActivityLogService::log((int) $request->admin['id'], 'roles.update', 'admin_role', $id, $fields, $request->ip());
        Response::success(['role' => AdminRole::findById($id)], 'Role updated.');
    }

    /**
     * DELETE /admin/roles/delete — { id }
     */
    public function delete(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'roles.manage');
        $id = (int) $request->input('id', 0);
        $role = AdminRole::findById($id);
        if ($role === null) {
            Response::error('Role not found.', 'ROLE_NOT_FOUND', 404);
        }
        if ((int) $role['is_system'] === 1) {
            Response::error('System roles cannot be deleted.', 'SYSTEM_ROLE', 403);
        }
        AdminRole::delete($id);
        ActivityLogService::log((int) $request->admin['id'], 'roles.delete', 'admin_role', $id, ['role_name' => $role['role_name']], $request->ip());
        Response::success(null, 'Role deleted.');
    }
}
