<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\AdminNotesService;
use Emberlyn\Services\CoupleManagementService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 12 — Couple management console.
 */
final class CoupleManagementController
{
    /**
     * GET /admin/couples?q=&status=&suspended=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'couples.view');
        $params = [
            'q' => (string) $request->input('q', ''),
            'status' => (string) $request->input('status', ''),
            'suspended' => (string) $request->input('suspended', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(CoupleManagementService::search($params));
    }

    /**
     * GET /admin/couples/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'couples.view');
        $profile = CoupleManagementService::profile((int) $request->params['id']);
        if ($profile === null) {
            Response::error('Couple not found', 40405, 404);
            return;
        }
        $profile['notes'] = AdminNotesService::listForTarget('couple', (int) $request->params['id']);
        Response::success($profile);
    }

    /**
     * PUT /admin/couples/suspend  {pair_id, reason}
     */
    public function suspend(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'couples.edit');
        $pairId = (int) $request->input('pair_id');
        $reason = (string) $request->input('reason', '');
        CoupleManagementService::suspend($pairId, $reason !== '' ? $reason : null);
        ActivityLogService::log((int) $request->admin['id'], 'couples.suspend', 'pair', $pairId, ['reason' => $reason], $request->ip());
        Response::success(['message' => 'Couple suspended', 'pair_id' => $pairId]);
    }

    /**
     * PUT /admin/couples/unpair  {pair_id}
     */
    public function unpair(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'couples.edit');
        $pairId = (int) $request->input('pair_id');
        CoupleManagementService::unpair($pairId);
        ActivityLogService::log((int) $request->admin['id'], 'couples.unpair', 'pair', $pairId, [], $request->ip());
        Response::success(['message' => 'Couple unpaired', 'pair_id' => $pairId]);
    }

    /**
     * PUT /admin/couples/restore  {pair_id}
     */
    public function restore(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'couples.edit');
        $pairId = (int) $request->input('pair_id');
        CoupleManagementService::restore($pairId);
        ActivityLogService::log((int) $request->admin['id'], 'couples.restore', 'pair', $pairId, [], $request->ip());
        Response::success(['message' => 'Couple restored', 'pair_id' => $pairId]);
    }
}
