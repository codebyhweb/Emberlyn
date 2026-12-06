<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Services\EngagementEngine;

/**
 * Phase 9 — Engagement dashboard: streaks, summary, nudges.
 */
final class EngagementController
{
    /**
     * GET /engagement/streaks
     */
    public function streaks(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(['streaks' => EngagementEngine::refreshStreaks((int) $pair['id'], false)]);
    }

    /**
     * GET /engagement/summary
     */
    public function summary(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(EngagementEngine::summary((int) $pair['id']));
    }

    /**
     * GET /engagement/nudges — current behavioral nudges (no notification sent).
     */
    public function nudges(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(['nudges' => EngagementEngine::nudges((int) $pair['id'])]);
    }

    /**
     * POST /engagement/refresh — recompute streaks (+ milestone rewards).
     */
    public function refresh(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(['streaks' => EngagementEngine::refreshStreaks((int) $pair['id'], true)]);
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
            Response::error('You must be paired to view engagement.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
