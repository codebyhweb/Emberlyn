<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Entitlement;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\EntitlementService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 14 — Feature entitlements (admin).
 */
final class EntitlementController
{
    /**
     * GET /admin/entitlements?couple_id=&feature=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'entitlements.manage');
        $coupleId = (int) $request->input('couple_id', 0);
        Response::success([
            'catalog' => EntitlementService::featureCatalog(),
            'overrides' => Entitlement::list($coupleId > 0 ? $coupleId : null, (string) $request->input('feature', ''))['items'],
        ]);
    }

    /**
     * GET /admin/entitlements/couple?couple_id=
     */
    public function couple(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'entitlements.manage');
        $coupleId = (int) $request->input('couple_id');
        if ($coupleId <= 0) {
            Response::error('couple_id is required.', 'VALIDATION_ERROR', 422);
        }
        Response::success(EntitlementService::overviewForCouple($coupleId));
    }

    /**
     * POST /admin/entitlements/update  {couple_id, feature, granted, reason?, expires_at?}
     */
    public function update(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'entitlements.manage');
        $coupleId = (int) $request->input('couple_id');
        $feature = (string) $request->input('feature');
        $granted = (bool) $request->input('granted', true);
        $expires = (string) $request->input('expires_at', '');
        EntitlementService::setOverride(
            $coupleId,
            $feature,
            $granted,
            (string) $request->input('reason', ''),
            $expires !== '' ? $expires : null,
            (int) $request->admin['id']
        );
        Response::success(['message' => 'Entitlement updated.', 'features' => EntitlementService::effectiveFeatures($coupleId)]);
    }

    /**
     * DELETE /admin/entitlements/clear  {couple_id, feature}
     */
    public function clear(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'entitlements.manage');
        $coupleId = (int) $request->input('couple_id');
        $feature = (string) $request->input('feature');
        EntitlementService::clearOverride($coupleId, $feature);
        ActivityLogService::log((int) $request->admin['id'], 'entitlements.clear', 'couple', $coupleId, ['feature' => $feature], $request->ip());
        Response::success(['message' => 'Entitlement override cleared.']);
    }
}
