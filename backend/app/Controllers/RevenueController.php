<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\MetricsAggregationService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\RevenueAnalyticsService;

/**
 * Phase 13/14 — Revenue analytics (admin).
 */
final class RevenueController
{
    /**
     * GET /admin/revenue — full revenue dashboard (MRR/ARR/ARPU/LTV/churn…).
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        Response::success(MetricsAggregationService::revenueOverview());
    }

    /**
     * GET /admin/revenue/mrr — MRR series.
     */
    public function mrr(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        Response::success([
            'current' => round(MetricsAggregationService::mrr(), 2),
            'series' => MetricsAggregationService::mrrSeries((int) $request->input('months', 12)),
        ]);
    }

    /**
     * GET /admin/revenue/arr — ARR series.
     */
    public function arr(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        Response::success([
            'current' => round(MetricsAggregationService::arr(), 2),
            'series' => MetricsAggregationService::arrSeries((int) $request->input('years', 3)),
        ]);
    }

    /**
     * GET /admin/revenue/ledger?entry_type=&limit=&offset=
     */
    public function ledger(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'finance.view');
        $entryType = (string) $request->input('entry_type', '');
        Response::success(RevenueAnalyticsService::ledger($entryType !== '' ? $entryType : null, (int) $request->input('limit', 100), (int) $request->input('offset', 0)));
    }
}
