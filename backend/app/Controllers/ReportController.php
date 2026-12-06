<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\ReportService;

/**
 * Phase 12 — Abuse reports console.
 */
final class ReportController
{
    /**
     * POST /reports/create  (mobile) — {reported_entity_type, reported_entity_id, reason, details}
     */
    public function create(Request $request): void
    {
        $data = [
            'reported_entity_type' => (string) $request->input('reported_entity_type'),
            'reported_entity_id' => (int) $request->input('reported_entity_id', 0),
            'reason' => (string) $request->input('reason', 'abuse'),
            'details' => (string) $request->input('details', ''),
        ];
        $report = ReportService::submit((int) $request->user['id'], $data);
        Response::success(['message' => 'Report submitted', 'report_id' => (int) $report['id']]);
    }

    /**
     * GET /admin/reports?status=&entity_type=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $params = [
            'status' => (string) $request->input('status', ''),
            'entity_type' => (string) $request->input('entity_type', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(ReportService::list($params));
    }

    /**
     * GET /admin/reports/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $report = ReportService::show((int) $request->params['id']);
        if ($report === null) {
            Response::error('Report not found', 40406, 404);
            return;
        }
        Response::success($report);
    }

    /**
     * PUT /admin/reports/update-status  {id, status}
     */
    public function updateStatus(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $id = (int) $request->input('id');
        $status = (string) $request->input('status');
        ReportService::updateStatus($id, $status, (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'reports.update_status', 'abuse_report', $id, ['status' => $status], $request->ip());
        Response::success(['message' => 'Report updated', 'id' => $id]);
    }
}
