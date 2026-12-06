<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class HabitLog
{
    /**
     * Upsert a completion log for a user on a date.
     */
    public static function log(int $habitId, int $userId, string $date): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO habit_logs (uuid, habit_id, user_id, completed_date)
             VALUES (:uuid, :habit_id, :user_id, :completed_date)
             ON DUPLICATE KEY UPDATE completed_date = VALUES(completed_date)'
        );
        $stmt->execute(['uuid' => uuid(), 'habit_id' => $habitId, 'user_id' => $userId, 'completed_date' => $date]);
    }

    public static function remove(int $habitId, int $userId, string $date): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM habit_logs WHERE habit_id = :habit_id AND user_id = :user_id AND completed_date = :completed_date'
        );
        $stmt->execute(['habit_id' => $habitId, 'user_id' => $userId, 'completed_date' => $date]);
    }

    public static function isCompletedOn(int $habitId, int $userId, string $date): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM habit_logs WHERE habit_id = :habit_id AND user_id = :user_id AND completed_date = :completed_date LIMIT 1'
        );
        $stmt->execute(['habit_id' => $habitId, 'user_id' => $userId, 'completed_date' => $date]);
        return $stmt->fetch() !== false;
    }

    /**
     * Distinct completed dates for a habit (either partner counts toward the
     * couple's completion of that day).
     *
     * @return array<int, string>
     */
    public static function distinctDates(int $habitId, int $days = 366): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT completed_date FROM habit_logs
             WHERE habit_id = :habit_id AND completed_date >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
             ORDER BY completed_date DESC'
        );
        $stmt->bindValue('habit_id', $habitId, PDO::PARAM_INT);
        $stmt->bindValue('days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function count(int $habitId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM habit_logs WHERE habit_id = :habit_id');
        $stmt->execute(['habit_id' => $habitId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Current/longest couple streak for a habit (consecutive completed days,
     * counting back from today or yesterday).
     *
     * @return array{current: int, longest: int, last_completed_date: ?string}
     */
    public static function streak(int $habitId): array
    {
        $dates = self::distinctDates($habitId);
        $set = array_flip($dates);
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        $start = $today;
        if (!isset($set[$today])) {
            if (!isset($set[$yesterday])) {
                return ['current' => 0, 'longest' => self::maxRun($set), 'last_completed_date' => null];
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
            'longest' => max($current, self::maxRun($set)),
            'last_completed_date' => $start,
        ];
    }

    private static function maxRun(array $set): int
    {
        $dates = array_keys($set);
        if ($dates === []) {
            return 0;
        }
        sort($dates);
        $best = 0;
        $run = 1;
        for ($i = 1, $n = count($dates); $i < $n; $i++) {
            $diff = (strtotime($dates[$i]) - strtotime($dates[$i - 1])) / 86400;
            if ($diff === 1) {
                $run++;
            } else {
                $best = max($best, $run);
                $run = 1;
            }
        }
        return max($best, $run);
    }
}
