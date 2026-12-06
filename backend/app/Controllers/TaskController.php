<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Task;
use Emberlyn\Models\TaskAttachment;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\MediaUploader;
use Emberlyn\Services\RecurrenceService;
use Emberlyn\Services\StreakService;
use Emberlyn\Services\Validator;

/**
 * Phase 5 — Shared tasks.
 */
final class TaskController
{
    public function create(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'priority' => 'in:low,medium,high,critical',
            'category' => 'string|max:50',
            'due_date' => 'date',
            'due_time' => 'string|max:8',
            'recurrence_rule' => 'string|max:120',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $memberIds = [(int) $request->user['id'], $partnerId];
        $assignedTo = isset($data['assigned_to']) && $data['assigned_to'] !== null && $data['assigned_to'] !== ''
            ? (int) $data['assigned_to']
            : null;
        if ($assignedTo !== null && !in_array($assignedTo, $memberIds, true)) {
            Response::error('Assignee must be you or your partner.', 'INVALID_ASSIGNEE', 422);
        }

        $recurrence = isset($data['recurrence_rule']) && trim((string) $data['recurrence_rule']) !== ''
            ? trim((string) $data['recurrence_rule'])
            : null;
        $taskType = (string) ($data['task_type'] ?? Task::TYPE_SHARED);
        if ($recurrence !== null) {
            $taskType = Task::TYPE_RECURRING;
        }

        $task = Task::create([
            'pair_id' => (int) $pair['id'],
            'task_type' => $taskType,
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'assigned_to' => $assignedTo,
            'created_by' => (int) $request->user['id'],
            'priority' => (string) ($data['priority'] ?? Task::PRIORITY_MEDIUM),
            'category' => isset($data['category']) && (string) $data['category'] !== '' ? trim((string) $data['category']) : null,
            'due_date' => $data['due_date'] ?? null,
            'due_time' => $data['due_time'] ?? null,
            'reminder_time' => self::toDbDatetime($data['reminder_time'] ?? null),
            'recurrence_rule' => $recurrence,
        ]);

        Response::success(['task' => Task::hydrate($task)], 'Task created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $params = [
            'pair_id' => (int) $pair['id'],
            'status' => $request->input('status'),
            'category' => $request->input('category'),
            'priority' => $request->input('priority'),
            'search' => $request->input('search'),
            'due_from' => $request->input('due_from'),
            'due_to' => $request->input('due_to'),
            'include_completed' => (bool) $request->input('include_completed', false),
            'limit' => (int) $request->input('limit', 100),
            'offset' => (int) $request->input('offset', 0),
        ];
        $assignee = $request->input('assignee');
        if ($assignee === 'me') {
            $params['assigned_to'] = (int) $request->user['id'];
        } elseif ($assignee === 'partner') {
            $params['assigned_to'] = $partnerId;
        } elseif (is_numeric($assignee)) {
            $params['assigned_to'] = (int) $assignee;
        }

        $rows = Task::listForPair($params);
        $ids = array_map('intval', array_column($rows, 'id'));
        $attachments = TaskAttachment::forTasks($ids);
        $items = [];
        foreach ($rows as $row) {
            $item = Task::hydrate($row);
            $item['attachments'] = $attachments[$item['id']] ?? [];
            $items[] = $item;
        }
        Response::success(['tasks' => $items, 'count' => count($items)]);
    }

    public function update(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Task::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Task not found.', 'TASK_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'description' => 'string|max:5000',
            'priority' => 'in:low,medium,high,critical',
            'category' => 'string|max:50',
            'due_date' => 'date',
            'due_time' => 'string|max:8',
            'recurrence_rule' => 'string|max:120',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'description', 'priority', 'category', 'due_date', 'due_time', 'recurrence_rule'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('assigned_to', $data)) {
            $assigned = $data['assigned_to'] !== null && $data['assigned_to'] !== '' ? (int) $data['assigned_to'] : null;
            if ($assigned !== null && !in_array($assigned, [(int) $request->user['id'], $partnerId], true)) {
                Response::error('Assignee must be you or your partner.', 'INVALID_ASSIGNEE', 422);
            }
            $fields['assigned_to'] = $assigned;
        }
        if (array_key_exists('reminder_time', $data)) {
            $fields['reminder_time'] = self::toDbDatetime($data['reminder_time']);
        }

        $updated = Task::update($id, $fields);
        Response::success(['task' => Task::hydrate($updated)], 'Task updated.');
    }

    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Task::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Task not found.', 'TASK_NOT_FOUND', 404);
        }
        foreach (TaskAttachment::forTasks([$id])[$id] ?? [] as $attachment) {
            MediaUploader::delete($attachment['file_url']);
        }
        Task::delete($id);
        Response::success(null, 'Task deleted.');
    }

    /**
     * POST /tasks/complete  { id }
     */
    public function complete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !Task::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Task not found.', 'TASK_NOT_FOUND', 404);
        }

        $task = Task::findById($id);
        $recurring = !empty($task['recurrence_rule']);

        if ($task['status'] === Task::STATUS_COMPLETED) {
            $updated = Task::setStatus($id, Task::STATUS_PENDING);
            Response::success(['task' => Task::hydrate($updated), 'completed' => false, 'xp_awarded' => 0]);
        }

        if ($recurring && $task['due_date'] !== null) {
            $nextDue = RecurrenceService::nextDate((string) $task['recurrence_rule'], (string) $task['due_date']);
            if ($nextDue !== null) {
                Task::markCompleted($id, $nextDue);
                $updated = Task::reactivate($id, $nextDue);
            } else {
                $updated = Task::setStatus($id, Task::STATUS_COMPLETED);
            }
        } else {
            $updated = Task::setStatus($id, Task::STATUS_COMPLETED);
        }

        GamificationService::completeTask((int) $pair['id'], $recurring);
        StreakService::refresh((int) $pair['id']);

        EventDispatcher::dispatch('task_completed', (int) $request->user['id'], (int) $pair['id'], [
            'title' => $task['title'] ?? 'a task',
            'actor_id' => (int) $request->user['id'],
        ]);
        AnalyticsService::track('task_completed', 'feature', (int) $request->user['id'], (int) $pair['id']);

        Response::success([
            'task' => Task::hydrate($updated),
            'completed' => true,
            'xp_awarded' => (int) config('planner.xp.' . ($recurring ? 'recurring_task' : 'task')),
        ], 'Task completed.');
    }

    public static function toDbDatetime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $ts = strtotime((string) $value);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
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
            Response::error('You must be paired to use the planner.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
