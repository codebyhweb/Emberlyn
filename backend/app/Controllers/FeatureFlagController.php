<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\FeatureFlagService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 15 — Feature flag management (admin).
 */
final class FeatureFlagController
{
    /**
     * GET /admin/flags
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'feature_flags.manage');
        Response::success(['flags' => FeatureFlagService::all((int) $request->input('limit', 500))]);
    }

    /**
     * POST /admin/flags/update
     * {flag_key, value, scope?, entity_id?, percentage?, description?}
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'feature_flags.manage');
        $key = (string) $request->input('flag_key');
        $value = (string) $request->input('value');
        $scope = (string) $request->input('scope', 'global');
        $entityId = (int) $request->input('entity_id', 0);
        $percentage = (int) $request->input('percentage', 100);

        FeatureFlagService::set($key, $value, $scope, $entityId > 0 ? $entityId : null, $percentage, (string) $request->input('description', ''), (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'flags.update', 'feature_flag', null, ['flag_key' => $key, 'value' => $value, 'scope' => $scope], $request->ip());
        Response::success(['message' => 'Flag updated.', 'flag_key' => $key]);
    }

    /**
     * POST /admin/flags/seed — seed default global flags.
     */
    public function seed(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'feature_flags.manage');
        FeatureFlagService::seedDefaults((int) $request->admin['id']);
        Response::success(['message' => 'Default flags seeded.']);
    }

    /**
     * GET /flags (mobile) — public global flags for runtime gating.
     */
    public function publicFlags(Request $request): void
    {
        $flags = [];
        foreach (FeatureFlagService::all(500) as $flag) {
            if ($flag['scope'] === 'global') {
                $flags[$flag['flag_key']] = $flag['flag_value'];
            }
        }
        Response::success(['flags' => $flags]);
    }
}
