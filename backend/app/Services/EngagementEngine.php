<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\ChatThread;
use Emberlyn\Models\CoupleStat;
use Emberlyn\Models\EngagementStreak;
use Emberlyn\Models\Message;
use Emberlyn\Models\Moment;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Task;

/**
 * The Emberlyn Engagement Engine — behavioral logic, streaks and nudges.
 *
 * Streaks are recomputed from real activity (not guesses), stored in
 * engagement_streaks, and milestones award XP + a celebratory notification.
 * Nudges power re-engagement without being spammy.
 */
final class EngagementEngine
{
    /**
     * Recompute + persist all five streaks. Optionally awards milestone XP
     * and queues streak notifications.
     *
     * @return array<string, array{current: int, longest: int, last_activity_date: ?string, last_milestone: int}>
     */
    public static function refreshStreaks(int $pairId, bool $awardMilestones = true): array
    {
        $pair = Pair::findById($pairId);
        if ($pair === null) {
            return [];
        }
        $userIds = [(int) $pair['user_a_id'], (int) $pair['user_b_id']];
        $thread = ChatThread::findByPairId($pairId);

        $chatDates = $thread !== null ? Message::distinctDatesForThread((int) $thread['id'], 366) : [];
        $moodDates = Mood::distinctDatesForUsers($userIds, 366);
        $memoryDates = Moment::distinctDatesForPair($pairId, 366);
        $taskDates = Task::distinctCompletedDatesForPair($pairId, 366);
        $engagementDates = array_values(array_unique(array_merge($chatDates, $moodDates, $memoryDates, $taskDates)));

        $result = [];
        foreach ([
            'chat' => $chatDates,
            'mood' => $moodDates,
            'memory' => $memoryDates,
            'task' => $taskDates,
            'engagement' => $engagementDates,
        ] as $type => $dates) {
            $previous = EngagementStreak::findByPairAndType($pairId, $type);
            $streak = self::compute($dates, $previous !== null ? (int) $previous['longest_streak'] : 0);
            $streak['last_milestone'] = $previous !== null ? (int) $previous['last_milestone'] : 0;

            if ($awardMilestones) {
                $streak['last_milestone'] = self::awardMilestones($pairId, $type, $streak, $pair);
            }

            EngagementStreak::upsert(
                $pairId,
                $type,
                $streak['current'],
                $streak['longest'],
                $streak['last_activity_date']
            );
            $result[$type] = $streak;
        }
        return $result;
    }

    /**
     * Engagement summary for the dashboard.
     */
    public static function summary(int $pairId): array
    {
        $streaks = EngagementStreak::allForPair($pairId);
        $pair = Pair::findById($pairId);
        $userIds = $pair !== null ? [(int) $pair['user_a_id'], (int) $pair['user_b_id']] : [];

        $today = date('Y-m-d 00:00:00');
        $weekAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
        $db = Database::connection();

        $count = static function (string $sql, array $bind) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };

        $todayActivity = $count(
            'SELECT COUNT(*) FROM engagement_events_log WHERE couple_id = :p AND created_at >= :d',
            ['p' => $pairId, 'd' => $today]
        );
        $weekActivity = $count(
            'SELECT COUNT(*) FROM engagement_events_log WHERE couple_id = :p AND created_at >= :w',
            ['p' => $pairId, 'w' => $weekAgo]
        );

        $todayMessages = $count(
            'SELECT COUNT(*) FROM messages m JOIN chat_threads t ON t.id = m.thread_id WHERE t.pair_id = :p AND m.created_at >= :d',
            ['p' => $pairId, 'd' => $today]
        );
        $weekMessages = $count(
            'SELECT COUNT(*) FROM messages m JOIN chat_threads t ON t.id = m.thread_id WHERE t.pair_id = :p AND m.created_at >= :w',
            ['p' => $pairId, 'w' => $weekAgo]
        );

        $score = self::engagementScore($streaks, $todayActivity, $weekActivity);

