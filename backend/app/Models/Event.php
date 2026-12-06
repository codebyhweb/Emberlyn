<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class Event
{
    public const TYPE_DATE_NIGHT = 'date_night';
    public const TYPE_ANNIVERSARY = 'anniversary';
    public const TYPE_BIRTHDAY = 'birthday';
    public const TYPE_MEETING = 'meeting';
    public const TYPE_TRAVEL = 'travel';
    public const TYPE_PERSONAL = 'personal';
    public const TYPE_CUSTOM = 'custom';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO events (uuid, pair_id, title, description, event_type, start_datetime, end_datetime, all_day, location, recurrence_rule, created_by, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :description, :event_type, :start_datetime, :end_datetime, :all_day, :location, :recurrence_rule, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'event_type' => $data['event_type'] ?? self::TYPE_CUSTOM,
            'start_datetime' => $data['start_datetime'],
            'end_datetime' => $data['end_datetime'] ?? null,
            'all_day' => !empty($data['all_day']) ? 1 : 0,
            'location' => $data['location'] ?? null,
            'recurrence_rule' => $data['recurrence_rule'] ?? null,
            'created_by' => $data['created_by'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM events WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM events WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'event_type', 'start_datetime', 'end_datetime', 'all_day', 'location', 'recurrence_rule'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets !== []) {
            Database::connection()->prepare(
                'UPDATE events SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        return self::findById($id);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM events WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Base events overlapping a window. Recurring events are included by their
     * base row (with start <= to) and expanded by the controller.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPairInRange(int $pairId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM events
             WHERE pair_id = :pair_id
               AND (
                 (recurrence_rule IS NULL AND start_datetime <= :to AND (end_datetime IS NULL OR end_datetime >= :from))
                 OR
                 (recurrence_rule IS NOT NULL AND start_datetime <= :to AND start_datetime >= DATE_SUB(:from, INTERVAL 2 YEAR))
               )
             ORDER BY start_datetime ASC'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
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
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'event_type' => $row['event_type'],
            'start_datetime' => self::toIso($row['start_datetime']),
            'end_datetime' => $row['end_datetime'] !== null ? self::toIso($row['end_datetime']) : null,
            'all_day' => (int) $row['all_day'] === 1,
            'location' => $row['location'],
            'recurrence_rule' => $row['recurrence_rule'],
            'created_by' => (int) $row['created_by'],
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
        ];
    }

    public static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
