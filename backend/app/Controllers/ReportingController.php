<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AnalyticsReport;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\ReportingService;

/**
 * Phase 13 — Reporting engine (admin): list, generate, download.
 */
final class ReportingController
{
    /**
     * GET /admin/reports?type=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'reports.export');
        $type = (string) $request->input('type', '');
        Response::success(ReportingService::list($type !== '' ? $type : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0)));
    }

    /**
     * POST /admin/reports/generate
     * {name, type, format, from?, to?, params?}
     */
    public function generate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'reports.export');
        $name = (string) $request->input('name');
        $type = (string) $request->input('type', 'executive');
        $format = (string) $request->input('format', 'csv');

        $params = [
            'from' => (string) $request->input('from', ''),
            'to' => (string) $request->input('to', ''),
        ];
        $extra = $request->input('params');
        if (is_array($extra)) {
            $params = array_merge($params, $extra);
        }

        $report = ReportingService::generate($name !== '' ? $name : ucfirst($type) . ' report', $type, $format, $params, (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'analytics.report_generate', 'analytics_report', (int) $report['id'], ['type' => $type, 'format' => $format], $request->ip());
        Response::success(['report' => $report]);
    }

    /**
     * GET /admin/reports/download?id=
     */
    public function download(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'reports.export');
        $id = (int) $request->input('id');
        $report = AnalyticsReport::findById($id);
        if ($report === null || $report['file_path'] === null || !is_file($report['file_path'])) {
            Response::error('Report file not found.', 'NOT_FOUND', 404);
        }
        ActivityLogService::log((int) $request->admin['id'], 'analytics.report_download', 'analytics_report', $id, [], $request->ip());

        $mime = match ($report['format']) {
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            default => 'text/csv',
        };
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . basename((string) $report['file_path']) . '"');
        header('Content-Length: ' . (string) filesize($report['file_path']));
        readfile($report['file_path']);
        exit;
    }
}
