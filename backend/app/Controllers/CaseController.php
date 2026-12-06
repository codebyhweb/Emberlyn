<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\CaseManagementService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 12 — Investigation cases console.
 */
final class CaseController
{
    /**
     * GET /admin/cases?status=&case_type=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $params = [
            'status' => (string) $request->input('status', ''),
            'case_type' => (string) $request->input('case_type', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(CaseManagementService::list($params));
    }

    /**
     * GET /admin/cases/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $data = CaseManagementService::show((int) $request->params['id']);
        if ($data['case'] === null) {
            Response::error('Case not found', 40408, 404);
            return;
        }
        Response::success($data);
    }

    /**
     * POST /admin/cases/create  {case_type, related_entity_type, related_entity_id, assigned_admin_id}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $data = [
            'case_type' => (string) $request->input('case_type', 'other'),
            'related_entity_type' => (string) $request->input('related_entity_type', ''),
            'related_entity_id' => (int) $request->input('related_entity_id', 0),
            'assigned_admin_id' => (int) $request->input('assigned_admin_id', (int) $request->admin['id']),
        ];
        $case = CaseManagementService::create($request->admin, $data);
        Response::success(['message' => 'Case created', 'case' => $case]);
    }

    /**
     * PUT /admin/cases/update  {case_id, status, assigned_admin_id}
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $caseId = (int) $request->input('case_id');
        $status = (string) $request->input('status');
        $assigned = (int) $request->input('assigned_admin_id', 0);
        CaseManagementService::update($caseId, $status, $assigned > 0 ? $assigned : null);
        ActivityLogService::log((int) $request->admin['id'], 'cases.update', 'investigation_case', $caseId, [
            'status' => $status,
            'assigned_admin_id' => $assigned > 0 ? $assigned : null,
        ], $request->ip());
        Response::success(['message' => 'Case updated', 'case_id' => $caseId]);
    }
}
