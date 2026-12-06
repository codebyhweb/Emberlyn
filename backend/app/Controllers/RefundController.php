<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\RefundService;

/**
 * Phase 14 — Refund center (admin).
 */
final class RefundController
{
    /**
     * GET /admin/refunds?status=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'refunds.manage');
        $status = (string) $request->input('status', '');
        Response::success(RefundService::list($status !== '' ? $status : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0)));
    }

    /**
     * POST /admin/refunds/create  {payment_id, amount, reason, reason_code?}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'refunds.manage');
        $refund = RefundService::create(
            (int) $request->input('payment_id'),
            (float) $request->input('amount'),
            (string) $request->input('reason', 'Admin refund'),
            (string) $request->input('reason_code', 'customer_request'),
            (int) $request->admin['id']
        );
        ActivityLogService::log((int) $request->admin['id'], 'refunds.create', 'refund', (int) $refund['id'], ['payment_id' => (int) $request->input('payment_id'), 'amount' => (float) $request->input('amount')], $request->ip());
        Response::success(['refund' => $refund], 'Refund created.', 201);
    }

    /**
     * POST /admin/refunds/{id}/approve
     */
    public function approve(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'refunds.manage');
        $refund = RefundService::approve((int) $request->params['id'], (int) $request->admin['id']);
        Response::success(['refund' => $refund], 'Refund approved & processed.');
    }

    /**
     * POST /admin/refunds/{id}/reject
     */
    public function reject(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'refunds.manage');
        $refund = RefundService::reject((int) $request->params['id'], (int) $request->admin['id']);
        Response::success(['refund' => $refund], 'Refund rejected.');
    }
}
