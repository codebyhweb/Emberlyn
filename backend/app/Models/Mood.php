<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use Emberlyn\Services\MoodCatalog;
use PDO;

final class Mood
{
    /**
     * One mood per user per day (upsert on mood_date).
     */
    public static function upsert(int $userId, string $moodType, int $intensity, ?string $note, bool $isPrivate, string $date): array
    {
        $now = date('Y-m-d H:i:s');
        $stmt = Database::connection()->prepare(
            'INSERT INTO moods (user_id, mood_type, intensity, note, is_private, mood_date, created_at, updated_at)
             VALUES (:user_id, :mood_type, :intensity, :note, :is_private, :mood_date, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE
                mood_type = VALUES(mood_type), intensity = VALUES(intensity),
                note = VALUES(note), is_private = VALUES(is_private), updated_at = NOW()'
        );
        $stmt->execute([
            'user_id' => $userId,
            'mood_type' => $moodType,
            'intensity' => $intensity,
            'note' => $note,
            'is_private' => $isPrivate ? 1 : 0,
            'mood_date' => $date,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findForUserOn($userId, $date);
    }

    public static function findForUserOn(int $userId, string $date): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM moods WHERE user_id = :user_id AND mood_date = :mood_date LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'mood_date' => $date]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM moods WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Moods for one or more users within a date range, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function historyForUsers(array $userIds, string $from, string $to): array
    {
        if ($userIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM moods
             WHERE user_id IN (' . $in . ') AND mood_date BETWEEN :from AND :to
             ORDER BY mood_date DESC, id DESC'
        );
        $stmt->execute([...$userIds, 'from' => $from, 'to' => $to]);
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * Distinct dates with a mood for any of the given users (for streaks).
     *
     * @return array<int, string>
     */
    public static function distinctDatesForUsers(array $userIds, int $days): array
    {
        if ($userIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT mood_date FROM moods
             WHERE user_id IN (' . $in . ') AND mood_date >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
             ORDER BY mood_date DESC'
        );
        $stmt->execute([...$userIds, 'days' => $days]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Count of negatively-valenced moods for the given users in a window.
     */
    public static function countNegativeForUsersBetween(array $userIds, string $from, string $to): int
    {
        if ($userIds === []) {
            return 0;
        }
        $negative = MoodCatalog::negativeTypes();
        if ($negative === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $types = implode(',', array_fill(0, count($negative), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM moods
             WHERE user_id IN (' . $in . ')
               AND mood_date BETWEEN :from AND :to
               AND mood_type IN (' . $types . ')'
        );
        $stmt->execute([...$userIds, 'from' => $from, 'to' => $to, ...$negative]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, bool $hidePrivateNote = false): array
    {
        $meta = MoodCatalog::get((string) $row['mood_type']) ?? [];
        $note = ($hidePrivateNote && (int) $row['is_private'] === 1) ? null : $row['note'];
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'mood_type' => $row['mood_type'],
            'intensity' => (int) $row['intensity'],
            'note' => $note,
            'is_private' => (int) $row['is_private'] === 1,
            'mood_date' => $row['mood_date'],
            'created_at' => self::toIso($row['created_at']),
            'label' => $meta['label'] ?? (string) $row['mood_type'],
            'emoji' => $meta['emoji'] ?? '',
            'color' => $meta['color'] ?? '#94A3B8',
            'valence' => $meta['valence'] ?? 0.0,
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
