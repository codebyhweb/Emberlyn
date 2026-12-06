<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

/**
 * Daily emotional check-ins (optional answers attached to the day's mood).
 */
final class Checkin
{
    public static function upsert(int $userId, ?int $moodId, ?int $connectionScore, ?string $gratitudeNote, ?string $supportRequest, bool $isPrivate, string $date): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO emotional_checkins (uuid, user_id, mood_id, connection_score, gratitude_note, support_request, is_private, checkin_date)
             VALUES (:uuid, :user_id, :mood_id, :connection_score, :gratitude_note, :support_request, :is_private, :checkin_date)
             ON DUPLICATE KEY UPDATE
                mood_id = VALUES(mood_id), connection_score = VALUES(connection_score),
                gratitude_note = VALUES(gratitude_note), support_request = VALUES(support_request),
                is_private = VALUES(is_private)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $userId,
            'mood_id' => $moodId,
            'connection_score' => $connectionScore,
            'gratitude_note' => $gratitudeNote,
            'support_request' => $supportRequest,
            'is_private' => $isPrivate ? 1 : 0,
            'checkin_date' => $date,
        ]);
        return self::findForUserOn($userId, $date);
    }

    public static function findForUserOn(int $userId, string $date): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM emotional_checkins WHERE user_id = :user_id AND checkin_date = :checkin_date LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'checkin_date' => $date]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Check-ins for one or more users in a date range, newest first.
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
            'SELECT * FROM emotional_checkins
             WHERE user_id IN (' . $in . ') AND checkin_date BETWEEN :from AND :to
             ORDER BY checkin_date DESC, id DESC'
        );
        $stmt->execute([...$userIds, 'from' => $from, 'to' => $to]);
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * Average connection score (1-10) for a set of users on a given day.
     */
    public static function avgConnectionForUsers(array $userIds, string $date): ?float
    {
        return self::avgConnectionForUsersBetween($userIds, $date, $date);
    }

    /**
     * Average connection score for a set of users within a window.
     */
    public static function avgConnectionForUsersBetween(array $userIds, string $from, string $to): ?float
    {
        if ($userIds === []) {
            return null;
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT AVG(connection_score) FROM emotional_checkins
             WHERE user_id IN (' . $in . ')
               AND checkin_date BETWEEN :from AND :to
               AND connection_score IS NOT NULL'
        );
        $stmt->execute([...$userIds, 'from' => $from, 'to' => $to]);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? null : (float) $value;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'user_id' => (int) $row['user_id'],
            'mood_id' => $row['mood_id'] !== null ? (int) $row['mood_id'] : null,
            'connection_score' => $row['connection_score'] !== null ? (int) $row['connection_score'] : null,
            'gratitude_note' => $row['gratitude_note'],
            'support_request' => $row['support_request'],
            'is_private' => (int) $row['is_private'] === 1,
            'checkin_date' => $row['checkin_date'],
            'created_at' => self::toIso($row['created_at']),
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
