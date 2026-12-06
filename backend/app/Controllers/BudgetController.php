<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Budget;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 6 — Shared budgets with live spend tracking.
 */
final class BudgetController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'budget_amount' => 'required|string|max:20',
            'category' => 'string|max:50',
            'period' => 'in:weekly,monthly,yearly,custom',
            'start_date' => 'date',
            'end_date' => 'date',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $category = isset($data['category']) && (string) $data['category'] !== '' ? (string) $data['category'] : null;
        if ($category !== null) {
            $allowed = config('finance.categories');
            if (is_array($allowed) && !in_array($category, $allowed, true)) {
                Response::error('Invalid budget category.', 'INVALID_CATEGORY', 422);
            }
        }

        $budget = Budget::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'category' => $category,
            'budget_amount' => (float) $data['budget_amount'],
            'period' => (string) ($data['period'] ?? 'monthly'),
            'start_date' => (string) ($data['start_date'] ?? date('Y-m-01')),
            'end_date' => $data['end_date'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);

        GamificationService::createBudget((int) $pair['id']);
        $spent = Budget::spentForBudget((int) $pair['id'], $category, $budget['start_date'], $budget['end_date']);
        Response::success(['budget' => Budget::hydrate($budget, $spent)], 'Budget created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $status = (string) $request->input('status', 'active');
        $rows = Budget::listForPair((int) $pair['id'], $status);
        $budgets = [];
        foreach ($rows as $row) {
            $spent = Budget::spentForBudget((int) $pair['id'], $row['category'], $row['start_date'], $row['end_date']);
            $budgets[] = Budget::hydrate($row, $spent);
        }
        Response::success(['budgets' => $budgets]);
    }

    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Budget::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Budget not found.', 'BUDGET_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'budget_amount' => 'string|max:20',
            'category' => 'string|max:50',
            'period' => 'in:weekly,monthly,yearly,custom',
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => 'in:active,archived',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'category', 'period', 'start_date', 'end_date', 'status'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('budget_amount', $data)) {
            $fields['budget_amount'] = (float) $data['budget_amount'];
        }

        $updated = Budget::update($id, $fields);
        $spent = Budget::spentForBudget((int) $pair['id'], $updated['category'], $updated['start_date'], $updated['end_date']);
        Response::success(['budget' => Budget::hydrate($updated, $spent)], 'Budget updated.');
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
            Response::error('You must be paired to use budgets.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
