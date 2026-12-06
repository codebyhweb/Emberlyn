<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\AIInsight;

/**
 * Relationship Intelligence Engine.
 *
 * Produces safe, deterministic insights and recommendations from the
 * couple's real Emberlyn data (moods, messages, memories, goals, finance).
 * Insights are persisted to ai_insights; recommendations are computed on
 * read. The optional AI narrative layer (LLM) can enrich these later
 * without replacing the deterministic core.
 */
final class InsightEngineService
{
    private const LOW_MOODS = ['stressed', 'anxious', 'angry', 'frustrated', 'sad', 'lonely'];

    /**
     * Generate + persist a fresh batch of insights for a pair.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function generate(int $pairId, array $userA, array $userB, bool $force = false): array
    {
        $context = ContextService::gather($pairId, $userA, $userB, $force);
        $insights = [];

        // --- Emotional trend (this week vs last week) ---
        $moods = $context['wellness']['recent_moods'];
        $thisWeek = array_filter($moods, static fn (array $m) => strtotime((string) $m['date']) >= strtotime('-7 days'));
        $lastWeek = array_filter($moods, static fn (array $m) => strtotime((string) $m['date']) >= strtotime('-14 days') && strtotime((string) $m['date']) < strtotime('-7 days'));
        $lowThis = count(array_filter($thisWeek, static fn (array $m) => in_array($m['type'], self::LOW_MOODS, true)));
        $lowLast = count(array_filter($lastWeek, static fn (array $m) => in_array($m['type'], self::LOW_MOODS, true)));

        if ($lowThis < $lowLast) {
            $insights[] = [
                'insight_type' => 'emotion',
                'content' => 'Your emotional connection looks brighter — fewer low moods this week than last. Keep the supportive energy going.',
                'confidence_score' => 0.85,
            ];
        } elseif ($lowThis > 0 && $lowThis >= $lowLast) {
            $insights[] = [
                'insight_type' => 'emotion',
                'content' => 'Stress levels appear elevated this week. A gentle check-in with each other might help.',
                'confidence_score' => 0.8,
            ];
        }

        // --- Memory freshness ---
        $daysSince = $context['activity']['days_since_last_memory'];
        if ($daysSince !== null && $daysSince >= 12) {
            $insights[] = [
                'insight_type' => 'memory',
                'content' => "You haven't created a memory in {$daysSince} days. A quick photo or note could keep your timeline alive.",
                'confidence_score' => 0.9,
            ];
        }

        // --- Communication activity ---
        $messages7d = $context['activity']['messages_last_7d'];
        if ($messages7d >= 20) {
            $insights[] = [
                'insight_type' => 'communication',
                'content' => "You exchanged {$messages7d} messages this week — great momentum in your conversations.",
                'confidence_score' => 0.85,
            ];
        } elseif ($messages7d < 5) {
            $insights[] = [
                'insight_type' => 'communication',
                'content' => "Only {$messages7d} messages this week. A small conversation starter could reconnect you.",
                'confidence_score' => 0.8,
            ];
        }

        // --- Shared goal completion ---
        $achieved = self::achievedGoals($pairId);
        if ($achieved > 0) {
            $insights[] = [
                'insight_type' => 'planner',
                'content' => "You completed {$achieved} goal" . ($achieved === 1 ? '' : 's') . ' together. That shared progress is worth celebrating.',
                'confidence_score' => 0.9,
            ];
        }

        // --- Finance health ---
        $finance = $context['finance'];
        if ($finance['unpaid_bills'] > 0) {
            $insights[] = [
                'insight_type' => 'finance',
                'content' => "You have {$finance['unpaid_bills']} unpaid bill" . ($finance['unpaid_bills'] === 1 ? '' : 's') . '. Planning them now avoids a late surprise.',
                'confidence_score' => 0.85,
            ];
        }
        $overBudgets = self::overspentBudgets($pairId);
        foreach ($overBudgets as $title) {
            $insights[] = [
                'insight_type' => 'finance',
                'content' => "'{$title}' is over budget this period. A small tweak could bring it back on track.",
                'confidence_score' => 0.85,
            ];
        }

        // Persist only new insights (avoid duplicates within 24h).
        $stored = [];
        foreach ($insights as $insight) {
            if (self::recentlyStored($pairId, $insight['content'])) {
                continue;
            }
            $row = AIInsight::create(array_merge($insight, ['pair_id' => $pairId, 'source' => 'auto']));
            $stored[] = $row;
        }

        // Merge freshly stored with the most recent persisted insights.
        $recent = AIInsight::listForPair($pairId, 10);
        $byId = [];
        foreach ($recent as $r) {
            $byId[(int) $r['id']] = $r;
        }
        foreach ($stored as $r) {
            $byId[(int) $r['id']] = $r;
        }
        usort($byId, static fn (array $x, array $y) => strcmp($y['created_at'], $x['created_at']));
        return array_slice(array_values($byId), 0, 10);
    }

    /**
     * Actionable recommendations derived from live context.
     *
     * @return array<int, array{type: string, title: string, description: string, icon: string, module: string}>
     */
    public static function recommendations(int $pairId, array $userA, array $userB): array
    {
        $context = ContextService::gather($pairId, $userA, $userB);
        $out = [];

        $daysSince = $context['activity']['days_since_last_memory'];
        if ($daysSince === null) {
            $out[] = [
                'type' => 'action',
                'title' => 'Add your first memory',
                'description' => 'Capture the first moment on your timeline.',
                'icon' => '📸',
                'module' => 'moments',
            ];
        } elseif ($daysSince >= 7) {
            $out[] = [
                'type' => 'action',
                'title' => "It's been {$daysSince} days",
                'description' => 'Create a new memory to keep your timeline fresh.',
                'icon' => '📸',
                'module' => 'moments',
            ];
        }

        if ($context['wellness']['stress_signals_recent'] >= 2) {
            $out[] = [
                'type' => 'suggestion',
                'title' => 'Try a mood check-in',
                'description' => 'A few low moods lately — a shared check-in can help you tune in.',
                'icon' => '💚',
                'module' => 'wellness',
            ];
        }

        if ($context['finance']['unpaid_bills'] > 0) {
            $out[] = [
                'type' => 'warning',
                'title' => 'Bills need attention',
                'description' => "{$context['finance']['unpaid_bills']} unpaid bill(s) — review them together.",
                'icon' => '🧾',
                'module' => 'finance',
            ];
        }

        if ($context['finance']['savings_goals'] === []) {
            $out[] = [
                'type' => 'suggestion',
                'title' => 'Start a savings goal',
                'description' => 'A shared goal makes saving feel like a team win.',
                'icon' => '🏦',
                'module' => 'finance',
            ];
        }

        if ($context['activity']['messages_last_7d'] < 5) {
            $out[] = [
                'type' => 'suggestion',
                'title' => 'Reconnect with a message',
                'description' => 'Send a small "thinking of you" note to your partner.',
                'icon' => '💬',
                'module' => 'chat',
            ];
        }

        if ($context['planner']['active_goals'] > 0) {
            $out[] = [
                'type' => 'suggestion',
                'title' => 'Advance a shared goal',
                'description' => "You have {$context['planner']['active_goals']} active goal(s) — pick one small step today.",
                'icon' => '🎯',
                'module' => 'planner',
            ];
        }

        if (count($out) < 3) {
            $out[] = [
                'type' => 'suggestion',
                'title' => 'Plan a date night',
                'description' => 'Ask the Planner Assistant for ideas built around your routines.',
                'icon' => '🌙',
                'module' => 'ai',
            ];
        }

        return array_slice($out, 0, 5);
    }

    private static function achievedGoals(int $pairId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM goals WHERE pair_id = :p AND status = "achieved"');
        $stmt->execute(['p' => $pairId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<int, string>
     */
    private static function overspentBudgets(int $pairId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT title FROM budgets WHERE pair_id = :p AND status = "active" AND budget_amount > 0'
        );
        $stmt->execute(['p' => $pairId]);
        $titles = [];
        foreach ($stmt->fetchAll() as $budget) {
            $spent = \Emberlyn\Models\Budget::spentForBudget(
                $pairId,
                $budget['category'],
                $budget['start_date'],
                $budget['end_date']
            );
            if ($spent > (float) $budget['budget_amount']) {
                $titles[] = $budget['title'];
            }
        }
        return $titles;
    }

    private static function recentlyStored(int $pairId, string $content): bool
    {
        $since = date('Y-m-d H:i:s', strtotime('-24 hours'));
        $stmt = Database::connection()->prepare(
            'SELECT id FROM ai_insights WHERE pair_id = :p AND content = :content AND created_at >= :since LIMIT 1'
        );
        $stmt->execute(['p' => $pairId, 'content' => $content, 'since' => $since]);
        return $stmt->fetch() !== false;
    }
}
