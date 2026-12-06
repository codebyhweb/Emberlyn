<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 13 — Analytics cohort definition.
 */
final class AnalyticsCohort
{
    public static function create(string $name, string $date, string $type, ?array $metadata = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO analytics_cohorts (uuid, cohort_name, cohort_date, cohort_type, metadata_json)
             VALUES (:uuid, :name, :date, :type, :metadata)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $name,
            'date' => $date,
            'type' => in_array($type, ['registration', 'plan', 'custom'], true) ? $type : 'registration',
            'metadata' => $metadata !== null ? json_encode($metadata) : null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM analytics_cohorts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function findByUnique(string $name, string $date): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM analytics_cohorts WHERE cohort_name = :name AND cohort_date = :date LIMIT 1'
        );
        $stmt->execute(['name' => $name, 'date' => $date]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(?string $type = null, int $limit = 200): array
    {
        $limit = max(1, min($limit, 500));
        $sql = 'SELECT * FROM analytics_cohorts';
        $bind = [];
        if ($type !== null && $type !== '') {
            $sql .= ' WHERE cohort_type = :type';
            $bind['type'] = $type;
        }
        $sql .= ' ORDER BY cohort_date DESC, id DESC LIMIT :limit';
        $stmt = Database::connection()->prepare($sql);
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll());
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $meta = json_decode((string) $row['metadata_json'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'cohort_name' => $row['cohort_name'],
            'cohort_date' => $row['cohort_date'],
            'cohort_type' => $row['cohort_type'],
            'metadata' => is_array($meta) ? $meta : null,
            'created_at' => $row['created_at'],
        ];
    }
}
