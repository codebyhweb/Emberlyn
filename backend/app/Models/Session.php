<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * JWT session tracking. Enables per-token revocation (logout) without
 * waiting for natural expiry.
 */
final class Session
{
    public static function create(array $data): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO sessions (user_id, jti, token_hash, device_info, ip_address, expires_at)
             VALUES (:user_id, :jti, :token_hash, :device_info, :ip_address, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $data['user_id'],
            'jti' => $data['jti'],
            'token_hash' => hash('sha256', $data['token']),
            'device_info' => $data['device_info'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'expires_at' => date('Y-m-d H:i:s', $data['expires_at']),
        ]);
    }

    public static function findByJti(string $jti): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM sessions WHERE jti = :jti LIMIT 1');
        $stmt->execute(['jti' => $jti]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function revokeByJti(string $jti): void
    {
        $stmt = Database::connection()->prepare('UPDATE sessions SET revoked = 1 WHERE jti = :jti');
        $stmt->execute(['jti' => $jti]);
    }

    /**
     * Phase 12 — force-logout: revoke every active session for a user.
     */
    public static function revokeAllForUser(int $userId): void
    {
        $stmt = Database::connection()->prepare('UPDATE sessions SET revoked = 1 WHERE user_id = :user_id AND revoked = 0');
        $stmt->execute(['user_id' => $userId]);
    }

    /**
     * Phase 12 — count active sessions for a user (profile device count).
     */
    public static function countActiveForUser(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM sessions WHERE user_id = :user_id AND revoked = 0 AND expires_at > NOW()'
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
