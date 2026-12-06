<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\EngagementEventLog;
use Emberlyn\Models\Pair;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\RateLimiter;
use Emberlyn\Services\Validator;

/**
 * Phase 9 — Event bus: manual trigger (dev/testing) + logs.
 */
final class EventController
{
    /**
     * POST /events/trigger — { event_type, metadata? }
     * Fires an event through the dispatcher (rules → queue).
     */
    public function trigger(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        RateLimiter::check('events_trigger', $request->ip(), 300, 20);
        $errors = Validator::validate($request->all(), ['event_type' => 'required|string|max:80']);
        if ($errors !== []) {
            Response::error('event_type is required.', 'VALIDATION_ERROR', 422, $errors);
        }

        $eventType = (string) $request->input('event_type');
        $metadata = $request->input('metadata');
        $metadata = is_array($metadata) ? $metadata : [];

        // Include partner context for rule evaluation.
        if (isset($request->user['id'])) {
            $metadata['actor_id'] = (int) $request->user['id'];
        }
        $metadata['partner_id'] = $partnerId;

        EventDispatcher::dispatch($eventType, (int) $request->user['id'], (int) $pair['id'], $metadata);
        Response::success(null, 'Event dispatched.');
    }

    /**
     * GET /events/logs
     */
    public function logs(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $limit = (int) $request->input('limit', 100);
        Response::success(['logs' => EngagementEventLog::listForCouple((int) $pair['id'], $limit)]);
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
}
