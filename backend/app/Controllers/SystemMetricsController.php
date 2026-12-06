<?php

declare(strict_types=1);

namespace Aylam\Controllers;

use Aylam\Core\Request;
use Aylam\Core\Response;
use Aylam\Services\HealthScoreService;
use Aylam\Services\MonitoringService;
use Aylam\Services\PermissionService;

/**
 * Phase 15 — System metrics & health (admin).
 */
final class SystemMetricsController
{
    /**
     * GET /admin/system/metrics?from=&to=
     */
    public function metrics(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $to = (string) $request->input('to', date('Y-m-d H:i:s'));
        $from = (string) $request->input('from', date('Y-m-d H:i:s', time() - 24 * 3600));
        Response::success(MonitoringService::metrics($from, $to));
    }

    /**
     * GET /admin/system/health
     */
    public function health(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        Response::success(HealthScoreService::health());
    }

    /**
     * GET /admin/system/infrastructure
     */
    public function infrastructure(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $infra = MonitoringService::infrastructure();
        $infra['database'] = MonitoringService::database();
        Response::success($infra);
    }
}
