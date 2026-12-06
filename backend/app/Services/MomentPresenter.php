<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\Moment;
use Emberlyn\Models\MomentCollection;
use Emberlyn\Models\MomentComment;
use Emberlyn\Models\MomentMedia;
use Emberlyn\Models\MomentReaction;

/**
 * Turns raw moment rows into API payloads, batch-loading media, reactions,
 * comment counts and collection membership with a handful of queries.
 */
final class MomentPresenter
{
    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function many(array $rows, int $userId): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map('intval', array_column($rows, 'id'));
        $media = MomentMedia::forMoments($ids);
        $reactions = MomentReaction::forMoments($ids);
        $comments = MomentComment::countForMoments($ids);
        $collections = MomentCollection::momentCollectionLinks($ids);

        $result = [];
        foreach ($rows as $row) {
            $momentId = (int) $row['id'];
            $result[] = self::one(
                $row,
                $userId,
                $media[$momentId] ?? [],
                $reactions[$momentId] ?? ['list' => [], 'count' => 0],
                isset($row['comment_count']) ? (int) $row['comment_count'] : ($comments[$momentId] ?? 0),
                $collections[$momentId] ?? []
            );
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $media
     * @param array{list: array<int, array<string, mixed>>, count: int} $reactionData
     * @param array<int, array{id: int, title: string}> $collections
     * @return array<string, mixed>
     */
    public static function one(
        array $row,
        int $userId,
        array $media = [],
        array $reactionData = ['list' => [], 'count' => 0],
        int $commentCount = 0,
        array $collections = []
    ): array {
        $myReaction = null;
        foreach ($reactionData['list'] ?? [] as $reaction) {
            if ((int) $reaction['user_id'] === $userId) {
                $myReaction = $reaction['reaction_type'];
                break;
            }
        }
        return array_merge(Moment::hydrateFields($row), [
            'media' => $media,
            'reaction_count' => (int) ($reactionData['count'] ?? 0),
            'my_reaction' => $myReaction,
            'comment_count' => $commentCount,
            'collections' => $collections,
        ]);
    }
}
