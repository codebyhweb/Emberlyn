<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class Habit
{
    public const FREQ_DAILY = 'daily';
    public const FREQ_WEEKLY = 'weekly';
    public const FREQ_WEEKDAYS = 'weekdays';
    public const FREQ_WEEKENDS = 'weekends';
    public const FREQ_MONTHLY = 'monthly';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO habits (uuid, pair_id, title, description, frequency, icon, color, created_by, active, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :description, :frequency, :icon, :color, :created_by, :active, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'frequency' => $data['frequency'] ?? self::FREQ_DAILY,
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'created_by' => $data['created_by'],
            'active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM habits WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM habits WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(int $pairId, bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM habits WHERE pair_id = :pair_id';
        if ($onlyActive) {
            $sql .= ' AND active = 1';
        }
        $sql .= ' ORDER BY created_at ASC';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(['pair_id' => $pairId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $stats
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, array $stats = []): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'frequency' => $row['frequency'],
            'icon' => $row['icon'],
            'color' => $row['color'],
            'created_by' => (int) $row['created_by'],
            'active' => (int) $row['active'] === 1,
            'created_at' => Goal::toIso($row['created_at']),
            'updated_at' => Goal::toIso($row['updated_at']),
            'stats' => $stats,
        ];
    }
}
