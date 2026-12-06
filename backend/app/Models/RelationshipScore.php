<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Cached relationship pulse scores (aggregation table).
 */
final class RelationshipScore
{
    public const TYPE_DAILY = 'daily';
    public const TYPE_WEEKLY = 'weekly';
    public const TYPE_MONTHLY = 'monthly';

    public static function upsert(int $pairId, string $type, string $date, int $score): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO relationship_scores (pair_id, score, score_date, score_type)
             VALUES (:pair_id, :score, :score_date, :score_type)
             ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = NOW()'
        );
        $stmt->execute(['pair_id' => $pairId, 'score' => $score, 'score_date' => $date, 'score_type' => $type]);
    }

    public static function exists(int $pairId, string $type, string $date): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM relationship_scores
             WHERE pair_id = :pair_id AND score_type = :score_type AND score_date = :score_date LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'score_type' => $type, 'score_date' => $date]);
        return $stmt->fetch() !== false;
    }

    /**
     * Daily scores in a window, oldest first.
     *
     * @return array<int, array{date: string, score: int}>
     */
    public static function history(int $pairId, string $type, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT score_date, score FROM relationship_scores
             WHERE pair_id = :pair_id AND score_type = :score_type AND score_date BETWEEN :from AND :to
             ORDER BY score_date ASC'
        );
        $stmt->execute(['pair_id' => $pairId, 'score_type' => $type, 'from' => $from, 'to' => $to]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ['date' => $row['score_date'], 'score' => (int) $row['score']];
        }
        return $rows;
    }

    public static function average(int $pairId, string $type, string $from, string $to): ?float
    {
        $stmt = Database::connection()->prepare(
            'SELECT AVG(score) FROM relationship_scores
             WHERE pair_id = :pair_id AND score_type = :score_type AND score_date BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'score_type' => $type, 'from' => $from, 'to' => $to]);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? null : (float) $value;
    }
}
