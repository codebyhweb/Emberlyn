<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\ChatThread;
use Emberlyn\Models\Checkin;
use Emberlyn\Models\Message;
use Emberlyn\Models\Moment;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Models\RelationshipScore;
use Emberlyn\Models\Streak;

/**
 * Relationship Pulse — a 0-100 daily score derived from couple activity.
 *
 * Factor weights (sum = 100):
 *   positivity  30 — avg mood valence, intensity-weighted
 *   chat        20 — daily message volume (scaled to 100 msgs)
 *   memory      15 — memories created that day (scaled to 5)
 *   consistency 10 — both partners checked in
 *   streaks     15 — active check-in + communication streaks
 *   engagement  10 — average connection score (1-10)
 *
 * Daily scores are cached in relationship_scores (lazy aggregation), so
 * history reads never recompute past days unless the row is missing.
 */
final class RelationshipScoreService
{
    public const WEIGHTS = [
        'positivity' => 30,
        'chat' => 20,
        'memory' => 15,
        'consistency' => 10,
        'streaks' => 15,
        'engagement' => 10,
    ];

    /**
     * Today's pulse + week/month averages + streaks.
     *
     * @return array<string, mixed>
     */
    public static function today(int $pairId): array
    {
        $date = date('Y-m-d');
        $daily = self::computeDaily($pairId, $date);
        RelationshipScore::upsert($pairId, RelationshipScore::TYPE_DAILY, $date, $daily['score']);

        return [
            'date' => $date,
            'score' => $daily['score'],
            'factors' => $daily['factors'],
            'week_avg' => self::windowAverage($pairId, $date, 7),
            'month_avg' => self::windowAverage($pairId, $date, 30),
            'streaks' => Streak::forPair($pairId),
        ];
    }

    /**
     * Daily pulse history, backfilling missing rows for the window.
     *
     * @return array<int, array{date: string, score: int}>
     */
    public static function history(int $pairId, int $days = 30): array
    {
        $days = max(7, min($days, 90));
        $to = date('Y-m-d');
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $cursor = strtotime($from);
        $end = strtotime($to);
        while ($cursor <= $end) {
            $day = date('Y-m-d', $cursor);
            if (!RelationshipScore::exists($pairId, RelationshipScore::TYPE_DAILY, $day)) {
                $daily = self::computeDaily($pairId, $day);
                RelationshipScore::upsert($pairId, RelationshipScore::TYPE_DAILY, $day, $daily['score']);
            }
            $cursor = strtotime('+1 day', $cursor);
        }

        return RelationshipScore::history($pairId, RelationshipScore::TYPE_DAILY, $from, $to);
    }

    /**
     * @return array{score: int, factors: array<string, mixed>}
     */
    public static function computeDaily(int $pairId, string $date): array
    {
        $pair = Pair::findById($pairId);
        $userA = (int) $pair['user_a_id'];
        $userB = (int) $pair['user_b_id'];
        $userIds = [$userA, $userB];

        $moodA = Mood::findForUserOn($userA, $date);
        $moodB = Mood::findForUserOn($userB, $date);

        // Positivity (0..30): intensity-weighted average valence mapped to [0,1].
        $valences = [];
        if ($moodA !== null) {
            $valences[] = MoodCatalog::valence((string) $moodA['mood_type']) * ((int) $moodA['intensity'] / 5.0);
        }
        if ($moodB !== null) {
            $valences[] = MoodCatalog::valence((string) $moodB['mood_type']) * ((int) $moodB['intensity'] / 5.0);
        }
        $avgValence = $valences === [] ? 0.0 : array_sum($valences) / count($valences);
        $positivity = (int) round((($avgValence + 1.0) / 2.0) * self::WEIGHTS['positivity']);

        // Consistency (0..10): both partners checked in.
        $consistency = 0;
        if ($moodA !== null && $moodB !== null) {
            $consistency = self::WEIGHTS['consistency'];
        } elseif ($moodA !== null || $moodB !== null) {
            $consistency = (int) floor(self::WEIGHTS['consistency'] / 2);
        }

        // Chat (0..20): scaled to 100 messages/day.
        $thread = ChatThread::findByPairId($pairId);
        $threadId = $thread !== null ? (int) $thread['id'] : null;
        $messages = $threadId !== null ? Message::countForThreadOnDate($threadId, $date) : 0;
        $chat = min(self::WEIGHTS['chat'], (int) round(min($messages, 100) / 100 * self::WEIGHTS['chat']));

        // Memory (0..15): scaled to 5 memories/day.
        $memories = Moment::countForPairOnDate($pairId, $date);
        $memory = min(self::WEIGHTS['memory'], (int) round(min($memories, 5) / 5 * self::WEIGHTS['memory']));

        // Streaks (0..15): check-in + communication days scaled to 14.
        $streaks = StreakService::refresh($pairId);
        $checkinStreak = (int) ($streaks['checkin']['current'] ?? 0);
        $commStreak = (int) ($streaks['communication']['current'] ?? 0);
        $streakScore = min(self::WEIGHTS['streaks'], (int) round(($checkinStreak + $commStreak) / 14 * self::WEIGHTS['streaks']));

        // Engagement (0..10): average connection score.
        $connection = Checkin::avgConnectionForUsers($userIds, $date);
        $engagement = $connection !== null ? (int) round($connection / 10 * self::WEIGHTS['engagement']) : 0;

        $score = (int) round(min(100, max(0, $positivity + $consistency + $chat + $memory + $streakScore + $engagement)));

        return [
            'score' => $score,
            'factors' => [
                'positivity' => $positivity,
                'consistency' => $consistency,
                'chat' => $chat,
                'memory' => $memory,
                'streaks' => $streakScore,
                'engagement' => $engagement,
                'raw' => [
                    'messages' => $messages,
                    'memories' => $memories,
                    'connection_avg' => $connection,
                ],
            ],
        ];
    }

    private static function windowAverage(int $pairId, string $to, int $days): ?float
    {
        if (!RelationshipScore::exists($pairId, RelationshipScore::TYPE_DAILY, $to)) {
            $daily = self::computeDaily($pairId, $to);
            RelationshipScore::upsert($pairId, RelationshipScore::TYPE_DAILY, $to, $daily['score']);
        }
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days', strtotime($to)));
        return RelationshipScore::average($pairId, RelationshipScore::TYPE_DAILY, $from, $to);
    }
}
