<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\MetricsAggregationService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 13 — Growth & executive analytics (admin).
 */
final class GrowthController
{
    /**
     * GET /admin/analytics/growth — executive dashboard payload.
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $date = (string) $request->input('date', date('Y-m-d'));
        Response::success(MetricsAggregationService::executive($date));
    }

    /**
     * GET /admin/analytics/product — feature usage, engagement, funnel.
     */
    public function product(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $to = (string) $request->input('to', date('Y-m-d'));
        $from = (string) $request->input('from', date('Y-m-d', strtotime('-29 days')));
        Response::success([
            'from' => $from,
            'to' => $to,
            'feature_usage' => MetricsAggregationService::featureUsage($from, $to),
            'funnel' => MetricsAggregationService::funnel($from, $to),
            'engagement' => MetricsAggregationService::engagement($from, $to),
        ]);
    }

    /**
     * GET /admin/analytics/users — user growth, active users, geo, device, os, version.
     */
    public function users(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $to = (string) $request->input('to', date('Y-m-d'));
        $from = (string) $request->input('from', date('Y-m-d', strtotime('-29 days')));
        Response::success(MetricsAggregationService::userAnalytics($from, $to));
    }
}
