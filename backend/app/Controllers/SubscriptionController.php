<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\SubscriptionPlan;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\BillingService;
use Emberlyn\Services\FeatureGate;
use Emberlyn\Services\PaymentService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\SubscriptionService;
use Emberlyn\Services\Validator;

/**
 * Phase 10 — Subscriptions & plans.
 * Phase 14 — Admin subscription management.
 */
final class SubscriptionController
{
    /**
     * GET /plans
     */
    public function plans(Request $request): void
    {
        $this->requirePair($request->user);
        Response::success(['plans' => SubscriptionPlan::all(true)]);
    }

    /**
     * GET /subscription — current subscription + entitlements.
     */
    public function current(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(SubscriptionService::status((int) $pair['id']));
    }

    /**
     * GET /subscription/features — which premium features are unlocked.
     */
    public function features(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $coupleId = (int) $pair['id'];
        $features = [];
        foreach (FeatureGate::PREMIUM_FEATURES as $feature) {
            $features[$feature] = FeatureGate::allows($coupleId, $feature);
        }
        Response::success(['features' => $features]);
    }

    /**
     * POST /subscription/subscribe — { plan_code, period (monthly|yearly) }
     */
    public function subscribe(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'plan_code' => 'required|string|max:30',
            'period' => 'in:monthly,yearly',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $planCode = (string) $request->input('plan_code');
        $period = (string) $request->input('period', 'monthly');
        $result = SubscriptionService::subscribe((int) $pair['id'], $planCode, $period, 'mock');
        AnalyticsService::track('subscription_purchased', 'revenue', (int) $request->user['id'], (int) $pair['id'], [
            'plan' => $planCode,
            'period' => $period,
        ]);
        Response::success($result, 'Subscribed.', 201);
    }

    /**
     * POST /subscription/cancel
     */
    public function cancel(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $cancelled = SubscriptionService::cancel((int) $pair['id']);
        Response::success(['cancelled' => $cancelled !== null], 'Subscription cancelled.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }

    /* ------------------------------------------------------------------ */
    /* Phase 14 — Admin subscription management                            */
    /* ------------------------------------------------------------------ */

    /**
     * GET /admin/subscriptions?status=&couple_id=&limit=&offset=
     */
    public function adminIndex(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.view');
        $status = (string) $request->input('status', '');
        $coupleId = (int) $request->input('couple_id', 0);
        $data = \Emberlyn\Models\Subscription::list($status !== '' ? $status : null, $coupleId > 0 ? $coupleId : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0));
        Response::success($data);
    }

    /**
     * POST /admin/subscriptions/create  {couple_id, plan_code, period}
     */
    public function adminCreate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.manage');
        $coupleId = (int) $request->input('couple_id');
        $planCode = (string) $request->input('plan_code');
        $period = (string) $request->input('period', 'monthly');
        $result = BillingService::createSubscription($coupleId, $planCode, $period, PaymentService::provider());
        ActivityLogService::log((int) $request->admin['id'], 'subscriptions.create', 'subscription', (int) $result['subscription']['id'], ['couple_id' => $coupleId, 'plan' => $planCode, 'period' => $period], $request->ip());
        Response::success($result, 'Subscription created.', 201);
    }

    /**
     * PUT /admin/subscriptions/update  {id, status?, plan_code?, cycle?, auto_renew?}
     */
    public function adminUpdate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.manage');
        $id = (int) $request->input('id');
        $subscription = \Emberlyn\Models\Subscription::findById($id);
        if ($subscription === null) {
            Response::error('Subscription not found.', 'NOT_FOUND', 404);
        }
        $status = (string) $request->input('status', '');
        $planCode = (string) $request->input('plan_code', '');
        $cycle = (string) $request->input('cycle', '');
        $autoRenew = $request->input('auto_renew');

        if ($planCode !== '') {
            BillingService::changePlan($id, $planCode);
        }
        if ($status !== '' && in_array($status, ['trialing', 'active', 'past_due', 'cancelled', 'expired', 'suspended'], true)) {
            \Emberlyn\Models\Subscription::updateStatus($id, $status);
        }
        if ($cycle !== '' && in_array($cycle, ['monthly', 'yearly'], true)) {
            \Emberlyn\Models\Subscription::updateBillingCycle($id, $cycle);
        }
        if ($autoRenew !== null) {
            \Emberlyn\Models\Subscription::setAutoRenew($id, (bool) $autoRenew);
        }
        ActivityLogService::log((int) $request->admin['id'], 'subscriptions.update', 'subscription', $id, ['status' => $status, 'plan' => $planCode, 'cycle' => $cycle], $request->ip());
        Response::success(['subscription' => \Emberlyn\Models\Subscription::findById($id)], 'Subscription updated.');
    }

    /**
     * GET /admin/plans — list all plans (incl. inactive).
     */
    public function adminPlans(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.view');
        Response::success(['plans' => SubscriptionPlan::all(false)]);
    }

    /**
     * POST /admin/plans/create  {name, code, monthly_price, yearly_price, features[], is_active, sort_order}
     */
    public function adminPlanCreate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.manage');
        $plan = SubscriptionPlan::create($request->all());
        ActivityLogService::log((int) $request->admin['id'], 'plans.create', 'subscription_plan', (int) $plan['id'], ['code' => $plan['code']], $request->ip());
        Response::success(['plan' => $plan], 'Plan created.', 201);
    }

    /**
     * PUT /admin/plans/update  {id, ...fields}
     */
    public function adminPlanUpdate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.manage');
        $id = (int) $request->input('id');
        SubscriptionPlan::update($id, $request->all());
        ActivityLogService::log((int) $request->admin['id'], 'plans.update', 'subscription_plan', $id, [], $request->ip());
        Response::success(['plan' => SubscriptionPlan::findById($id)], 'Plan updated.');
    }

    /**
     * PUT /admin/plans/toggle  {id, is_active}
     */
    public function adminPlanToggle(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'subscriptions.manage');
        $id = (int) $request->input('id');
        SubscriptionPlan::setActive($id, (bool) $request->input('is_active', true));
        ActivityLogService::log((int) $request->admin['id'], 'plans.toggle', 'subscription_plan', $id, ['is_active' => (bool) $request->input('is_active', true)], $request->ip());
        Response::success(['plan' => SubscriptionPlan::findById($id)], 'Plan updated.');
    }
}
