<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\AIOpsService;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\CostControlService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 15 — AI operations control center (admin).
 */
final class AIOpsController
{
    /**
     * GET /admin/ai-ops/usage?from=&to=
     */
    public function usage(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'aiops.view');
        $to = (string) $request->input('to', date('Y-m-d'));
        $from = (string) $request->input('from', date('Y-m-d', strtotime('-29 days')));
        Response::success(AIOpsService::dashboard($from . ' 00:00:00', $to . ' 23:59:59'));
    }

    /**
     * GET /admin/ai-ops/costs?from=&to=
     */
    public function costs(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'aiops.view');
        $to = (string) $request->input('to', date('Y-m-d'));
        $from = (string) $request->input('from', date('Y-m-d', strtotime('-29 days')));
        Response::success(CostControlService::breakdown($from . ' 00:00:00', $to . ' 23:59:59'));
    }

    /**
     * POST /admin/ai-ops/switch-model  {tier, model}
     */
    public function switchModel(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'aiops.manage');
        $tier = (string) $request->input('tier');
        $model = (string) $request->input('model');
        AIOpsService::switchModel($tier, $model);
        ActivityLogService::log((int) $request->admin['id'], 'aiops.switch_model', 'model_tier', null, ['tier' => $tier, 'model' => $model], $request->ip());
        Response::success(['message' => 'Model switched.', 'tier' => $tier, 'model' => $model]);
    }

    /**
     * POST /admin/ai-ops/cost-control — run cost governance now.
     */
    public function costControl(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'aiops.manage');
        $applied = CostControlService::enforce();
        ActivityLogService::log((int) $request->admin['id'], 'aiops.cost_control', null, null, ['applied' => $applied], $request->ip());
        Response::success(['applied' => $applied], 'Cost control run.');
    }
}
