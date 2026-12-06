<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\RelationshipInsight;
use Emberlyn\Services\InsightService;

/**
 * Phase 4 — Data-driven relationship insights.
 */
final class InsightsController
{
    /**
     * GET /insights/latest
     */
    public function latest(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $insights = InsightService::generateIfStale((int) $pair['id']);
        Response::success(['insights' => $insights]);
    }

    /**
     * GET /insights/history
     */
    public function history(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $insights = RelationshipInsight::history((int) $pair['id'], 50);
        Response::success(['insights' => $insights]);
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
