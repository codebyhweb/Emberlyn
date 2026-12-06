<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\BillingEvent;
use Emberlyn\Models\PaymentRetry;
use Emberlyn\Models\Subscription;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\BillingService;
use Emberlyn\Services\FraudDetectionService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 14 — Billing engine (admin): dashboard, renewal run, retries, events.
 */
final class BillingController
{
    /**
     * GET /admin/billing — billing dashboard (subscription counts, retries).
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'billing.manage');
        $counts = [];
        foreach (['trialing', 'active', 'past_due', 'cancelled', 'expired', 'suspended'] as $status) {
            $counts[$status] = Subscription::countByStatus($status);
        }
        Response::success([
            'subscriptions_by_status' => $counts,
            'due_for_renewal' => count(Subscription::renewalDue(20)),
            'pending_retries' => count(PaymentRetry::dueNow(20)),
        ]);
    }

    /**
     * POST /admin/billing/run  {mode: renewals|retries|all}
     */
    public function run(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'billing.manage');
        $mode = (string) $request->input('mode', 'all');
        $result = ['mode' => $mode];
        if ($mode === 'renewals' || $mode === 'all') {
            $result['renewals'] = BillingService::processRenewals((int) $request->input('limit', 100));
        }
        if ($mode === 'retries' || $mode === 'all') {
            $result['retries'] = BillingService::processRetries((int) $request->input('limit', 100));
        }
        ActivityLogService::log((int) $request->admin['id'], 'billing.run', null, null, ['mode' => $mode], $request->ip());
        Response::success($result, 'Billing run completed.');
    }

    /**
     * GET /admin/billing/events?event_type=&limit=
     */
    public function events(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'billing.manage');
        $eventType = (string) $request->input('event_type', '');
        Response::success(BillingEvent::list($eventType !== '' ? $eventType : null, (int) $request->input('limit', 100)));
    }

    /* ------------------------------------------------------------------ */
    /* Fraud detection panel                                               */
    /* ------------------------------------------------------------------ */

    /**
     * GET /admin/fraud?status=&severity=&limit=
     */
    public function fraud(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'fraud.view');
        $status = (string) $request->input('status', '');
        $severity = (string) $request->input('severity', '');
        $list = FraudDetectionService::list($status !== '' ? $status : null, $severity !== '' ? $severity : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0));
        Response::success(['events' => $list, 'dashboard' => FraudDetectionService::dashboard()]);
    }

    /**
     * PUT /admin/fraud/{id}/status  {status}
     */
    public function fraudStatus(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'fraud.view');
        FraudDetectionService::setStatus((int) $request->params['id'], (string) $request->input('status'), (int) $request->admin['id']);
        Response::success(['message' => 'Fraud event updated.']);
    }
}
