<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\CoupleStat;
use Emberlyn\Models\Event;
use Emberlyn\Models\Goal;
use Emberlyn\Models\GoalMilestone;
use Emberlyn\Models\Habit;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Task;
use Emberlyn\Services\GamificationService;

/**
 * Phase 5 — Planner dashboard aggregation.
 */
final class PlannerController
{
    /**
     * GET /planner/dashboard
     */
    public function dashboard(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        $userId = (int) $request->user['id'];
        $today = date('Y-m-d');

        // Today's + overdue tasks.
        $todayTasks = array_map([Task::class, 'hydrate'], Task::openForPair($pairId, $today));
        $overdue = [];
        foreach (Task::openForPair($pairId) as $row) {
            if ($row['due_date'] !== null && $row['due_date'] < $today) {
                $overdue[] = Task::hydrate($row);
            }
        }

        // Upcoming events (next 14 days).
        $upcoming = [];
        $now = date('Y-m-d H:i:s');
        $rows = Event::listForPairInRange($pairId, $today, date('Y-m-d', strtotime('+14 days')));
        foreach ($rows as $row) {
            if (strtotime((string) $row['start_datetime']) < strtotime($now)) {
                continue;
            }
            $upcoming[] = Event::hydrate($row);
            if (count($upcoming) >= 5) {
                break;
            }
        }

        // Active goals (top 3).
        $goals = [];
        foreach (array_slice(Goal::listForPair($pairId, Goal::STATUS_ACTIVE), 0, 3) as $row) {
            $goals[] = Goal::hydrate($row, GoalMilestone::forGoal((int) $row['id']));
        }

        // Habits (top 5).
        $habits = [];
        foreach (array_slice(Habit::listForPair($pairId), 0, 5) as $row) {
            $streak = \Emberlyn\Models\HabitLog::streak((int) $row['id']);
            $habits[] = Habit::hydrate($row, [
                'today_completed' => \Emberlyn\Models\HabitLog::isCompletedOn((int) $row['id'], $userId, $today),
                'current_streak' => $streak['current'],
                'longest_streak' => $streak['longest'],
                'last_completed_date' => $streak['last_completed_date'],
                'total_completions' => \Emberlyn\Models\HabitLog::count((int) $row['id']),
            ]);
        }

        // Gamification stats.
        $stats = CoupleStat::hydrate(CoupleStat::findOrCreate($pairId));
        $stats['badges'] = GamificationService::badges($stats);

        Response::success([
            'today_tasks' => $todayTasks,
            'overdue_tasks' => $overdue,
            'upcoming_events' => $upcoming,
            'goals' => $goals,
            'habits' => $habits,
            'stats' => $stats,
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
            Response::error('You must be paired to use the planner.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
