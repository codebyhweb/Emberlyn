<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — User-scheduled reminders (checkin, memory, bill, anniversary, custom).
 */
final class ScheduledReminder
{
    public const TYPES = ['checkin', 'memory', 'task', 'bill', 'anniversary', 'custom'];

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO scheduled_reminders (uuid, couple_id, created_by, reminder_type, title, message, scheduled_at, recurrence, is_active)
             VALUES (:uuid, :couple_id, :created_by, :reminder_type, :title, :message, :scheduled_at, :recurrence, :is_active)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'couple_id' => $data['couple_id'],
            'created_by' => $data['created_by'],
            'reminder_type' => $data['reminder_type'],
            'title' => $data['title'],
            'message' => $data['message'] ?? null,
            'scheduled_at' => $data['scheduled_at'],
            'recurrence' => $data['recurrence'] ?? null,
            'is_active' => !empty($data['is_active']) ? 1 : 1,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM scheduled_reminders WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToCouple(int $id, int $coupleId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM scheduled_reminders WHERE id = :id AND couple_id = :couple_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'couple_id' => $coupleId]);
        return $stmt->fetch() !== false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForCouple(int $coupleId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM scheduled_reminders WHERE couple_id = :couple_id ORDER BY scheduled_at ASC'
        );
        $stmt->execute(['couple_id' => $coupleId]);
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function deactivate(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE scheduled_reminders SET is_active = 0, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id]);
    }

    /**
     * Active reminders due within the next window (worker polling).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function dueBetween(string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM scheduled_reminders WHERE is_active = 1 AND scheduled_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        return $stmt->fetchAll();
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
            'couple_id' => (int) $row['couple_id'],
            'created_by' => (int) $row['created_by'],
            'reminder_type' => $row['reminder_type'],
            'title' => $row['title'],
            'message' => $row['message'],
            'scheduled_at' => Goal::toIso($row['scheduled_at']),
            'recurrence' => $row['recurrence'],
            'is_active' => (int) $row['is_active'] === 1,
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
