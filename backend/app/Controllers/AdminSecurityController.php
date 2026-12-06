<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\SecurityMonitoringService;

/**
 * Phase 11 — Security center: events, alerts, dashboard, activity log.
 */
final class AdminSecurityController
{
    /**
     * GET /admin/security/events?severity=&limit=
     */
    public function events(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'security.view');
        $severity = (string) $request->input('severity', 'all');
        $limit = (int) $request->input('limit', 100);
        Response::success(['events' => SecurityMonitoringService::events($severity, $limit)]);
    }

    /**
     * GET /admin/security/alerts
     */
    public function alerts(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'security.view');
        Response::success(['alerts' => SecurityMonitoringService::alerts()]);
    }

    /**
     * GET /admin/security/dashboard — headline security metrics.
     */
    public function dashboard(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'security.view');
        Response::success(SecurityMonitoringService::dashboard());
    }

    /**
     * GET /admin/activity — admin audit logs (paginated).
     */
    public function activity(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'audit.view');
        $action = (string) $request->input('action', '');
        $adminId = (int) $request->input('admin_id', 0);
        $limit = (int) $request->input('limit', 50);
        $offset = (int) $request->input('offset', 0);
        Response::success(ActivityLogService::list($action !== '' ? $action : null, $adminId > 0 ? $adminId : null, $limit, $offset));
    }
}
