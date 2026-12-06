<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminSession;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 11 — Session management (view own/all sessions, terminate).
 */
final class AdminSessionController
{
    /**
     * GET /admin/sessions?all=1 — own sessions, or all when permitted.
     */
    public function index(Request $request): void
    {
        $admin = $request->admin;
        $all = (int) $request->input('all', 0) === 1;
        if ($all) {
            PermissionService::requirePermission($admin, 'security.view');
            Response::success(['sessions' => AdminSession::listAll()]);
        }
        Response::success(['sessions' => AdminSession::listForAdmin((int) $admin['id'])]);
    }

    /**
     * DELETE /admin/sessions/{id} — terminate a session (own or any with security.view).
     */
    public function destroy(Request $request): void
    {
        $admin = $request->admin;
        $id = (int) ($request->params['id'] ?? 0);
        $session = AdminSession::findById($id);
        if ($session === null) {
            Response::error('Session not found.', 'SESSION_NOT_FOUND', 404);
        }
        $isOwn = (int) $session['admin_id'] === (int) $admin['id'];
        if (!$isOwn) {
            PermissionService::requirePermission($admin, 'security.view');
        }
        AdminSession::revoke($id);
        ActivityLogService::log((int) $admin['id'], 'sessions.revoke', 'admin_session', $id, ['own' => $isOwn], $request->ip());
        Response::success(null, 'Session terminated.');
    }
}
