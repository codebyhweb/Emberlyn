<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AIContextStore;
use Emberlyn\Models\CoupleStat;
use Emberlyn\Models\Pair;

/**
 * Assembles the "long-term couple memory" context that is injected into
 * every AI prompt. Reads live counts/trends across all Emberlyn modules and
 * caches the assembled snapshot in ai_context_store for a short TTL.
 *
 * The same snapshot powers the /ai/analytics endpoint.
 */
final class ContextService
{
    public const TYPE_COUPLE = 'couple';

    /**
     * Build (and cache) the couple context snapshot.
     *
     * @param array<string, mixed> $userA
     * @param array<string, mixed> $userB
     * @return array<string, mixed>
     */
    public static function gather(int $pairId, array $userA, array $userB, bool $force = false): array
    {
        if (!$force) {
            $cached = AIContextStore::get($pairId, self::TYPE_COUPLE);
            if ($cached !== null) {
                return $cached;
            }
        }

        $db = Database::connection();

        // Couple identity + milestone.
        $pair = \Emberlyn\Models\Pair::findById($pairId);
        $pairedOn = $pair['paired_at'] ?? null;
        $years = 0;
        if ($pairedOn !== null && strtotime((string) $pairedOn) > 0) {
            $years = max(0, (int) floor((time() - strtotime((string) $pairedOn)) / 86400 / 365.25));
        }

        // Wellness: last 14 days of moods (either partner), last relationship score.
        $moods = [];
        $stmt = $db->prepare(
            'SELECT m.mood_type, m.intensity, m.mood_date, u.name AS user_name
             FROM moods m JOIN users u ON u.id = m.user_id
             WHERE u.id IN (:ua, :ub) AND m.mood_date >= :since
             ORDER BY m.mood_date DESC, m.id DESC LIMIT 60'
        );
        $stmt->execute([
            'ua' => (int) $userA['id'],
            'ub' => (int) $userB['id'],
            'since' => date('Y-m-d', strtotime('-14 days')),
        ]);
        foreach ($stmt->fetchAll() as $row) {
            $moods[] = [
                'type' => $row['mood_type'],
                'intensity' => (int) $row['intensity'],
                'date' => $row['mood_date'],
                'by' => $row['user_name'],
            ];
        }
        $stressRecent = count(array_filter($moods, static fn (array $m) => in_array($m['type'], ['stressed', 'anxious', 'angry', 'frustrated', 'sad'], true)));

        $score = null;
        $stmt = $db->prepare('SELECT score FROM relationship_scores WHERE pair_id = :pair_id ORDER BY score_date DESC LIMIT 1');
        $stmt->execute(['pair_id' => $pairId]);
        $scoreRow = $stmt->fetch();
        if ($scoreRow !== false) {
            $score = (int) $scoreRow['score'];
        }

        // Activity: messages + memories in the last 7 days, days since last memory.
        $stmt = $db->prepare(
            'SELECT COUNT(*) AS total FROM messages m
             JOIN chat_threads t ON t.id = m.thread_id
             WHERE t.pair_id = :pair_id AND m.created_at >= :since'
        );
        $stmt->execute(['pair_id' => $pairId, 'since' => date('Y-m-d H:i:s', strtotime('-7 days'))]);
        $messages7d = (int) $stmt->fetchColumn();

        $stmt = $db->prepare(
            'SELECT COUNT(*) AS total FROM moments WHERE pair_id = :pair_id AND created_at >= :since'
        );
        $stmt->execute(['pair_id' => $pairId, 'since' => date('Y-m-d H:i:s', strtotime('-7 days'))]);
        $memories7d = (int) $stmt->fetchColumn();

        $daysSinceMemory = null;
        $stmt = $db->prepare('SELECT MAX(memory_date) AS last FROM moments WHERE pair_id = :pair_id');
        $stmt->execute(['pair_id' => $pairId]);
        $lastMemory = $stmt->fetchColumn();
        if ($lastMemory !== false && $lastMemory !== null) {
            $daysSinceMemory = max(0, (int) floor((time() - strtotime((string) $lastMemory)) / 86400));
        }

        // Planner: active goals, open tasks, upcoming events, active habits.
        $count = static function (string $sql, array $bind): int {
            $stmt = Database::connection()->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };

        $activeGoals = $count('SELECT COUNT(*) FROM goals WHERE pair_id = :p AND status = "active"', ['p' => $pairId]);
        $openTasks = $count('SELECT COUNT(*) FROM tasks WHERE pair_id = :p AND status IN ("pending", "in_progress")', ['p' => $pairId]);
        $upcomingEvents = $count(
            'SELECT COUNT(*) FROM events WHERE pair_id = :p AND start_datetime >= :now',
            ['p' => $pairId, 'now' => date('Y-m-d H:i:s')]
        );
        $activeHabits = $count('SELECT COUNT(*) FROM habits WHERE pair_id = :p AND status = "active"', ['p' => $pairId]);

        // Finance: month spend, active budgets, savings goals, unpaid bills.
        $monthFrom = date('Y-m-01');
        $monthTo = date('Y-m-d');
        $stmt = $db->prepare('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE pair_id = :pair_id AND expense_date BETWEEN :from AND :to');
        $stmt->execute(['pair_id' => $pairId, 'from' => $monthFrom, 'to' => $monthTo]);
        $monthSpend = (float) $stmt->fetchColumn();

        $activeBudgets = $count('SELECT COUNT(*) FROM budgets WHERE pair_id = :p AND status = "active"', ['p' => $pairId]);
        $savingsGoals = [];
        $stmt = $db->prepare(
            'SELECT goal_name, current_amount, target_amount, status FROM savings_goals
             WHERE pair_id = :pair_id AND status = "active" ORDER BY created_at DESC LIMIT 5'
        );
        $stmt->execute(['pair_id' => $pairId]);
        foreach ($stmt->fetchAll() as $row) {
            $savingsGoals[] = [
                'name' => $row['goal_name'],
                'progress' => $row['target_amount'] > 0 ? (int) round((float) $row['current_amount'] / (float) $row['target_amount'] * 100) : 0,
            ];
        }
        $unpaidBills = $count(
            'SELECT COUNT(*) FROM bills b
             LEFT JOIN bill_payments p ON p.bill_id = b.id
             WHERE b.pair_id = :p AND p.id IS NULL',
            ['p' => $pairId]
        );

        // Long-term memories the couple has explicitly saved.
        $longTerm = \Emberlyn\Models\AIMemory::listForPair($pairId, null, 30);
        $preferences = [];
        $anniversary = null;
        foreach ($longTerm as $memory) {
            if ($memory['memory_type'] === 'anniversary') {
                $anniversary = $memory['content'];
            } elseif ($memory['memory_type'] === 'preference') {
                $preferences[] = $memory['content'];
            }
        }

        // Gamification stats + badges.
        $stats = CoupleStat::findOrCreate($pairId);
        $badges = GamificationService::badges($stats);

        $context = [
            'couple' => [
                'name_a' => $userA['name'],
                'name_b' => $userB['name'],
                'paired_on' => $pairedOn !== null ? Goal::toIso($pairedOn) : null,
                'years_together' => $years,
                'anniversary' => $anniversary,
            ],
            'wellness' => [
                'recent_moods' => $moods,
                'stress_signals_recent' => $stressRecent,
                'relationship_score' => $score,
            ],
            'activity' => [
                'messages_last_7d' => $messages7d,
                'memories_last_7d' => $memories7d,
                'days_since_last_memory' => $daysSinceMemory,
            ],
            'planner' => [
                'active_goals' => $activeGoals,
                'open_tasks' => $openTasks,
                'upcoming_events' => $upcomingEvents,
                'active_habits' => $activeHabits,
            ],
            'finance' => [
                'month_spend' => round($monthSpend, 2),
                'active_budgets' => $activeBudgets,
                'savings_goals' => $savingsGoals,
                'unpaid_bills' => $unpaidBills,
            ],
            'preferences' => $preferences,
            'level' => (int) $stats['level'],
            'xp' => (int) $stats['xp'],
            'badges' => $badges,
        ];

        AIContextStore::put($pairId, self::TYPE_COUPLE, $context, (int) config('ai.context_ttl_seconds', 300));
        return $context;
    }

