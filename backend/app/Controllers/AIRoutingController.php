<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AIUsageService;
use Emberlyn\Services\ModelRouterService;

/**
 * Phase 7 — AI routing & usage telemetry.
 *  GET /ai/models
 *  GET /ai/usage
 */
final class AIRoutingController
{
    /**
     * GET /ai/models — provider catalog + current routing table.
     */
    public function models(Request $request): void
    {
        $this->requirePair($request->user);
        Response::success(ModelRouterService::catalog());
    }

    /**
     * GET /ai/usage — token/request analytics for the pair.
     */
    public function usage(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(AIUsageService::summary((int) $pair['id']));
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
            Response::error('You must be paired to use the AI assistant.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
