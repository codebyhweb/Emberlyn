<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class RelationshipInsight
{
    public const TYPE_POSITIVE = 'positive';
    public const TYPE_ENGAGEMENT = 'engagement';
    public const TYPE_COMMUNICATION = 'communication';
    public const TYPE_SUPPORT = 'support';
    public const TYPE_WARNING = 'warning';
    public const TYPE_TREND = 'trend';

    public static function existsForDate(int $pairId, string $date): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM relationship_insights WHERE pair_id = :pair_id AND insight_date = :insight_date LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'insight_date' => $date]);
        return $stmt->fetch() !== false;
    }

    /**
     * Replace a day's generated insight set (idempotent daily refresh).
     *
     * @param array<int, array{type: string, title: string, description: ?string}> $insights
     */
    public static function replaceForDate(int $pairId, string $date, array $insights): void
    {
        $db = Database::connection();
        $delete = $db->prepare('DELETE FROM relationship_insights WHERE pair_id = :pair_id AND insight_date = :insight_date');
        $delete->execute(['pair_id' => $pairId, 'insight_date' => $date]);

        $insert = $db->prepare(
            'INSERT INTO relationship_insights (pair_id, insight_type, insight_title, insight_description, insight_date, generated_at)
             VALUES (:pair_id, :insight_type, :insight_title, :insight_description, :insight_date, :generated_at)'
        );
        foreach ($insights as $insight) {
            $insert->execute([
                'pair_id' => $pairId,
                'insight_type' => $insight['type'],
                'insight_title' => $insight['title'],
                'insight_description' => $insight['description'] ?? null,
                'insight_date' => $date,
                'generated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function latest(int $pairId, int $limit = 10): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM relationship_insights
             WHERE pair_id = :pair_id
             ORDER BY generated_at DESC, id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('pair_id', $pairId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([self::class, 'hydrate'], $stmt->fetchAll());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function history(int $pairId, int $limit = 50): array
    {
        return self::latest($pairId, $limit);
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
            'insight_type' => $row['insight_type'],
            'insight_title' => $row['insight_title'],
            'insight_description' => $row['insight_description'],
            'insight_date' => $row['insight_date'],
            'generated_at' => self::toIso($row['generated_at']),
            'seen' => (int) $row['seen'] === 1,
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
