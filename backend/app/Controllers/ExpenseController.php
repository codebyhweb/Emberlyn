<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Expense;
use Emberlyn\Models\ExpenseSplit;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\MediaUploader;
use Emberlyn\Services\Validator;

/**
 * Phase 6 — Expense tracking with per-person splits.
 */
final class ExpenseController
{
    public function create(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'amount' => 'required|string|max:20',
            'currency' => 'string|max:3',
            'category' => 'string|max:50',
            'split_type' => 'in:equal,percentage,fixed,single',
            'expense_date' => 'date',
            'receipt_url' => 'string|max:500',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $amount = (float) $data['amount'];
        if ($amount < 0) {
            Response::error('Amount must be positive.', 'INVALID_AMOUNT', 422);
        }
        $category = (string) ($data['category'] ?? 'other');
        $allowedCategories = config('finance.categories');
        if (is_array($allowedCategories) && !in_array($category, $allowedCategories, true)) {
            Response::error('Invalid expense category.', 'INVALID_CATEGORY', 422);
        }
        $currency = strtoupper((string) ($data['currency'] ?? 'USD'));
        $allowedCurrencies = config('finance.currencies');
        if (is_array($allowedCurrencies) && !in_array($currency, $allowedCurrencies, true)) {
            Response::error('Invalid currency.', 'INVALID_CURRENCY', 422);
        }

        $memberIds = [(int) $request->user['id'], $partnerId];
        $paidBy = isset($data['paid_by']) ? (int) $data['paid_by'] : (int) $request->user['id'];
        if (!in_array($paidBy, $memberIds, true)) {
            Response::error('Paid-by must be you or your partner.', 'INVALID_PAYER', 422);
        }

        $splitType = (string) ($data['split_type'] ?? Expense::SPLIT_EQUAL);
        $splits = $this->buildSplits($data, $amount, $paidBy, $memberIds);
        $tags = isset($data['tags']) && is_array($data['tags'])
            ? array_slice(array_map('strval', $data['tags']), 0, (int) config('finance.tags_max', 10))
            : null;

        $expense = Expense::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'amount' => $amount,
            'currency' => $currency,
            'category' => $category,
            'paid_by' => $paidBy,
            'split_type' => $splitType,
            'expense_date' => (string) ($data['expense_date'] ?? date('Y-m-d')),
            'receipt_url' => $data['receipt_url'] ?? null,
            'tags' => $tags,
        ], $splits);

        EventDispatcher::dispatch('expense_added', (int) $request->user['id'], (int) $pair['id'], [
            'title' => $expense['title'] ?? 'an expense',
            'actor_id' => (int) $request->user['id'],
        ]);
        AnalyticsService::track('expense_added', 'feature', (int) $request->user['id'], (int) $pair['id']);

        Response::success([
            'expense' => Expense::hydrate($expense, ExpenseSplit::forExpense((int) $expense['id']), (int) $request->user['id']),
        ], 'Expense recorded.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $params = [
            'pair_id' => (int) $pair['id'],
            'from' => $request->input('from'),
            'to' => $request->input('to'),
            'category' => $request->input('category'),
            'paid_by' => $request->input('paid_by'),
            'search' => $request->input('search'),
            'limit' => (int) $request->input('limit', 100),
            'offset' => (int) $request->input('offset', 0),
        ];
        $rows = Expense::listForPair($params);
        $ids = array_map('intval', array_column($rows, 'id'));
        $splits = ExpenseSplit::forExpenses($ids);
        $items = [];
        foreach ($rows as $row) {
            $items[] = Expense::hydrate($row, $splits[(int) $row['id']] ?? [], (int) $request->user['id']);
        }
        Response::success(['expenses' => $items, 'count' => count($items)]);
    }

    public function update(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Expense::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Expense not found.', 'EXPENSE_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'description' => 'string|max:5000',
            'amount' => 'string|max:20',
            'currency' => 'string|max:3',
            'category' => 'string|max:50',
            'split_type' => 'in:equal,percentage,fixed,single',
            'expense_date' => 'date',
            'receipt_url' => 'string|max:500',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'description', 'currency', 'category', 'expense_date', 'receipt_url'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('amount', $data)) {
            $fields['amount'] = (float) $data['amount'];
        }
        if (array_key_exists('paid_by', $data)) {
            $fields['paid_by'] = (int) $data['paid_by'];
        }

        $splits = null;
        if (array_key_exists('split_type', $data)) {
            $memberIds = [(int) $request->user['id'], $partnerId];
            $amount = (float) ($fields['amount'] ?? (float) Expense::findById($id)['amount']);
            $paidBy = (int) ($fields['paid_by'] ?? (int) Expense::findById($id)['paid_by']);
            $splits = $this->buildSplits(array_merge($data, ['split_type' => $data['split_type']]), $amount, $paidBy, $memberIds);
        }

        $updated = Expense::update($id, $fields, $splits);
        Response::success([
            'expense' => Expense::hydrate($updated, ExpenseSplit::forExpense($id), (int) $request->user['id']),
        ], 'Expense updated.');
    }

    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        $expense = Expense::findById($id);
        if ($expense === null || !Expense::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Expense not found.', 'EXPENSE_NOT_FOUND', 404);
        }
        if (!empty($expense['receipt_url'])) {
            MediaUploader::delete((string) $expense['receipt_url']);
        }
        Expense::delete($id);
        Response::success(null, 'Expense deleted.');
    }

    /**
     * POST /finance/expenses/receipt (multipart: file)
     */
    public function receipt(Request $request): void
    {
        $this->requirePair($request->user);
        $media = MediaUploader::store('finance/receipts');
        Response::success(['receipt_url' => $media['media_url'], 'media_meta' => $media['media_meta']], 'Receipt uploaded.', 201);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, array{user_id: int, percentage: float, amount: float}>
     */
    private function buildSplits(array $data, float $amount, int $payerId, array $memberIds): array
    {
        $type = (string) ($data['split_type'] ?? Expense::SPLIT_EQUAL);
        if ($type === Expense::SPLIT_SINGLE) {
            return [['user_id' => $payerId, 'percentage' => 100.0, 'amount' => round($amount, 2)]];
        }
        if ($type === Expense::SPLIT_EQUAL) {
            $half = round($amount / 2, 2);
            return [
                ['user_id' => $memberIds[0], 'percentage' => 50.0, 'amount' => $half],
                ['user_id' => $memberIds[1], 'percentage' => 50.0, 'amount' => round($amount - $half, 2)],
            ];
        }
        if ($type === Expense::SPLIT_PERCENTAGE) {
            $splits = [];
            foreach ($data['splits'] ?? [] as $split) {
                $uid = (int) ($split['user_id'] ?? 0);
                $pct = (float) ($split['percentage'] ?? 0);
                if ($uid <= 0 || !in_array($uid, $memberIds, true)) {
                    continue;
                }
                $splits[] = ['user_id' => $uid, 'percentage' => $pct, 'amount' => round($amount * $pct / 100, 2)];
            }
            return $splits;
        }
        if ($type === Expense::SPLIT_FIXED) {
            $splits = [];
            $total = 0.0;
            foreach ($data['splits'] ?? [] as $split) {
                $uid = (int) ($split['user_id'] ?? 0);
                $amt = (float) ($split['amount'] ?? 0);
                if ($uid <= 0 || !in_array($uid, $memberIds, true)) {
                    continue;
                }
                $splits[] = [
                    'user_id' => $uid,
                    'percentage' => $amount > 0 ? round($amt / $amount * 100, 2) : 0.0,
                    'amount' => round($amt, 2),
                ];
                $total += $amt;
            }
            if (abs($total - $amount) > 1.0) {
                Response::error('Fixed splits must add up to the expense amount.', 'SPLIT_MISMATCH', 422);
            }
            return $splits;
        }
        return [];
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
            Response::error('You must be paired to use finance.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
