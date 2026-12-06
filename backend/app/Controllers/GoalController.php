<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Goal;
use Emberlyn\Models\GoalMilestone;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 5 — Couple goals with milestones and progress tracking.
 */
final class GoalController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'category' => 'string|max:50',
            'target_value' => 'string|max:20',
            'target_date' => 'date',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $goal = Goal::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'category' => isset($data['category']) && (string) $data['category'] !== '' ? trim((string) $data['category']) : null,
            'target_value' => isset($data['target_value']) && is_numeric($data['target_value']) ? (float) $data['target_value'] : null,
            'current_value' => 0,
            'target_date' => $data['target_date'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);
        $goalId = (int) $goal['id'];

        if (isset($data['milestones']) && is_array($data['milestones'])) {
            GoalMilestone::replaceForGoal($goalId, $data['milestones']);
        }

        Response::success([
            'goal' => Goal::hydrate($goal, GoalMilestone::forGoal($goalId)),
        ], 'Goal created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $status = (string) $request->input('status', 'all');
        $rows = Goal::listForPair((int) $pair['id'], $status);
        $goals = [];
        foreach ($rows as $row) {
            $goals[] = Goal::hydrate($row, GoalMilestone::forGoal((int) $row['id']));
        }
        Response::success(['goals' => $goals]);
    }

    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Goal::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Goal not found.', 'GOAL_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'description' => 'string|max:5000',
            'category' => 'string|max:50',
            'target_date' => 'date',
            'status' => 'in:active,achieved,archived',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'description', 'category', 'target_date', 'status'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('target_value', $data)) {
            $fields['target_value'] = is_numeric($data['target_value']) ? (float) $data['target_value'] : null;
        }
        if (array_key_exists('current_value', $data)) {
            $fields['current_value'] = is_numeric($data['current_value']) ? (float) $data['current_value'] : 0;
        }
        if (isset($data['milestones']) && is_array($data['milestones'])) {
            GoalMilestone::replaceForGoal($id, $data['milestones']);
        }

        $updated = Goal::update($id, $fields);
        Response::success(['goal' => Goal::hydrate($updated, GoalMilestone::forGoal($id))], 'Goal updated.');
    }

    /**
     * POST /goals/progress  { id, current_value }
     */
    public function progress(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !Goal::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Goal not found.', 'GOAL_NOT_FOUND', 404);
        }
        $currentValue = isset($data['current_value']) && is_numeric($data['current_value']) ? (float) $data['current_value'] : 0;

        $result = Goal::advance($id, $currentValue);
        if ($result['goal'] === null) {
            Response::error('Goal not found.', 'GOAL_NOT_FOUND', 404);
        }
        if ($result['newly_achieved']) {
            GamificationService::achieveGoal((int) $pair['id']);
        }

        Response::success([
            'goal' => Goal::hydrate($result['goal'], GoalMilestone::forGoal($id)),
            'newly_achieved' => $result['newly_achieved'],
        ], $result['newly_achieved'] ? 'Goal achieved! 🎉' : 'Progress updated.');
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
            Response::error('You must be paired to use goals.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
