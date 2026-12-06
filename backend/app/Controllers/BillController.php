<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Bill;
use Emberlyn\Models\BillPayment;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 6 — Recurring bill management.
 */
final class BillController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'bill_name' => 'required|string|max:190',
            'amount' => 'required|string|max:20',
            'frequency' => 'in:weekly,monthly,yearly',
            'due_date' => 'required|date',
            'reminder_days' => 'integer',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $bill = Bill::create([
            'pair_id' => (int) $pair['id'],
            'bill_name' => trim((string) $data['bill_name']),
            'amount' => (float) $data['amount'],
            'frequency' => (string) ($data['frequency'] ?? 'monthly'),
            'due_date' => (string) $data['due_date'],
            'reminder_days' => (int) ($data['reminder_days'] ?? 3),
            'created_by' => (int) $request->user['id'],
        ]);

        Response::success(['bill' => Bill::hydrate($bill)], 'Bill created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $rows = Bill::listForPair((int) $pair['id']);
        $bills = [];
        foreach ($rows as $row) {
            $bills[] = Bill::hydrate($row, BillPayment::forBill((int) $row['id'], 10));
        }
        Response::success(['bills' => $bills]);
    }

    /**
     * POST /finance/bills/pay  { id, amount?, payment_date? }
     */
    public function pay(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !Bill::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Bill not found.', 'BILL_NOT_FOUND', 404);
        }
        $bill = Bill::findById($id);
        $amount = isset($data['amount']) && is_numeric($data['amount']) ? (float) $data['amount'] : (float) $bill['amount'];
        $paymentDate = isset($data['payment_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['payment_date'])
            ? (string) $data['payment_date']
            : date('Y-m-d');

        BillPayment::create($id, (int) $request->user['id'], $amount, $paymentDate);
        GamificationService::payBill((int) $pair['id']);

        Response::success([
            'bill' => Bill::hydrate($bill, BillPayment::forBill($id, 10)),
        ], 'Bill paid.', 201);
    }

    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!Bill::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Bill not found.', 'BILL_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'bill_name' => 'string|max:190',
            'amount' => 'string|max:20',
            'frequency' => 'in:weekly,monthly,yearly',
            'due_date' => 'date',
            'reminder_days' => 'integer',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['bill_name', 'frequency', 'due_date', 'reminder_days'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('amount', $data)) {
            $fields['amount'] = (float) $data['amount'];
        }

        $updated = Bill::update($id, $fields);
        Response::success(['bill' => Bill::hydrate($updated, BillPayment::forBill($id, 10))], 'Bill updated.');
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
            Response::error('You must be paired to manage bills.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
