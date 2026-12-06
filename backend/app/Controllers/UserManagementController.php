<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\AdminNotesService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\UserManagementService;

/**
 * Phase 12 — User management console.
 */
final class UserManagementController
{
    /**
     * GET /admin/users?q=&status=&verified=&id=&email=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.view');
        $params = [
            'q' => (string) $request->input('q', ''),
            'id' => (int) $request->input('id', 0),
            'email' => (string) $request->input('email', ''),
            'status' => (string) $request->input('status', ''),
            'verified' => (string) $request->input('verified', ''),
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(UserManagementService::search($params));
    }

    /**
     * GET /admin/users/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.view');
        $profile = UserManagementService::profile((int) $request->params['id']);
        if ($profile === null) {
            Response::error('User not found', 40404, 404);
            return;
        }
        $profile['notes'] = AdminNotesService::listForTarget('user', (int) $request->params['id']);
        Response::success($profile);
    }

    /**
     * PUT /admin/users/suspend  {user_id, reason}
     */
    public function suspend(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.delete');
        $userId = (int) $request->input('user_id');
        UserManagementService::suspend($userId);
        ActivityLogService::log((int) $request->admin['id'], 'users.suspend', 'user', $userId, [
            'reason' => (string) $request->input('reason', ''),
        ], $request->ip());
        Response::success(['message' => 'User suspended', 'user_id' => $userId]);
    }

    /**
     * PUT /admin/users/reactivate  {user_id}
     */
    public function reactivate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.edit');
        $userId = (int) $request->input('user_id');
        UserManagementService::reactivate($userId);
        ActivityLogService::log((int) $request->admin['id'], 'users.reactivate', 'user', $userId, [], $request->ip());
        Response::success(['message' => 'User reactivated', 'user_id' => $userId]);
    }

    /**
     * POST /admin/users/force-logout  {user_id}
     */
    public function forceLogout(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.delete');
        $userId = (int) $request->input('user_id');
        UserManagementService::suspend($userId);
        ActivityLogService::log((int) $request->admin['id'], 'users.force_logout', 'user', $userId, [], $request->ip());
        Response::success(['message' => 'All sessions revoked', 'user_id' => $userId]);
    }

    /**
     * PUT /admin/users/verify  {user_id, verified}
     */
    public function verify(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.edit');
        $userId = (int) $request->input('user_id');
        UserManagementService::verify($userId);
        ActivityLogService::log((int) $request->admin['id'], 'users.verify', 'user', $userId, [], $request->ip());
        Response::success(['message' => 'User verified', 'user_id' => $userId]);
    }

    /**
     * POST /admin/users/reset-link  {user_id}
     */
    public function resetLink(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'users.edit');
        $userId = (int) $request->input('user_id');
        $token = UserManagementService::resetLink($userId);
        ActivityLogService::log((int) $request->admin['id'], 'users.reset_link', 'user', $userId, [], $request->ip());
        Response::success(['reset_token' => $token]);
    }
}
