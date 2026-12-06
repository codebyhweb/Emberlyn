<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\CohortAnalysisService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\RetentionEngineService;

/**
 * Phase 13 — Retention & cohort analytics (admin).
 */
final class RetentionController
{
    /**
     * GET /admin/retention — retention curves + heatmap + D1/D7/D30/D90.
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        Response::success(RetentionEngineService::dashboard((int) $request->input('limit', 60)));
    }

    /**
     * GET /admin/cohorts — cohort table with engagement + monetization.
     */
    public function cohorts(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $type = (string) $request->input('type', '');
        Response::success([
            'cohorts' => CohortAnalysisService::cohortTable($type !== '' ? $type : null, (int) $request->input('limit', 100)),
        ]);
    }

    /**
     * POST /admin/cohorts/compute — (re)compute retention for a cohort.
     * {cohort_id?}
     */
    public function compute(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $cohortId = (int) $request->input('cohort_id', 0);
        $months = (int) $request->input('months', 12);
        $maxDays = (int) $request->input('max_days', (int) config('analytics.retention_days', 90));

        if ($cohortId > 0) {
            $cohort = \Emberlyn\Models\AnalyticsCohort::findById($cohortId);
            if ($cohort === null) {
                Response::error('Cohort not found.', 'NOT_FOUND', 404);
            }
            $result = RetentionEngineService::computeForCohort($cohort, null, $maxDays);
        } else {
            $result = RetentionEngineService::recomputeAll($months, $maxDays);
        }
        ActivityLogService::log((int) $request->admin['id'], 'analytics.retention_compute', 'analytics_cohort', $cohortId > 0 ? $cohortId : null, [], $request->ip());
        Response::success(['results' => $result]);
    }

    /**
     * POST /admin/cohorts/create — {name, date, type, metadata?}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.manage');
        $name = (string) $request->input('name');
        $date = (string) $request->input('date', date('Y-m-01'));
        $type = (string) $request->input('type', 'registration');
        $metadata = $request->input('metadata');
        $cohort = CohortAnalysisService::createPlanCohort($type === 'plan' ? (string) ($metadata['plan'] ?? 'premium') : $name, $date);
        ActivityLogService::log((int) $request->admin['id'], 'analytics.cohort_create', 'analytics_cohort', (int) $cohort['id'], ['name' => $name, 'type' => $type], $request->ip());
        Response::success(['cohort' => $cohort]);
    }
}
