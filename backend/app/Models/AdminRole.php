<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin roles (RBAC).
 */
final class AdminRole
{
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_roles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByName(string $name): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_roles WHERE role_name = :name LIMIT 1');
        $stmt->execute(['name' => $name]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function all(): array
    {
        $stmt = Database::connection()->query(
            'SELECT r.*, (SELECT COUNT(*) FROM admin_user_roles ur WHERE ur.role_id = r.id) AS member_count
             FROM admin_roles r ORDER BY r.is_system DESC, r.id ASC'
        );
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'uuid' => $r['uuid'],
                'role_name' => $r['role_name'],
                'description' => $r['description'],
                'is_system' => (int) $r['is_system'] === 1,
                'member_count' => (int) $r['member_count'],
            ];
        }, $rows);
    }

    public static function create(string $name, ?string $description = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO admin_roles (uuid, role_name, description) VALUES (:uuid, :name, :description)'
        );
        $stmt->execute(['uuid' => uuid(), 'name' => $name, 'description' => $description]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function update(int $id, array $fields): void
    {
        $sets = [];
        $bind = ['id' => $id];
        foreach (['role_name', 'description'] as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets === []) {
            return;
        }
        Database::connection()->prepare(
            'UPDATE admin_roles SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
        )->execute($bind);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM admin_roles WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Permission ids granted to a role.
     *
     * @return array<int, int>
     */
    public static function permissionIdsFor(int $roleId): array
    {
        $stmt = Database::connection()->prepare('SELECT permission_id FROM admin_role_permissions WHERE role_id = :role_id');
        $stmt->execute(['role_id' => $roleId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'permission_id'));
    }

    public static function assignPermissions(int $roleId, array $permissionIds): void
    {
        $db = Database::connection();
        $db->prepare('DELETE FROM admin_role_permissions WHERE role_id = :role_id')->execute(['role_id' => $roleId]);
        $stmt = $db->prepare('INSERT IGNORE INTO admin_role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)');
        foreach (array_unique(array_map('intval', $permissionIds)) as $permissionId) {
            $stmt->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }
}
