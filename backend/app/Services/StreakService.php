<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\ChatThread;
use Emberlyn\Models\Message;
use Emberlyn\Models\Moment;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Streak;
use Emberlyn\Models\Task;

/**
 * Computes current/longest streaks from stored activity and caches them in
 * the streaks table. A streak is a run of consecutive days ending today (or
 * yesterday, so a streak isn't broken before the current day has passed).
 */
final class StreakService
{
    /**
     * Recompute and persist all streak types for a pair.
     *
     * @return array<string, array{current: int, longest: int, last_activity_date: ?string}>
     */
    public static function refresh(int $pairId): array
    {
        $pair = Pair::findById($pairId);
        if ($pair === null) {
            return [];
        }
        $userIds = [(int) $pair['user_a_id'], (int) $pair['user_b_id']];
        $thread = ChatThread::findByPairId($pairId);

        $checkin = self::compute(
            Mood::distinctDatesForUsers($userIds, 366),
            self::previousLongest($pairId, Streak::TYPE_CHECKIN)
        );
        $communication = self::compute(
            $thread !== null ? Message::distinctDatesForThread((int) $thread['id'], 366) : [],
            self::previousLongest($pairId, Streak::TYPE_COMMUNICATION)
        );
        $memory = self::compute(
            Moment::distinctDatesForPair($pairId, 366),
            self::previousLongest($pairId, Streak::TYPE_MEMORY)
        );
        $task = self::compute(
            Task::distinctCompletedDatesForPair($pairId, 366),
            self::previousLongest($pairId, Streak::TYPE_TASK)
        );

        $result = [
            'checkin' => $checkin,
            'communication' => $communication,
            'memory' => $memory,
            'task' => $task,
        ];
        foreach ($result as $type => $streak) {
            Streak::upsert($pairId, $type, $streak['current'], $streak['longest'], $streak['last_activity_date']);
        }
        return $result;
    }

    private static function previousLongest(int $pairId, string $type): int
    {
        $existing = Streak::find($pairId, $type);
        return $existing !== null ? (int) $existing['longest_streak'] : 0;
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
}
