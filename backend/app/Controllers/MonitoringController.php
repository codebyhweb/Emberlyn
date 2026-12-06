<?php

declare(strict_types=1);

namespace Aylam\Controllers;

use Aylam\Core\Request;
use Aylam\Core\Response;
use Aylam\Services\ActivityLogService;
use Aylam\Services\AlertService;
use Aylam\Services\HealthScoreService;
use Aylam\Services\PermissionService;

/**
 * Phase 15 — Monitoring / alerts / health (admin).
 */
final class MonitoringController
{
    /**
     * GET /admin/monitoring/alerts — recent alerts.
     */
    public function alerts(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        Response::success(['alerts' => AlertService::recent((int) $request->input('limit', 50))]);
    }

    /**
     * POST /admin/monitoring/evaluate — run alert evaluation now.
     */
    public function evaluate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $alerts = AlertService::evaluateAll(true);
        ActivityLogService::log((int) $request->admin['id'], 'monitoring.evaluate', null, null, ['alerts' => count($alerts)], $request->ip());
        Response::success(['alerts' => $alerts]);
    }

    /**
     * GET /admin/monitoring/health-score — lightweight score only.
     */
    public function healthScore(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        Response::success(['score' => HealthScoreService::score()]);
    }
}
