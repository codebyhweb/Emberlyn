<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

/**
 * Moments — the emotional heart of Emberlyn. Belongs to a pair (couple).
 */
final class Moment
{
    public const PRIVACY_COUPLE = 'couple';
    public const PRIVACY_PUBLIC = 'public';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO moments (uuid, pair_id, created_by, title, caption, memory_date, location_name, latitude, longitude, privacy_level, is_milestone, created_at, updated_at)
             VALUES (:uuid, :pair_id, :created_by, :title, :caption, :memory_date, :location_name, :latitude, :longitude, :privacy_level, :is_milestone, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'created_by' => $data['created_by'],
            'title' => $data['title'] ?? '',
            'caption' => $data['caption'] ?? null,
            'memory_date' => $data['memory_date'],
            'location_name' => $data['location_name'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'privacy_level' => $data['privacy_level'] ?? self::PRIVACY_COUPLE,
            'is_milestone' => !empty($data['is_milestone']) ? 1 : 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM moments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM moments WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    /**
     * Partial update using an allow-list of fields.
     */
    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'caption', 'memory_date', 'location_name', 'latitude', 'longitude', 'privacy_level', 'is_milestone'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets === []) {
            return self::findById($id);
        }
        $sql = 'UPDATE moments SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id';
        Database::connection()->prepare($sql)->execute($bind);
        return self::findById($id);
    }

    /**
     * Delete a moment. Media rows, reactions, comments and collection items
     * cascade via foreign keys; stored files must be removed by the caller.
     */
    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM moments WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Paginated timeline query with a (memory_date, id) cursor.
     * Views: timeline | month | year | milestone | on_this_day | collection.
     *
     * @return array{rows: array<int, array<string, mixed>>, has_more: bool}
     */
    public static function listForPair(array $params): array
    {
        $pairId = (int) $params['pair_id'];
        $view = (string) ($params['view'] ?? 'timeline');
        $limit = max(1, min((int) ($params['limit'] ?? 20), 50));

        $where = ['m.pair_id = :pair_id'];
        $bind = ['pair_id' => $pairId];
        $ints = ['pair_id'];

        if (in_array($view, ['month', 'year'], true)) {
            $where[] = 'YEAR(m.memory_date) = :year';
            $bind['year'] = (int) ($params['year'] ?? (int) date('Y'));
            $ints[] = 'year';
        }
        if ($view === 'month') {
            $where[] = 'MONTH(m.memory_date) = :month';
            $bind['month'] = max(1, min((int) ($params['month'] ?? 1), 12));
            $ints[] = 'month';
        }
        if ($view === 'on_this_day') {
            $where[] = 'MONTH(m.memory_date) = :month';
            $where[] = 'DAY(m.memory_date) = :day';
            $where[] = 'YEAR(m.memory_date) < YEAR(CURDATE())';
            $bind['month'] = max(1, min((int) ($params['month'] ?? 1), 12));
            $bind['day'] = max(1, min((int) ($params['day'] ?? 1), 31));
            $ints[] = 'month';
            $ints[] = 'day';
        }
        if ($view === 'milestone') {
            $where[] = 'm.is_milestone = 1';
        }
        if ($view === 'collection') {
            $where[] = 'm.id IN (SELECT moment_id FROM collection_items WHERE collection_id = :collection_id)';
            $bind['collection_id'] = (int) ($params['collection_id'] ?? 0);
            $ints[] = 'collection_id';
        }

        if (!empty($params['before_date']) && isset($params['before_id'])) {
            $where[] = '(m.memory_date < :before_date OR (m.memory_date = :before_date_2 AND m.id < :before_id))';
            $bind['before_date'] = (string) $params['before_date'];
            $bind['before_date_2'] = (string) $params['before_date'];
            $bind['before_id'] = (int) $params['before_id'];
            $ints[] = 'before_id';
        }

        $sql = 'SELECT m.*,
                    (SELECT COUNT(*) FROM moment_reactions r WHERE r.moment_id = m.id) AS reaction_count,
                    (SELECT COUNT(*) FROM moment_comments c WHERE c.moment_id = m.id) AS comment_count
                FROM moments m
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY m.memory_date DESC, m.id DESC
                LIMIT :limit';

        $stmt = Database::connection()->prepare($sql);
        foreach ($bind as $key => $value) {
            $stmt->bindValue(':' . $key, $value, in_array($key, $ints, true) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        return ['rows' => $rows, 'has_more' => $hasMore];
    }

    /**
     * Highlight queries: recent | top_liked | top_commented.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function highlights(int $pairId, string $kind, int $limit = 6): array
    {
        $orderBy = match ($kind) {
            'top_liked' => 'reaction_count DESC, m.memory_date DESC, m.id DESC',
            'top_commented' => 'comment_count DESC, m.memory_date DESC, m.id DESC',
            default => 'm.memory_date DESC, m.id DESC',
        };
        $limit = max(1, min($limit, 20));

        $stmt = Database::connection()->prepare(
            'SELECT m.*,
                (SELECT COUNT(*) FROM moment_reactions r WHERE r.moment_id = m.id) AS reaction_count,
                (SELECT COUNT(*) FROM moment_comments c WHERE c.moment_id = m.id) AS comment_count
             FROM moments m
             WHERE m.pair_id = :pair_id
             ORDER BY ' . $orderBy . '
             LIMIT :limit'
        );
        $stmt->bindValue('pair_id', $pairId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Moments created by the pair on a single day (relationship analytics).
     */
    public static function countForPairOnDate(int $pairId, string $date): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM moments WHERE pair_id = :pair_id AND memory_date = :date'
        );
        $stmt->execute(['pair_id' => $pairId, 'date' => $date]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Moments created by the pair within a date window.
     */
    public static function countForPairBetween(int $pairId, string $from, string $to): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM moments WHERE pair_id = :pair_id AND memory_date BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Distinct days with a memory created (memory streak).
     *
     * @return array<int, string>
     */
    public static function distinctDatesForPair(int $pairId, int $days): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT memory_date FROM moments
             WHERE pair_id = :pair_id AND memory_date >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
             ORDER BY memory_date DESC'
        );
        $stmt->bindValue('pair_id', $pairId, PDO::PARAM_INT);
        $stmt->bindValue('days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Public-facing shape with normalized timestamps.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrateFields(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'created_by' => (int) $row['created_by'],
            'title' => $row['title'],
            'caption' => $row['caption'],
            'memory_date' => $row['memory_date'],
            'location_name' => $row['location_name'],
            'latitude' => $row['latitude'] !== null ? (float) $row['latitude'] : null,
            'longitude' => $row['longitude'] !== null ? (float) $row['longitude'] : null,
            'privacy_level' => $row['privacy_level'],
            'is_milestone' => (int) $row['is_milestone'] === 1,
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
        ];
    }

    private static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s.u', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
