<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Services\RelationshipScoreService;

/**
 * Phase 4 — Relationship Pulse (0-100 score + history).
 */
final class RelationshipScoreController
{
    /**
     * GET /relationship/score
     */
    public function score(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(RelationshipScoreService::today((int) $pair['id']));
    }

    /**
     * GET /relationship/history?days=
     */
    public function history(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $days = max(7, min((int) $request->input('days', 30), 90));
        $scores = RelationshipScoreService::history((int) $pair['id'], $days);
        Response::success(['scores' => $scores]);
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
            Response::error('You must be paired to view relationship scores.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
