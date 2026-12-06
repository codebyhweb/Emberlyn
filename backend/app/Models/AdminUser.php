<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin platform user (separate identity from mobile users).
 */
final class AdminUser
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_DISABLED = 'disabled';

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO admin_users (uuid, first_name, last_name, email, password_hash)
             VALUES (:uuid, :first_name, :last_name, :email, :password_hash)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? '',
            'email' => strtolower(trim($data['email'])),
            'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => (int) config('security.bcrypt_cost', 12)]),
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function updatePassword(int $id, string $password): void
    {
        Database::connection()->prepare('UPDATE admin_users SET password_hash = :hash, updated_at = NOW() WHERE id = :id')
            ->execute(['hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => (int) config('security.bcrypt_cost', 12)]), 'id' => $id]);
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::connection()->prepare('UPDATE admin_users SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'status' => $status]);
    }

    public static function incrementFailedLogins(int $id, int $maxAttempts, int $lockoutMinutes): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE admin_users
             SET failed_login_attempts = failed_login_attempts + 1,
                 locked_until = CASE WHEN failed_login_attempts + 1 >= :max THEN DATE_ADD(NOW(), INTERVAL :mins MINUTE) ELSE locked_until END,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id, 'max' => $maxAttempts, 'mins' => $lockoutMinutes]);
    }

    public static function resetFailedLogins(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE admin_users SET failed_login_attempts = 0, locked_until = NULL, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id]);
    }

    public static function isLocked(array $user): bool
    {
        return $user['locked_until'] !== null && strtotime((string) $user['locked_until']) > time();
    }

    public static function recordLogin(int $id): void
    {
        Database::connection()->prepare(
            'UPDATE admin_users SET last_login_at = NOW(), failed_login_attempts = 0, locked_until = NULL, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $id]);
    }

    /**
     * Admins with their role names.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listWithRoles(string $search = '', int $limit = 100): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($search !== '') {
            $where[] = '(a.email LIKE :q OR a.first_name LIKE :q2 OR a.last_name LIKE :q3)';
            $bind['q'] = '%' . $search . '%';
            $bind['q2'] = '%' . $search . '%';
            $bind['q3'] = '%' . $search . '%';
        }
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT a.*, GROUP_CONCAT(r.role_name ORDER BY r.id SEPARATOR ",") AS roles
             FROM admin_users a
             LEFT JOIN admin_user_roles ur ON ur.admin_id = a.id
             LEFT JOIN admin_roles r ON r.id = ur.role_id
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY a.id
             ORDER BY a.id ASC
             LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            $roles = $r['roles'] !== null ? explode(',', (string) $r['roles']) : [];
            return [
                'id' => (int) $r['id'],
                'uuid' => $r['uuid'],
                'first_name' => $r['first_name'],
                'last_name' => $r['last_name'],
                'email' => $r['email'],
                'status' => $r['status'],
                'mfa_enabled' => (int) $r['mfa_enabled'] === 1,
                'roles' => $roles,
                'last_login_at' => $r['last_login_at'] !== null ? Goal::toIso($r['last_login_at']) : null,
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }

    public static function assignRole(int $adminId, int $roleId): void
    {
        $db = Database::connection();
        $stmt = $db->prepare('INSERT IGNORE INTO admin_user_roles (admin_id, role_id) VALUES (:admin_id, :role_id)');
        $stmt->execute(['admin_id' => $adminId, 'role_id' => $roleId]);
    }

    public static function removeRole(int $adminId, int $roleId): void
    {
        Database::connection()->prepare('DELETE FROM admin_user_roles WHERE admin_id = :admin_id AND role_id = :role_id')
            ->execute(['admin_id' => $adminId, 'role_id' => $roleId]);
    }

    /**
     * @return array<int, string>
     */
    public static function roleNamesFor(int $adminId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.role_name FROM admin_roles r
             JOIN admin_user_roles ur ON ur.role_id = r.id
             WHERE ur.admin_id = :admin_id ORDER BY r.id'
        );
        $stmt->execute(['admin_id' => $adminId]);
        return array_map(static fn (array $r) => (string) $r['role_name'], $stmt->fetchAll());
    }
}
