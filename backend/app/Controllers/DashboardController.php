<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\DashboardService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 13 — Custom dashboard builder (admin).
 */
final class DashboardController
{
    /**
     * GET /admin/dashboards
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        Response::success([
            'dashboards' => \Emberlyn\Models\AnalyticsDashboard::list(true, (int) $request->admin['id'], (int) $request->input('limit', 100)),
        ]);
    }

    /**
     * GET /admin/dashboards/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $dash = DashboardService::show((int) $request->params['id']);
        if ($dash === null) {
            Response::error('Dashboard not found.', 'NOT_FOUND', 404);
        }
        Response::success($dash);
    }

    /**
     * POST /admin/dashboards/create  {name, type, layout?}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $name = (string) $request->input('name');
        $type = (string) $request->input('type', 'custom');
        $layout = $request->input('layout');
        $dash = DashboardService::create($name !== '' ? $name : 'Untitled dashboard', $type, (int) $request->admin['id'], is_array($layout) ? $layout : null);
        Response::success(['dashboard' => $dash]);
    }

    /**
     * PUT /admin/dashboards/update  {id, name?, type?, layout?, shared?, public?}
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $id = (int) $request->input('id');
        $name = (string) $request->input('name', '');
        $type = (string) $request->input('type', '');
        $layout = $request->input('layout');
        $shared = $request->input('shared');
        $public = $request->input('public');
        DashboardService::update(
            $id,
            (int) $request->admin['id'],
            $name !== '' ? $name : null,
            $type !== '' ? $type : null,
            is_array($layout) ? $layout : null,
            $shared !== null ? (bool) $shared : null,
            $public !== null ? (bool) $public : null
        );
        Response::success(['message' => 'Dashboard updated.', 'id' => $id]);
    }

    /**
     * DELETE /admin/dashboards/delete  {id}
     */
    public function delete(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $id = (int) $request->input('id');
        DashboardService::delete($id, (int) $request->admin['id']);
        Response::success(['message' => 'Dashboard deleted.', 'id' => $id]);
    }

    /**
     * POST /admin/dashboards/widget  {dashboard_id, widget_type, title, metric, params?, position?}
     */
    public function addWidget(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $widget = DashboardService::addWidget((int) $request->input('dashboard_id'), (int) $request->admin['id'], $request->all());
        Response::success(['widget' => $widget]);
    }

    /**
     * DELETE /admin/dashboards/widget/{id}
     */
    public function removeWidget(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        DashboardService::removeWidget((int) $request->params['id'], (int) $request->admin['id']);
        Response::success(['message' => 'Widget removed.', 'id' => (int) $request->params['id']]);
    }

    /**
     * GET /admin/dashboards/{id}/widget-data?widget_id=
     */
    public function widgetData(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $widgetId = (int) $request->input('widget_id');
        $widget = \Emberlyn\Models\AnalyticsDashboardWidget::findById($widgetId);
        if ($widget === null) {
            Response::error('Widget not found.', 'NOT_FOUND', 404);
        }
        Response::success(['widget' => $widget, 'data' => DashboardService::widgetData($widget)]);
    }
}
