<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AIInsight;
use Emberlyn\Models\CoupleStat;
use Emberlyn\Models\Pair;
use Emberlyn\Models\User;
use Emberlyn\Services\AIUsageService;
use Emberlyn\Services\ContextService;
use Emberlyn\Services\InsightEngineService;
use Emberlyn\Services\ModelRouterService;

/**
 * Phase 7 — AI dashboard analytics.
 * GET /ai/analytics
 */
final class AIController
{
    /**
     * Combined AI intelligence dashboard: insights + recommendations +
     * usage summary + couple level + routing catalog.
     */
    public function analytics(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        $userA = $request->user;
        $userB = User::findById($partnerId) ?? [];

        $insights = InsightEngineService::generate($pairId, $userA, $userB);
        $recommendations = InsightEngineService::recommendations($pairId, $userA, $userB);
        $usage = AIUsageService::summary($pairId);
        $stats = CoupleStat::findOrCreate($pairId);

        Response::success([
            'insights' => $insights,
            'recommendations' => $recommendations,
            'usage' => $usage,
            'couple' => [
                'level' => (int) $stats['level'],
                'xp' => (int) $stats['xp'],
                'ai_interactions' => (int) ($stats['ai_interactions'] ?? 0),
                'context_updated_at' => null,
            ],
            'routing' => ModelRouterService::catalog(),
            'ai_enabled' => (bool) config('ai.enabled', false),
        ]);
    }

    /**
     * GET /ai/context — inspect the couple snapshot feeding prompts (debug aid).
     */
    public function context(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $userA = $request->user;
        $userB = User::findById($partnerId) ?? [];
        $context = ContextService::gather((int) $pair['id'], $userA, $userB, true);
        Response::success($context);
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
