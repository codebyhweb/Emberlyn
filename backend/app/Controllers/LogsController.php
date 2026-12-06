<?php

declare(strict_types=1);

namespace Aylam\Controllers;

use Aylam\Core\Request;
use Aylam\Core\Response;
use Aylam\Services\LogAggregationService;
use Aylam\Services\PermissionService;

/**
 * Phase 15 — Log aggregation explorer (admin).
 */
final class LogsController
{
    /**
     * GET /admin/logs?type=&level=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'logs.view');
        $type = (string) $request->input('type', '');
        $level = (string) $request->input('level', '');
        Response::success(LogAggregationService::list($type !== '' ? $type : null, $level !== '' ? $level : null, (int) $request->input('limit', 100), (int) $request->input('offset', 0)));
    }

    /**
     * GET /admin/logs/search?q=&type=&level=&limit=&offset=
     */
    public function search(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'logs.view');
        $q = (string) $request->input('q', '');
        $type = (string) $request->input('type', '');
        $level = (string) $request->input('level', '');
        Response::success(LogAggregationService::search($q, $type !== '' ? $type : null, $level !== '' ? $level : null, (int) $request->input('limit', 100), (int) $request->input('offset', 0)));
    }

    /**
     * GET /admin/logs/trace?correlation_id=
     */
    public function trace(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'logs.view');
        $correlationId = (string) $request->input('correlation_id');
        Response::success(['logs' => LogAggregationService::trace($correlationId)]);
    }
}
