<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Event;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\RecurrenceService;
use Emberlyn\Services\Validator;

/**
 * Phase 5 — Shared calendar. Recurring events are expanded on read.
 */
final class CalendarController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'event_type' => 'in:date_night,anniversary,birthday,meeting,travel,personal,custom',
            'start_datetime' => 'required|string|max:30',
            'end_datetime' => 'string|max:30',
            'location' => 'string|max:190',
            'recurrence_rule' => 'string|max:120',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $start = TaskController::toDbDatetime($data['start_datetime']);
        if ($start === null) {
            Response::error('Invalid start time.', 'INVALID_DATETIME', 422);
        }
        $recurrence = isset($data['recurrence_rule']) && trim((string) $data['recurrence_rule']) !== ''
            ? trim((string) $data['recurrence_rule'])
            : null;

        $event = Event::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'event_type' => (string) ($data['event_type'] ?? Event::TYPE_CUSTOM),
            'start_datetime' => $start,
            'end_datetime' => TaskController::toDbDatetime($data['end_datetime'] ?? null),
            'all_day' => !empty($data['all_day']),
            'location' => isset($data['location']) && (string) $data['location'] !== '' ? trim((string) $data['location']) : null,
            'recurrence_rule' => $recurrence,
            'created_by' => (int) $request->user['id'],
        ]);

        GamificationService::createEvent((int) $pair['id']);
        Response::success(['event' => Event::hydrate($event)], 'Event created.', 201);
    }

    /**
     * GET /events/list?from=&to=
     */
    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $from = (string) ($request->input('from', date('Y-m-d', strtotime('first day of this month'))));
        $to = (string) ($request->input('to', date('Y-m-d', strtotime('last day of this month'))));
        $max = (int) config('planner.max_occurrences', 500);

        $instances = [];
        foreach (Event::listForPairInRange((int) $pair['id'], $from, $to) as $row) {
            $base = Event::hydrate($row);
            if (!empty($row['recurrence_rule'])) {
                $occurrences = RecurrenceService::occurrences(
                    (string) $row['recurrence_rule'],
                    (string) $row['start_datetime'],
                    $row['end_datetime'] !== null ? (string) $row['end_datetime'] : null,
                    $from,
                    $to,
                    $max
                );
                foreach ($occurrences as $index => $occ) {
                    $instance = $base;
                    $instance['start_datetime'] = Event::toIso($occ['start']);
                    $instance['end_datetime'] = $occ['end'] !== null ? Event::toIso($occ['end']) : null;
                    $instance['base_id'] = (int) $row['id'];
                    $instance['occurrence'] = $index;
                    $instances[] = $instance;
                }
            } else {
                $instances[] = $base;
            }
        }
        Response::success(['events' => $instances, 'count' => count($instances)]);
    }

    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Event::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Event not found.', 'EVENT_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'description' => 'string|max:5000',
            'event_type' => 'in:date_night,anniversary,birthday,meeting,travel,personal,custom',
            'location' => 'string|max:190',
            'recurrence_rule' => 'string|max:120',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'description', 'event_type', 'all_day', 'location', 'recurrence_rule'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('start_datetime', $data)) {
            $fields['start_datetime'] = TaskController::toDbDatetime($data['start_datetime']);
        }
        if (array_key_exists('end_datetime', $data)) {
            $fields['end_datetime'] = TaskController::toDbDatetime($data['end_datetime']);
        }

        $updated = Event::update($id, $fields);
        Response::success(['event' => Event::hydrate($updated)], 'Event updated.');
    }

    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Event::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Event not found.', 'EVENT_NOT_FOUND', 404);
        }
        Event::delete($id);
        Response::success(null, 'Event deleted.');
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
            Response::error('You must be paired to use the calendar.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
