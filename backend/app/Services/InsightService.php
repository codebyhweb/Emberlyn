<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\ChatThread;
use Emberlyn\Models\Checkin;
use Emberlyn\Models\Message;
use Emberlyn\Models\Moment;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Models\RelationshipInsight;
use Emberlyn\Models\RelationshipScore;

/**
 * Generates data-driven relationship insights by comparing this week's
 * activity against the previous week. Insights are couple-level and stored
 * once per day (replaceForDate keeps the daily set idempotent).
 */
final class InsightService
{
    /**
     * Generate today's insights only when they don't exist yet, then return
     * the latest set. Keeps insight generation cheap and idempotent.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function generateIfStale(int $pairId): array
    {
        $date = date('Y-m-d');
        if (!RelationshipInsight::existsForDate($pairId, $date)) {
            self::generateForDate($pairId, $date);
        }
        return RelationshipInsight::latest($pairId, 10);
    }

    /**
     * @return array<int, array{type: string, title: string, description: string}>
     */
    public static function generateForDate(int $pairId, string $date): array
    {
        $pair = Pair::findById($pairId);
        $userIds = [(int) $pair['user_a_id'], (int) $pair['user_b_id']];
        $insights = [];

        $window = (int) config('wellness.insight_window_days');
        $weekStart = date('Y-m-d', strtotime('-' . ($window - 1) . ' days'));
        $prevStart = date('Y-m-d', strtotime('-' . ($window * 2 - 1) . ' days'));
        $prevEnd = date('Y-m-d', strtotime('-' . $window . ' days'));

        // Communication
        $thread = ChatThread::findByPairId($pairId);
        if ($thread !== null) {
            $thisWeek = Message::countForThreadBetween((int) $thread['id'], $weekStart, $date);
            $prevWeek = Message::countForThreadBetween((int) $thread['id'], $prevStart, $prevEnd);
            if ($thisWeek > 0) {
                $delta = $prevWeek > 0 ? (int) round(($thisWeek - $prevWeek) / $prevWeek * 100) : null;
                $insights[] = [
                    'type' => RelationshipInsight::TYPE_COMMUNICATION,
                    'title' => 'You exchanged ' . number_format($thisWeek) . ' messages this week',
                    'description' => $delta !== null && $delta >= 0
                        ? 'That is ' . $delta . '% more than last week — keep the connection alive.'
                        : ($delta !== null
                            ? 'That is ' . abs($delta) . '% fewer than last week — maybe plan a date night.'
                            : 'Every message keeps the bond strong.'),
                ];
            }
        }

        // Engagement (memories)
        $memories = Moment::countForPairBetween($pairId, $weekStart, $date);
        if ($memories > 0) {
            $insights[] = [
                'type' => RelationshipInsight::TYPE_ENGAGEMENT,
                'title' => 'You created ' . $memories . ' ' . ($memories === 1 ? 'memory' : 'memories') . ' together this week',
                'description' => 'Every memory strengthens your story. Keep capturing the moments between you.',
            ];
        }

        // Support (difficult moods)
        $toughDays = Mood::countNegativeForUsersBetween($userIds, $weekStart, $date);
        if ($toughDays >= 2) {
            $insights[] = [
                'type' => RelationshipInsight::TYPE_SUPPORT,
                'title' => 'A gentle check-in may be needed',
                'description' => 'One of you reported a difficult day ' . $toughDays . ' times this week. A kind word or a small gesture goes a long way.',
            ];
        }

        // Connection trend
        $connThis = Checkin::avgConnectionForUsersBetween($userIds, $weekStart, $date);
        $connPrev = Checkin::avgConnectionForUsersBetween($userIds, $prevStart, $prevEnd);
        if ($connThis !== null && $connPrev !== null) {
            if ($connThis > $connPrev + 0.5) {
                $insights[] = [
                    'type' => RelationshipInsight::TYPE_POSITIVE,
                    'title' => 'Your connection has been stronger this week than last week',
                    'description' => 'Your average connection score rose from ' . number_format($connPrev, 1) . ' to ' . number_format($connThis, 1) . '. Lovely work. 💚',
                ];
            } elseif ($connThis < $connPrev - 0.5) {
                $insights[] = [
                    'type' => RelationshipInsight::TYPE_WARNING,
                    'title' => 'Your connection dipped slightly this week',
                    'description' => 'Your average connection score went from ' . number_format($connPrev, 1) . ' to ' . number_format($connThis, 1) . '. A little quality time might help.',
                ];
            }
        }

        // Pulse trend
        $pulseThis = RelationshipScore::average($pairId, RelationshipScore::TYPE_DAILY, $weekStart, $date);
        $pulsePrev = RelationshipScore::average($pairId, RelationshipScore::TYPE_DAILY, $prevStart, $prevEnd);
        if ($pulseThis !== null && $pulsePrev !== null) {
            if ($pulseThis > $pulsePrev + 5) {
                $insights[] = [
                    'type' => RelationshipInsight::TYPE_TREND,
                    'title' => 'Your Relationship Pulse is on the rise',
                    'description' => 'Your pulse climbed from ' . (int) round($pulsePrev) . ' to ' . (int) round($pulseThis) . ' this week. Keep it up!',
                ];
            } elseif ($pulseThis < $pulsePrev - 10) {
                $insights[] = [
                    'type' => RelationshipInsight::TYPE_WARNING,
                    'title' => 'Your Relationship Pulse eased off this week',
                    'description' => 'Your pulse dropped from ' . (int) round($pulsePrev) . ' to ' . (int) round($pulseThis) . '. Small rituals — a daily check-in or a memory — can turn it around.',
                ];
            }
        }

        RelationshipInsight::replaceForDate($pairId, $date, $insights);
        return $insights;
    }
}
