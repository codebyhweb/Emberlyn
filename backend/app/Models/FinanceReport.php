<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Cached generated finance reports (upsert per pair/type/period).
 */
final class FinanceReport
{
    public static function upsert(int $pairId, string $type, string $period, array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO finance_reports (uuid, pair_id, report_type, report_period, data, generated_at)
             VALUES (:uuid, :pair_id, :report_type, :report_period, :data, :generated_at)
             ON DUPLICATE KEY UPDATE data = VALUES(data), generated_at = VALUES(generated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $pairId,
            'report_type' => $type,
            'report_period' => $period,
            'data' => json_encode($data, JSON_UNESCAPED_SLASHES),
            'generated_at' => date('Y-m-d H:i:s'),
        ]);
        return self::get($pairId, $type, $period);
    }

    public static function get(int $pairId, string $type, string $period): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM finance_reports
             WHERE pair_id = :pair_id AND report_type = :report_type AND report_period = :report_period LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'report_type' => $type, 'report_period' => $period]);
        $row = $stmt->fetch();
        if ($row === false) {
            return ['pair_id' => $pairId, 'report_type' => $type, 'report_period' => $period, 'data' => []];
        }
        return [
            'pair_id' => (int) $row['pair_id'],
            'report_type' => $row['report_type'],
            'report_period' => $row['report_period'],
            'data' => $row['data'] !== null ? json_decode($row['data'], true) : [],
            'generated_at' => Expense::toIso($row['generated_at']),
        ];
    }
}
