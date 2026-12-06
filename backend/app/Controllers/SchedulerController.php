<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\ScheduledReminder;
use Emberlyn\Services\Validator;

/**
 * Phase 9 — User-scheduled reminders (checkins, memories, bills, anniversaries, custom).
 */
final class SchedulerController
{
    /**
     * POST /schedule/create — { reminder_type, title, message?, scheduled_at, recurrence? }
     */
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'reminder_type' => 'required|in:' . implode(',', ScheduledReminder::TYPES),
            'title' => 'required|string|max:190',
            'message' => 'string|max:1000',
            'scheduled_at' => 'required|string|max:30',
            'recurrence' => 'string|max:120',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $scheduledAt = $this->parseDatetime((string) $request->input('scheduled_at'));
        if ($scheduledAt === null) {
            Response::error('scheduled_at must be a valid date-time.', 'VALIDATION_ERROR', 422);
        }

        $reminder = ScheduledReminder::create([
            'couple_id' => (int) $pair['id'],
            'created_by' => (int) $request->user['id'],
            'reminder_type' => (string) $request->input('reminder_type'),
            'title' => trim((string) $request->input('title')),
            'message' => isset($request->all()['message']) && (string) $request->input('message', '') !== '' ? trim((string) $request->input('message')) : null,
            'scheduled_at' => $scheduledAt,
            'recurrence' => $request->input('recurrence') !== null ? (string) $request->input('recurrence') : null,
        ]);
        Response::success(['reminder' => ScheduledReminder::hydrate($reminder)], 'Reminder scheduled.', 201);
    }

    /**
     * GET /schedule/list
     */
    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success(['reminders' => ScheduledReminder::listForCouple((int) $pair['id'])]);
    }

    /**
     * DELETE /schedule/delete — { id }
     */
    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->input('id', 0);
        if ($id <= 0 || !ScheduledReminder::belongsToCouple($id, (int) $pair['id'])) {
            Response::error('Reminder not found.', 'REMINDER_NOT_FOUND', 404);
        }
        ScheduledReminder::deactivate($id);
        Response::success(null, 'Reminder cancelled.');
    }

    private function parseDatetime(string $value): ?string
    {
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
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
