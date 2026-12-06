<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 11 — Admin permissions catalog.
 */
final class AdminPermission
{
    public static function findByKey(string $key): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM admin_permissions WHERE permission_key = :key LIMIT 1');
        $stmt->execute(['key' => $key]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function all(): array
    {
        $stmt = Database::connection()->query(
            'SELECT * FROM admin_permissions ORDER BY group_name ASC, permission_key ASC'
        );
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'uuid' => $row['uuid'],
                'permission_key' => $row['permission_key'],
                'description' => $row['description'],
                'group_name' => $row['group_name'],
            ];
        }
        return $out;
    }

    /**
     * Permissions grouped by group_name (for the UI).
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function grouped(): array
    {
        $grouped = [];
        foreach (self::all() as $permission) {
            $grouped[$permission['group_name']][] = $permission;
        }
        return $grouped;
    }
}
