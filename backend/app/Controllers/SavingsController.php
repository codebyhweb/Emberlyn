<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\SavingsContribution;
use Emberlyn\Models\SavingsGoal;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 6 — Shared savings goals with contribution tracking.
 */
final class SavingsController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'goal_name' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'target_amount' => 'required|string|max:20',
            'target_date' => 'date',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $goal = SavingsGoal::create([
            'pair_id' => (int) $pair['id'],
            'goal_name' => trim((string) $data['goal_name']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'target_amount' => (float) $data['target_amount'],
            'target_date' => $data['target_date'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);

        Response::success([
            'goal' => SavingsGoal::hydrate($goal, ['contributions' => [], 'count' => 0]),
        ], 'Savings goal created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $status = (string) $request->input('status', 'all');
        $rows = SavingsGoal::listForPair((int) $pair['id'], $status);
        $goals = [];
        foreach ($rows as $row) {
            $contributions = SavingsContribution::forGoal((int) $row['id'], 10);
            $goals[] = SavingsGoal::hydrate($row, ['contributions' => $contributions, 'count' => count($contributions)]);
        }
        Response::success(['goals' => $goals]);
    }

    /**
     * POST /finance/savings/contribute  { id, amount, note? }
     */
    public function contribute(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, ['amount' => 'required|string|max:20']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !SavingsGoal::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Savings goal not found.', 'GOAL_NOT_FOUND', 404);
        }
        $amount = (float) $data['amount'];
        if ($amount <= 0) {
            Response::error('Amount must be positive.', 'INVALID_AMOUNT', 422);
        }
        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null;

        $result = SavingsGoal::contribute($id, (int) $request->user['id'], $amount, date('Y-m-d'), $note);
        if ($result['goal'] === null) {
            Response::error('Savings goal not found.', 'GOAL_NOT_FOUND', 404);
        }

        GamificationService::saveContribution((int) $pair['id']);
        if ($result['newly_achieved']) {
            GamificationService::completeSavingsGoal((int) $pair['id']);
        }

        $contributions = SavingsContribution::forGoal($id, 10);
        Response::success([
            'goal' => SavingsGoal::hydrate($result['goal'], ['contributions' => $contributions, 'count' => count($contributions)]),
            'newly_achieved' => $result['newly_achieved'],
        ], $result['newly_achieved'] ? 'Goal reached! 🎉' : 'Contribution added.', 201);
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
            Response::error('You must be paired to use savings.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
