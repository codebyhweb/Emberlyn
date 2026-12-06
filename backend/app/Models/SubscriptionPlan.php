<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 10 — Subscription plans.
 */
final class SubscriptionPlan
{
    public static function all(bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        $stmt = Database::connection()->query(
            'SELECT * FROM subscription_plans ' . $where . ' ORDER BY sort_order ASC'
        );
        $rows = $stmt->fetchAll();
        return array_map(static fn (array $r) => self::hydrate($r), $rows);
    }

    public static function findByCode(string $code): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM subscription_plans WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM subscription_plans WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    /* ------------------------------------------------------------------ */
    /* Phase 14 — plan management (admin)                                  */
    /* ------------------------------------------------------------------ */

    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO subscription_plans (uuid, name, code, monthly_price, yearly_price, features_json, is_active, sort_order)
             VALUES (:uuid, :name, :code, :monthly, :yearly, :features, :active, :sort)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $data['name'],
            'code' => $data['code'],
            'monthly' => (float) ($data['monthly_price'] ?? 0),
            'yearly' => (float) ($data['yearly_price'] ?? 0),
            'features' => json_encode($data['features'] ?? []),
            'active' => !empty($data['is_active']) ? 1 : 0,
            'sort' => (int) ($data['sort_order'] ?? 0),
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function update(int $id, array $data): void
    {
        $db = Database::connection();
        $fields = [];
        $bind = ['id' => $id];
        foreach (['name', 'code'] as $col) {
            if (isset($data[$col])) {
                $fields[] = $col . ' = :' . $col;
                $bind[$col] = $data[$col];
            }
        }
        if (isset($data['monthly_price'])) {
            $fields[] = 'monthly_price = :monthly';
            $bind['monthly'] = (float) $data['monthly_price'];
        }
        if (isset($data['yearly_price'])) {
            $fields[] = 'yearly_price = :yearly';
            $bind['yearly'] = (float) $data['yearly_price'];
        }
        if (isset($data['features'])) {
            $fields[] = 'features_json = :features';
            $bind['features'] = json_encode($data['features']);
        }
        if (isset($data['is_active'])) {
            $fields[] = 'is_active = :active';
            $bind['active'] = !empty($data['is_active']) ? 1 : 0;
        }
        if (isset($data['sort_order'])) {
            $fields[] = 'sort_order = :sort';
            $bind['sort'] = (int) $data['sort_order'];
        }
        if ($fields !== []) {
            $db->prepare('UPDATE subscription_plans SET ' . implode(', ', $fields) . ' WHERE id = :id')
                ->execute($bind);
        }
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::connection()->prepare('UPDATE subscription_plans SET is_active = :active WHERE id = :id')
            ->execute(['id' => $id, 'active' => $active ? 1 : 0]);
    }

    public static function delete(int $id): void
    {
        Database::connection()->prepare('DELETE FROM subscription_plans WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $features = json_decode((string) $row['features_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'name' => $row['name'],
            'code' => $row['code'],
            'monthly_price' => (float) $row['monthly_price'],
            'yearly_price' => (float) $row['yearly_price'],
            'features' => is_array($features) ? $features : [],
            'is_active' => (int) $row['is_active'] === 1,
            'sort_order' => (int) $row['sort_order'],
        ];
    }
}
