<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Event-driven notification rules (condition_json → action).
 */
final class NotificationRule
{
    /**
     * Enabled rules for an event type, highest priority first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forEvent(string $eventType): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM notification_rules WHERE event_type = :event_type AND enabled = 1 ORDER BY priority DESC'
        );
        $stmt->execute(['event_type' => $eventType]);
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $condition = json_decode((string) ($row['condition_json'] ?? 'null'), true);
        return [
            'id' => (int) $row['id'],
            'event_type' => $row['event_type'],
            'condition' => is_array($condition) ? $condition : [],
            'action_type' => $row['action_type'],
            'template_id' => $row['template_id'],
            'category' => $row['category'],
            'channel' => $row['channel'],
            'priority' => (int) $row['priority'],
            'enabled' => (int) $row['enabled'] === 1,
        ];
    }
}