        return [
            'streaks' => $streaks,
            'activity' => [
                'today_events' => $todayActivity,
                'week_events' => $weekActivity,
                'today_messages' => $todayMessages,
                'week_messages' => $weekMessages,
            ],
            'engagement_score' => $score,
            'members' => $userIds,
        ];
    }

    /**
     * Nudge suggestions based on live behavior (inactivity, no chat,
     * anniversary window). Returns the list; caller decides to notify.
     *
     * @return array<int, array{type: string, template_id: string, message: string}>
     */
    public static function nudges(int $pairId): array
    {
        $pair = Pair::findById($pairId);
        if ($pair === null) {
            return [];
        }
        $userIds = [(int) $pair['user_a_id'], (int) $pair['user_b_id']];
        $thread = ChatThread::findByPairId($pairId);
        $chatDates = $thread !== null ? Message::distinctDatesForThread((int) $thread['id'], 366) : [];
        $nudges = [];

        // No chat for N days.
        $lastChat = $chatDates === [] ? null : max($chatDates);
        if ($lastChat !== null) {
            $days = (int) floor((time() - strtotime((string) $lastChat)) / 86400);
            if ($days >= (int) config('engagement.no_chat_days', 2)) {
                $nudges[] = [
                    'type' => 'no_chat',
                    'template_id' => 'no_chat',
                    'message' => TemplateEngine::render('no_chat', [
                        'days' => $days,
                        'starter' => 'What’s one thing you’re grateful for today?',
                    ]),
                ];
            }
        } elseif ($chatDates === []) {
            $nudges[] = [
                'type' => 'no_chat',
                'template_id' => 'no_chat',
                'message' => TemplateEngine::render('no_chat', ['days' => 0, 'starter' => 'Say hi to your partner!']),
            ];
        }

        // Inactivity (no events in N hours).
        $stmt = Database::connection()->prepare(
            'SELECT MAX(created_at) FROM engagement_events_log WHERE couple_id = :p'
        );
        $stmt->execute(['p' => $pairId]);
        $last = $stmt->fetchColumn();
        if ($last !== false && $last !== null) {
            $hours = (int) floor((time() - strtotime((string) $last)) / 3600);
            if ($hours >= (int) config('engagement.inactivity_hours', 24)) {
                $nudges[] = [
                    'type' => 'inactivity',
                    'template_id' => 'inactivity',
                    'message' => TemplateEngine::render('inactivity'),
                ];
            }
        }

        // Anniversary window.
        $anniversary = null;
        $stmt = Database::connection()->prepare(
            'SELECT content FROM ai_memories WHERE pair_id = :p AND memory_type = "anniversary" ORDER BY created_at DESC LIMIT 1'
        );
        $stmt->execute(['p' => $pairId]);
        $memory = $stmt->fetchColumn();
        if ($memory !== false && $memory !== null && strtotime((string) $memory) > 0) {
            $anniversary = (string) $memory;
        }
        if ($anniversary === null && $pair['paired_at'] !== null) {
            $anniversary = date('Y-m-d', strtotime((string) $pair['paired_at']));
        }
        if ($anniversary !== null) {
            $days = self::daysUntilNext((string) $anniversary);
            if ($days !== null && $days <= (int) config('engagement.anniversary_window_days', 7) && $days > 0) {
                $nudges[] = [
                    'type' => 'anniversary',
                    'template_id' => 'anniversary',
                    'message' => TemplateEngine::render('anniversary', ['days' => $days]),
                ];
            }
        }

        return $nudges;
    }

    /**
     * Re-engagement pass: enqueue nudges as notifications for both partners.
     * Returns how many nudges were queued.
     */
    public static function checkAndNotify(int $pairId): int
    {
        $pair = Pair::findById($pairId);
        if ($pair === null) {
            return 0;
        }
        $queued = 0;
        foreach (self::nudges($pairId) as $nudge) {
            $category = $nudge['type'] === 'anniversary' ? 'emotional' : 'engagement';
            $title = TemplateEngine::titleFor($nudge['template_id']);
            foreach ([(int) $pair['user_a_id'], (int) $pair['user_b_id']] as $userId) {
                if (NotificationService::mayNotify($userId, $category, 'in_app')) {
                    NotificationService::enqueue(
                        $userId,
                        $pairId,
                        $category,
                        $nudge['type'],
                        $title,
                        $nudge['message'],
                        ['nudge' => $nudge['type']],
                        'in_app'
                    );
                    $queued++;
                }
            }
        }
        return $queued;
    }

    /**
     * @param array<int, string> $dates
     * @return array{current: int, longest: int, last_activity_date: ?string}
     */
    private static function compute(array $dates, int $previousLongest): array
    {
        $set = array_flip($dates);
        $today = date('Y-m-d');

        $start = $today;
        if (!isset($set[$today])) {
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            if (!isset($set[$yesterday])) {
                return ['current' => 0, 'longest' => $previousLongest, 'last_activity_date' => null];
            }
            $start = $yesterday;
        }

        $current = 0;
        $cursor = $start;
        while (isset($set[$cursor])) {
            $current++;
            $cursor = date('Y-m-d', strtotime($cursor . ' -1 day'));
        }
        return [
            'current' => $current,
            'longest' => max($previousLongest, $current),
            'last_activity_date' => $start,
        ];
    }

    /**
     * Award XP + notify when a streak crosses a milestone.
     *
     * @param array<string, mixed> $streak
     * @param array<string, mixed> $pair
     */
    private static function awardMilestones(int $pairId, string $type, array &$streak, array $pair): int
    {
        $milestones = (array) config('engagement.streak.milestones', [7, 14, 30]);
        $last = (int) $streak['last_milestone'];
        $newLast = $last;
        $current = (int) $streak['current'];
        foreach ($milestones as $milestone) {
            $milestone = (int) $milestone;
            if ($current >= $milestone && $milestone > $last) {
                $xp = (int) config('engagement.streak.milestone_xp', 50);
                CoupleStat::addXp($pairId, $xp);
                $message = TemplateEngine::render('streak_milestone', [
                    'streak_days' => $current,
                    'type' => $type,
                ]);
                foreach ([(int) $pair['user_a_id'], (int) $pair['user_b_id']] as $userId) {
                    if (NotificationService::mayNotify($userId, 'engagement', 'in_app')) {
                        NotificationService::enqueue(
                            $userId,
                            $pairId,
                            'engagement',
                            'streak_milestone',
                            TemplateEngine::titleFor('streak_milestone'),
                            $message,
                            ['streak_type' => $type, 'streak_days' => $current],
                            'in_app'
                        );
                    }
                }
                $newLast = max($newLast, $milestone);
            }
        }
        return $newLast;
    }

    /**
     * @param array<int, array<string, mixed>> $streaks
     */
    private static function engagementScore(array $streaks, int $todayActivity, int $weekActivity): int
    {
        $streakScore = 0;
        foreach ($streaks as $streak) {
            $streakScore += min(10, (int) $streak['current_streak']);
        }
        $activityScore = min(30, $todayActivity * 3 + (int) round($weekActivity / 3));
        return min(100, $streakScore + $activityScore);
    }

    private static function daysUntilNext(string $date): ?int
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        if ($dt === false) {
            return null;
        }
        $now = new \DateTime('today');
        $next = new \DateTime($now->format('Y') . '-' . $dt->format('m-d'));
        if ($next < $now) {
            $next->modify('+1 year');
        }
        return (int) $now->diff($next)->days;
    }
}
