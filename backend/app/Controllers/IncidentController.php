<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\IncidentService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 15 — Incident management (admin).
 */
final class IncidentController
{
    /**
     * GET /admin/incidents?status=&severity=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'incidents.manage');
        $status = (string) $request->input('status', '');
        $severity = (string) $request->input('severity', '');
        $data = IncidentService::list($status !== '' ? $status : null, $severity !== '' ? $severity : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0));
        $data['dashboard'] = IncidentService::dashboard();
        Response::success($data);
    }

    /**
     * GET /admin/incidents/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'incidents.manage');
        $incident = IncidentService::show((int) $request->params['id']);
        if ($incident === null) {
            Response::error('Incident not found.', 'NOT_FOUND', 404);
        }
        Response::success($incident);
    }

    /**
     * POST /admin/incidents/create  {severity, title, description, assigned_admin_id?}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'incidents.manage');
        $incident = IncidentService::create([
            'severity' => (string) $request->input('severity', 'SEV3'),
            'title' => (string) $request->input('title'),
            'description' => (string) $request->input('description', ''),
            'assigned_admin_id' => (int) $request->input('assigned_admin_id', 0) > 0 ? (int) $request->input('assigned_admin_id') : null,
        ], (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'incidents.create', 'incident', (int) $incident['id'], ['severity' => $incident['severity'], 'title' => $incident['title']], $request->ip());
        Response::success(['incident' => $incident], 'Incident created.', 201);
    }

    /**
     * PUT /admin/incidents/update  {id, status?, severity?, assigned_admin_id?, postmortem?}
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'incidents.manage');
        $id = (int) $request->input('id');
        $data = [];
        $status = (string) $request->input('status', '');
        if ($status !== '') {
            $data['status'] = $status;
        }
        $severity = (string) $request->input('severity', '');
        if ($severity !== '') {
            $data['severity'] = $severity;
        }
        $assigned = (int) $request->input('assigned_admin_id', 0);
        $data['assigned_admin_id'] = $assigned > 0 ? $assigned : null;
        $postmortem = $request->input('postmortem');
        if ($postmortem !== null) {
            $data['postmortem'] = (string) $postmortem;
        }
        $incident = IncidentService::update($id, $data, (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'incidents.update', 'incident', $id, $data, $request->ip());
        Response::success(['incident' => $incident], 'Incident updated.');
    }
}
