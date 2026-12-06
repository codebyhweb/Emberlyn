<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Per-user notification preferences (category + channel mute).
 */
final class NotificationPreference
{
    public static function isEnabled(int $userId, string $category, string $channel): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT enabled FROM notification_preferences
             WHERE user_id = :user_id AND category = :category AND channel = :channel LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'category' => $category, 'channel' => $channel]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            return true; // default: enabled
        }
        return (int) $value === 1;
    }

    public static function set(int $userId, int $coupleId, string $category, string $channel, bool $enabled): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO notification_preferences (uuid, user_id, couple_id, category, channel, enabled)
             VALUES (:uuid, :user_id, :couple_id, :category, :channel, :enabled)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = NOW()'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'category' => $category,
            'channel' => $channel,
            'enabled' => $enabled ? 1 : 0,
        ]);
    }

    /**
     * Full preference map for a user: [category][channel] => bool.
     *
     * @return array<string, array<string, bool>>
     */
    public static function allForUser(int $userId): array
    {
        $rows = Database::connection()->prepare(
            'SELECT category, channel, enabled FROM notification_preferences WHERE user_id = :user_id'
        );
        $rows->execute(['user_id' => $userId]);
        $map = [];
        foreach ($rows->fetchAll() as $row) {
            $map[$row['category']][$row['channel']] = (int) $row['enabled'] === 1;
        }
        return $map;
    }
}
