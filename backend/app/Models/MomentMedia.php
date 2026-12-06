<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class MomentMedia
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO moment_media (moment_id, media_type, media_url, thumbnail_url, file_size, duration_ms, width, height, sort_order)
             VALUES (:moment_id, :media_type, :media_url, :thumbnail_url, :file_size, :duration_ms, :width, :height, :sort_order)'
        );
        $stmt->execute([
            'moment_id' => $data['moment_id'],
            'media_type' => $data['media_type'],
            'media_url' => $data['media_url'],
            'thumbnail_url' => $data['thumbnail_url'] ?? null,
            'file_size' => $data['file_size'] ?? null,
            'duration_ms' => $data['duration_ms'] ?? null,
            'width' => $data['width'] ?? null,
            'height' => $data['height'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);
        return self::hydrate(self::findById((int) $db->lastInsertId()));
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM moment_media WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Media grouped by moment_id.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function forMoments(array $momentIds): array
    {
        if ($momentIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($momentIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM moment_media WHERE moment_id IN (' . $in . ') ORDER BY moment_id, sort_order, id'
        );
        $stmt->execute($momentIds);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['moment_id']][] = self::hydrate($row);
        }
        return $grouped;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM moment_media WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'moment_id' => (int) $row['moment_id'],
            'media_type' => $row['media_type'],
            'media_url' => $row['media_url'],
            'thumbnail_url' => $row['thumbnail_url'],
            'file_size' => $row['file_size'] !== null ? (int) $row['file_size'] : null,
            'duration_ms' => $row['duration_ms'] !== null ? (int) $row['duration_ms'] : null,
            'width' => $row['width'] !== null ? (int) $row['width'] : null,
            'height' => $row['height'] !== null ? (int) $row['height'] : null,
            'sort_order' => (int) $row['sort_order'],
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
