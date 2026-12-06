<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AIInsight;
use Emberlyn\Models\Pair;
use Emberlyn\Models\User;
use Emberlyn\Services\InsightEngineService;

/**
 * Phase 7 — Relationship intelligence insights & recommendations.
 *  GET /ai/insights
 *  GET /ai/recommendations
 *  POST /ai/insights/refresh
 */
final class AIInsightsController
{
    /**
     * GET /ai/insights?type=&limit=
     */
    public function insights(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $type = (string) $request->input('type', 'all');
        $limit = (int) $request->input('limit', 20);
        Response::success(['insights' => AIInsight::listForPair((int) $pair['id'], $limit, $type)]);
    }

    /**
     * GET /ai/recommendations
     */
    public function recommendations(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $userA = $request->user;
        $userB = User::findById($partnerId) ?? [];
        Response::success([
            'recommendations' => InsightEngineService::recommendations((int) $pair['id'], $userA, $userB),
        ]);
    }

    /**
     * POST /ai/insights/refresh — regenerate insights against fresh data.
     */
    public function refresh(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $userA = $request->user;
        $userB = User::findById($partnerId) ?? [];
        $insights = InsightEngineService::generate((int) $pair['id'], $userA, $userB, true);
        Response::success(['insights' => $insights], 'Insights refreshed.');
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
            Response::error('You must be paired to view insights.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
