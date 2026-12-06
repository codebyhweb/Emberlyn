<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class TaskAttachment
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO task_attachments (uuid, task_id, file_url, file_name, file_size, media_type)
             VALUES (:uuid, :task_id, :file_url, :file_name, :file_size, :media_type)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'task_id' => $data['task_id'],
            'file_url' => $data['file_url'],
            'file_name' => $data['file_name'] ?? null,
            'file_size' => $data['file_size'] ?? null,
            'media_type' => $data['media_type'] ?? null,
        ]);
        return self::hydrate(self::findById((int) $db->lastInsertId()));
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM task_attachments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Attachments grouped by task_id.
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function forTasks(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($taskIds), '?'));
        $stmt = Database::connection()->prepare(
            'SELECT * FROM task_attachments WHERE task_id IN (' . $in . ') ORDER BY task_id, id'
        );
        $stmt->execute($taskIds);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int) $row['task_id']][] = self::hydrate($row);
        }
        return $grouped;
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM task_attachments WHERE id = :id');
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
            'uuid' => $row['uuid'],
            'task_id' => (int) $row['task_id'],
            'file_url' => $row['file_url'],
            'file_name' => $row['file_name'],
            'file_size' => $row['file_size'] !== null ? (int) $row['file_size'] : null,
            'media_type' => $row['media_type'],
            'created_at' => Task::toIso($row['created_at']),
        ];
    }
}
