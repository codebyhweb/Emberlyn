<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 9 — Push device tokens (FCM-ready).
 */
final class DeviceToken
{
    public static function register(int $userId, string $token, string $platform): void
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO device_tokens (uuid, user_id, device_token, platform, is_active, last_used_at)
             VALUES (:uuid, :user_id, :device_token, :platform, 1, NOW())
             ON DUPLICATE KEY UPDATE is_active = 1, last_used_at = NOW(), platform = VALUES(platform)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $userId,
            'device_token' => $token,
            'platform' => $platform === 'ios' ? 'ios' : 'android',
        ]);
    }

    public static function deactivate(int $userId, string $token): void
    {
        Database::connection()->prepare(
            'UPDATE device_tokens SET is_active = 0 WHERE user_id = :user_id AND device_token = :token'
        )->execute(['user_id' => $userId, 'token' => $token]);
    }

    /**
     * Active tokens for a user.
     *
     * @return array<int, string>
     */
    public static function activeForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT device_token FROM device_tokens WHERE user_id = :user_id AND is_active = 1'
        );
        $stmt->execute(['user_id' => $userId]);
        return array_map(static fn (array $r) => (string) $r['device_token'], $stmt->fetchAll());
    }
}
