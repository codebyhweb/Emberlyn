<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class MomentReaction
{
    /**
     * Upsert a reaction (one per user per moment).
     */
    public static function react(int $momentId, int $userId, string $reactionType): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO moment_reactions (moment_id, user_id, reaction_type)
             VALUES (:moment_id, :user_id, :reaction_type)
             ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type), updated_at = NOW()'
        );
        $stmt->execute(['moment_id' => $momentId, 'user_id' => $userId, 'reaction_type' => $reactionType]);
    }

    public static function remove(int $momentId, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM moment_reactions WHERE moment_id = :moment_id AND user_id = :user_id'
        );
        $stmt->execute(['moment_id' => $momentId, 'user_id' => $userId]);
    }

    /**
     * Per-moment reaction summaries keyed by moment_id.
     *
     * @return array<int, array{list: array<int, array<string, mixed>>, count: int}>
     */
    public static function forMoments(array $momentIds): array
    {
        if ($momentIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($momentIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT moment_id, user_id, reaction_type FROM moment_reactions WHERE moment_id IN (' . $in . ')'
        );
        $stmt->execute($momentIds);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $momentId = (int) $row['moment_id'];
            $grouped[$momentId]['list'][] = [
                'user_id' => (int) $row['user_id'],
                'reaction_type' => $row['reaction_type'],
            ];
            $grouped[$momentId]['count'] = ($grouped[$momentId]['count'] ?? 0) + 1;
        }
        return $grouped;
    }

    /**
     * Reaction list for a single moment with user names + the caller's own reaction.
     *
     * @return array{list: array<int, array<string, mixed>>, count: int, my: string|null}
     */
    public static function forMoment(int $momentId, int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.user_id, r.reaction_type, u.name AS user_name
             FROM moment_reactions r
             JOIN users u ON u.id = r.user_id
             WHERE r.moment_id = :moment_id
             ORDER BY r.created_at ASC'
        );
        $stmt->execute(['moment_id' => $momentId]);
        $rows = $stmt->fetchAll();
        $my = null;
        foreach ($rows as $row) {
            if ((int) $row['user_id'] === $userId) {
                $my = $row['reaction_type'];
                break;
            }
        }
        return ['list' => $rows, 'count' => count($rows), 'my' => $my];
    }
}
