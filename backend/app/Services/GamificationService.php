<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\CoupleStat;

/**
 * Lightweight gamification: XP awards, couple counters and achievement badges.
 */
final class GamificationService
{
    public static function completeTask(int $pairId, bool $recurring = false): void
    {
        $key = $recurring ? 'recurring_task' : 'task';
        CoupleStat::increment($pairId, 'tasks_completed');
        CoupleStat::addXp($pairId, (int) config('planner.xp.' . $key));
    }

    public static function logHabit(int $pairId): void
    {
        CoupleStat::increment($pairId, 'habits_logged');
        CoupleStat::addXp($pairId, (int) config('planner.xp.habit'));
    }

    public static function achieveGoal(int $pairId): void
    {
        CoupleStat::increment($pairId, 'goals_achieved');
        CoupleStat::addXp($pairId, (int) config('planner.xp.goal'));
    }

    public static function completeBucket(int $pairId): void
    {
        CoupleStat::increment($pairId, 'bucket_completed');
        CoupleStat::addXp($pairId, (int) config('planner.xp.bucket'));
    }

    public static function createEvent(int $pairId): void
    {
        CoupleStat::increment($pairId, 'events_created');
        CoupleStat::addXp($pairId, (int) config('planner.xp.event'));
    }

    public static function createBudget(int $pairId): void
    {
        CoupleStat::increment($pairId, 'budgets_created');
        CoupleStat::addXp($pairId, (int) config('finance.xp.budget'));
    }

    public static function saveContribution(int $pairId): void
    {
        CoupleStat::addXp($pairId, (int) config('finance.xp.contribution'));
    }

    public static function payBill(int $pairId): void
    {
        CoupleStat::increment($pairId, 'bills_paid');
        CoupleStat::addXp($pairId, (int) config('finance.xp.bill'));
    }

    public static function completeSavingsGoal(int $pairId): void
    {
        CoupleStat::increment($pairId, 'savings_achieved');
        CoupleStat::addXp($pairId, (int) config('finance.xp.savings'));
    }

    public static function aiInteraction(int $pairId): void
    {
        CoupleStat::increment($pairId, 'ai_interactions');
        CoupleStat::addXp($pairId, (int) config('ai.xp.assistant', 2));
    }

    public static function createVaultItem(int $pairId): void
    {
        CoupleStat::increment($pairId, 'vault_items_created');
        CoupleStat::addXp($pairId, (int) config('vault.xp.item', 5));
    }

    public static function createVaultFolder(int $pairId): void
    {
        CoupleStat::addXp($pairId, (int) config('vault.xp.folder', 2));
    }

    /**
     * Derive achievement badges from the couple stats.
     *
     * @param array<string, mixed> $stats
     * @return array<int, array{key: string, title: string, description: string}>
     */
    public static function badges(array $stats): array
    {
        $badges = [];
        if ((int) ($stats['tasks_completed'] ?? 0) >= 50) {
            $badges[] = ['key' => 'tasks_50', 'title' => 'Task Champions', 'description' => 'Completed 50 tasks together'];
        }
        if ((int) ($stats['tasks_completed'] ?? 0) >= 10) {
            $badges[] = ['key' => 'tasks_10', 'title' => 'Getting Things Done', 'description' => 'Completed 10 tasks together'];
        }
        if ((int) ($stats['goals_achieved'] ?? 0) >= 1) {
            $badges[] = ['key' => 'first_goal', 'title' => 'Goal Crushers', 'description' => 'Achieved your first goal'];
        }
        if ((int) ($stats['bucket_completed'] ?? 0) >= 1) {
            $badges[] = ['key' => 'first_bucket', 'title' => 'Dream Chasers', 'description' => 'Completed your first bucket list item'];
        }
        if ((int) ($stats['habits_logged'] ?? 0) >= 30) {
            $badges[] = ['key' => 'habits_30', 'title' => 'Habit Builders', 'description' => 'Logged 30 habit completions'];
        }
        if ((int) ($stats['savings_achieved'] ?? 0) >= 1) {
            $badges[] = ['key' => 'first_savings', 'title' => 'First Savings Goal', 'description' => 'Achieved your first savings goal'];
        }
        if ((int) ($stats['budgets_created'] ?? 0) >= 3) {
            $badges[] = ['key' => 'budget_master', 'title' => 'Budget Master', 'description' => 'Created 3 budgets together'];
        }
        if ((int) ($stats['bills_paid'] ?? 0) >= 5) {
            $badges[] = ['key' => 'bill_streak', 'title' => 'Bill Streak', 'description' => 'Paid 5 bills on time'];
        }
        if ((int) ($stats['ai_interactions'] ?? 0) >= (int) config('ai.badges.curious_threshold', 5)) {
            $badges[] = ['key' => 'ai_curious', 'title' => 'AI Curious', 'description' => 'Started ' . (int) config('ai.badges.curious_threshold', 5) . ' AI conversations'];
        }
        if ((int) ($stats['vault_items_created'] ?? 0) >= (int) config('vault.badges.curator_threshold', 10)) {
            $badges[] = ['key' => 'vault_curator', 'title' => 'Vault Curator', 'description' => 'Stored ' . (int) config('vault.badges.curator_threshold', 10) . ' items in the Vault'];
        }
        return $badges;
    }
}
