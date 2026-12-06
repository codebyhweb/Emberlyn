<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

/**
 * Cached streak values per pair per activity type.
 */
final class Streak
{
    public const TYPE_CHECKIN = 'checkin';
    public const TYPE_COMMUNICATION = 'communication';
    public const TYPE_MEMORY = 'memory';
    public const TYPE_TASK = 'task';

    public static function find(int $pairId, string $type): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM streaks WHERE pair_id = :pair_id AND streak_type = :streak_type LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'streak_type' => $type]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function upsert(int $pairId, string $type, int $current, int $longest, ?string $lastActivityDate): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO streaks (pair_id, streak_type, current_streak, longest_streak, last_activity_date)
             VALUES (:pair_id, :streak_type, :current_streak, :longest_streak, :last_activity_date)
             ON DUPLICATE KEY UPDATE
                current_streak = VALUES(current_streak), longest_streak = VALUES(longest_streak),
                last_activity_date = VALUES(last_activity_date), updated_at = NOW()'
        );
        $stmt->execute([
            'pair_id' => $pairId,
            'streak_type' => $type,
            'current_streak' => $current,
            'longest_streak' => $longest,
            'last_activity_date' => $lastActivityDate,
        ]);
    }

    /**
     * All streaks for a pair, keyed by type.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forPair(int $pairId): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM streaks WHERE pair_id = :pair_id');
        $stmt->execute(['pair_id' => $pairId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['streak_type']] = self::hydrate($row);
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'pair_id' => (int) $row['pair_id'],
            'streak_type' => $row['streak_type'],
            'current_streak' => (int) $row['current_streak'],
            'longest_streak' => (int) $row['longest_streak'],
            'last_activity_date' => $row['last_activity_date'],
            'updated_at' => self::toIso($row['updated_at']),
        ];
    }

    private static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s.u', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