    /**
     * Render the context as a compact, injectable text block for prompts.
     *
     * @param array<string, mixed> $context
     */
    public static function textBlock(array $context): string
    {
        $lines = [];
        $c = $context['couple'];
        $lines[] = sprintf(
            'Couple: %s and %s, together for %d year(s), paired %s.',
            $c['name_a'],
            $c['name_b'],
            $c['years_together'],
            (string) $c['paired_on']
        );
        if ($c['anniversary'] !== null) {
            $lines[] = 'Anniversary: ' . $c['anniversary'];
        }

        $w = $context['wellness'];
        if ($w['relationship_score'] !== null) {
            $lines[] = 'Relationship score: ' . $w['relationship_score'] . '/100';
        }
        if ($w['stress_signals_recent'] > 0) {
            $lines[] = 'Recent stress signals (14d): ' . $w['stress_signals_recent'] . ' low moods';
        }
        $recentMoods = array_slice($w['recent_moods'], 0, 5);
        if ($recentMoods !== []) {
            $moodSummary = implode(', ', array_map(
                static fn (array $m) => $m['type'] . '(' . $m['date'] . ')',
                $recentMoods
            ));
            $lines[] = 'Recent moods: ' . $moodSummary;
        }

        $a = $context['activity'];
        $lines[] = sprintf(
            'Activity (7d): %d messages, %d memories; days since last memory: %s.',
            $a['messages_last_7d'],
            $a['memories_last_7d'],
            $a['days_since_last_memory'] === null ? 'none yet' : $a['days_since_last_memory']
        );

        $p = $context['planner'];
        $lines[] = sprintf(
            'Planner: %d active goals, %d open tasks, %d upcoming events, %d active habits.',
            $p['active_goals'],
            $p['open_tasks'],
            $p['upcoming_events'],
            $p['active_habits']
        );

        $f = $context['finance'];
        $savings = $f['savings_goals'] === [] ? 'none' : implode(', ', array_map(
            static fn (array $s) => $s['name'] . ' (' . $s['progress'] . '%)',
            $f['savings_goals']
        ));
        $lines[] = sprintf(
            'Finance: spent %s this month, %d active budgets, %d unpaid bills; savings goals: %s.',
            $f['month_spend'],
            $f['active_budgets'],
            $f['unpaid_bills'],
            $savings
        );

        if ($context['preferences'] !== []) {
            $lines[] = 'Couple preferences: ' . implode('; ', $context['preferences']);
        }
        $lines[] = sprintf('Couple level %d (%d XP).', $context['level'], $context['xp']);

        return implode("\n", $lines);
    }
}
