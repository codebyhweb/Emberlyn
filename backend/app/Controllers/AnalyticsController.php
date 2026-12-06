<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Config\Database;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AnalyticsIngestionService;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\MetricsAggregationService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\RateLimiter;
use Emberlyn\Services\Validator;

/**
 * Phase 10 — Analytics ingestion + in-app analytics.
 * Phase 13 — Admin analytics event ingestion + overview.
 */
final class AnalyticsController
{
    /**
     * POST /analytics/track — { event_name, event_category?, metadata? }
     */
    public function track(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        RateLimiter::check('analytics_track', $request->ip(), 300, 120);
        $errors = Validator::validate($request->all(), [
            'event_name' => 'required|string|max:80',
            'event_category' => 'string|max:50',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $metadata = $request->input('metadata');
        AnalyticsService::track(
            (string) $request->input('event_name'),
            (string) $request->input('event_category', 'app'),
            (int) $request->user['id'],
            (int) $pair['id'],
            is_array($metadata) ? $metadata : null
        );
        Response::success(null, 'Tracked.');
    }

    /**
     * GET /analytics/usage?days= — per-feature event counts for the couple.
     */
    public function usage(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $days = (int) $request->input('days', 14);
        Response::success(AnalyticsService::coupleUsage((int) $pair['id'], $days));
    }

    /**
     * GET /analytics/overview — couple-level activity snapshot (all modules).
     */
    public function overview(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        $db = Database::connection();
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));

        $count = static function (string $sql, array $bind) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };

        Response::success([
            'period_days' => 30,
            'messages' => $count(
                'SELECT COUNT(*) FROM messages m JOIN chat_threads t ON t.id = m.thread_id WHERE t.pair_id = :p AND m.created_at >= :s',
                ['p' => $pairId, 's' => $since]
            ),
            'memories' => $count('SELECT COUNT(*) FROM moments WHERE pair_id = :p AND created_at >= :s', ['p' => $pairId, 's' => $since]),
            'moods' => $count(
                'SELECT COUNT(*) FROM moods WHERE user_id IN (SELECT user_a_id FROM pairs WHERE id = :p UNION SELECT user_b_id FROM pairs WHERE id = :p) AND created_at >= :s',
                ['p' => $pairId, 's' => $since]
            ),
            'tasks' => $count('SELECT COUNT(*) FROM tasks WHERE pair_id = :p AND created_at >= :s', ['p' => $pairId, 's' => $since]),
            'expenses' => $count('SELECT COUNT(*) FROM expenses WHERE pair_id = :p AND created_at >= :s', ['p' => $pairId, 's' => $since]),
            'ai_messages' => $count(
                'SELECT COUNT(*) FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id WHERE c.pair_id = :p AND m.created_at >= :s',
                ['p' => $pairId, 's' => $since]
            ),
            'vault_items' => $count('SELECT COUNT(*) FROM vault_items WHERE pair_id = :p AND created_at >= :s', ['p' => $pairId, 's' => $since]),
        ]);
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
    /* Phase 13 — Admin analytics endpoints                                */
    /* ------------------------------------------------------------------ */

    /**
     * POST /analytics/session — start a session (mobile).
     * {device?, os?, app_version?, country_code?}
     */
    public function sessionStart(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $session = AnalyticsIngestionService::startSession(
            (int) $request->user['id'],
            (int) $pair['id'],
            (string) $request->input('device', ''),
            (string) $request->input('os', ''),
            (string) $request->input('app_version', ''),
            (string) $request->input('country_code', '')
        );
        Response::success(['session_id' => (int) $session['id']]);
    }

    /**
     * POST /analytics/session/end — close a session (mobile). {session_id}
     */
    public function sessionEnd(Request $request): void
    {
        $sessionId = (int) $request->input('session_id');
        AnalyticsIngestionService::endSession($sessionId);
        Response::success(['message' => 'Session ended.']);
    }

    /**
     * POST /admin/analytics/event — admin event ingestion (server-side track).
     * {event_name, category?, user_id?, couple_id?, metadata?}
     */
    public function event(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $eventName = (string) $request->input('event_name');
        $category = (string) $request->input('category', '');
        $userId = (int) $request->input('user_id', 0);
        $coupleId = (int) $request->input('couple_id', 0);
        $metadata = $request->input('metadata');

        $accepted = AnalyticsIngestionService::track(
            $eventName,
            $category,
            $userId > 0 ? $userId : null,
            $coupleId > 0 ? $coupleId : null,
            is_array($metadata) ? $metadata : null
        );
        if (!$accepted) {
            Response::error('Unknown analytics event. See config analytics.event_catalog.', 'VALIDATION_ERROR', 422);
        }
        Response::success(['message' => 'Event tracked.', 'event_name' => $eventName]);
    }

    /**
     * GET /admin/analytics/overview — executive + product + revenue overview.
     */
    public function adminOverview(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'analytics.view');
        $date = (string) $request->input('date', date('Y-m-d'));
        $to = (string) $request->input('to', $date);
        $from = (string) $request->input('from', date('Y-m-d', strtotime($to . ' -29 days')));
        Response::success([
            'executive' => MetricsAggregationService::executive($date),
            'feature_usage' => MetricsAggregationService::featureUsage($from, $to),
            'funnel' => MetricsAggregationService::funnel($from, $to),
        ]);
    }
}
