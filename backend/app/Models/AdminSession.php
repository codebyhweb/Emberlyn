<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin sessions (JWT-issued, fingerprint-tracked, revocable).
 */
final class AdminSession
{
    public static function create(int $adminId, string $tokenHash, ?string $ip, ?string $userAgent, ?string $device, int $ttlSeconds): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO admin_sessions (uuid, admin_id, jwt_token_hash, ip_address, user_agent, device, expires_at)
             VALUES (:uuid, :admin_id, :jwt_token_hash, :ip_address, :user_agent, :device, :expires_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'admin_id' => $adminId,
            'jwt_token_hash' => $tokenHash,
            'ip_address' => $ip,
            'user_agent' => mb_substr((string) $userAgent, 0, 255),
            'device' => mb_substr((string) $device, 0, 120),
            'expires_at' => date('Y-m-d H:i:s', time() + $ttlSeconds),
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_sessions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByTokenHash(string $hash): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_sessions WHERE jwt_token_hash = :hash LIMIT 1');
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function revoke(int $id): void
    {
        Database::connection()->prepare('UPDATE admin_sessions SET revoked = 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public static function touch(int $id): void
    {
        Database::connection()->prepare('UPDATE admin_sessions SET last_activity = NOW() WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForAdmin(int $adminId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM admin_sessions WHERE admin_id = :admin_id ORDER BY last_activity DESC LIMIT 100'
        );
        $stmt->execute(['admin_id' => $adminId]);
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listAll(int $limit = 200): array
    {
        $limit = max(1, min($limit, 1000));
        $stmt = Database::connection()->prepare(
            'SELECT s.*, a.email FROM admin_sessions s JOIN admin_users a ON a.id = s.admin_id ORDER BY s.last_activity DESC LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function countActive(): int
    {
        $stmt = Database::connection()->query(
            'SELECT COUNT(*) FROM admin_sessions WHERE revoked = 0 AND expires_at > NOW()'
        );
        return (int) $stmt->fetchColumn();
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
            'admin_id' => (int) $row['admin_id'],
            'email' => $row['email'] ?? null,
            'ip_address' => $row['ip_address'],
            'user_agent' => $row['user_agent'],
            'device' => $row['device'],
            'last_activity' => Goal::toIso($row['last_activity']),
            'expires_at' => Goal::toIso($row['expires_at']),
            'revoked' => (int) $row['revoked'] === 1,
            'created_at' => Goal::toIso($row['created_at']),
        ];
    }
}
