<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Habit;
use Emberlyn\Models\HabitLog;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 5 — Shared habit tracking (either partner's completion counts).
 */
final class HabitController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:1000',
            'frequency' => 'in:daily,weekly,weekdays,weekends,monthly',
            'icon' => 'string|max:16',
            'color' => 'string|max:16',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $habit = Habit::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'frequency' => (string) ($data['frequency'] ?? Habit::FREQ_DAILY),
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);

        Response::success([
            'habit' => Habit::hydrate($habit, $this->habitStats($habit, (int) $request->user['id'])),
        ], 'Habit created.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $rows = Habit::listForPair((int) $pair['id']);
        $habits = [];
        foreach ($rows as $row) {
            $habits[] = Habit::hydrate($row, $this->habitStats($row, (int) $request->user['id']));
        }
        Response::success(['habits' => $habits]);
    }

    /**
     * POST /habits/log  { id, completed?: bool, completed_date? }
     */
    public function log(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !Habit::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Habit not found.', 'HABIT_NOT_FOUND', 404);
        }
        $completed = !array_key_exists('completed', $data) || !empty($data['completed']);
        $date = (string) ($data['completed_date'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        if ($completed) {
            HabitLog::log($id, (int) $request->user['id'], $date);
            GamificationService::logHabit((int) $pair['id']);
        } else {
            HabitLog::remove($id, (int) $request->user['id'], $date);
        }

        $habit = Habit::findById($id);
        Response::success([
            'habit' => Habit::hydrate($habit, $this->habitStats($habit, (int) $request->user['id'])),
            'completed' => $completed,
        ], $completed ? 'Logged!' : 'Removed.');
    }

    /**
     * GET /habits/stats?days=
     */
    public function stats(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $rows = Habit::listForPair((int) $pair['id']);
        $habits = [];
        foreach ($rows as $row) {
            $habits[] = Habit::hydrate($row, $this->habitStats($row, (int) $request->user['id']));
        }
        $bestStreak = 0;
        foreach ($habits as $h) {
            $bestStreak = max($bestStreak, (int) ($h['stats']['current_streak'] ?? 0));
        }
        Response::success([
            'habits' => $habits,
            'active_habits' => count($habits),
            'best_streak' => $bestStreak,
        ]);
    }

    /**
     * @param array<string, mixed> $habit
     * @return array<string, mixed>
     */
    private function habitStats(array $habit, int $userId): array
    {
        $streak = HabitLog::streak((int) $habit['id']);
        return [
            'today_completed' => HabitLog::isCompletedOn((int) $habit['id'], $userId, date('Y-m-d')),
            'current_streak' => $streak['current'],
            'longest_streak' => $streak['longest'],
            'last_completed_date' => $streak['last_completed_date'],
            'total_completions' => HabitLog::count((int) $habit['id']),
        ];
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
            Response::error('You must be paired to track habits.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
