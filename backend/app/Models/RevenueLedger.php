<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 14 — Revenue ledger (signed accounting entries).
 */
final class RevenueLedger
{
    public static function record(string $entryType, float $amount, string $currency, ?string $refType = null, ?int $refId = null, ?string $description = null): void
    {
        Database::connection()->prepare(
            'INSERT INTO revenue_ledger (uuid, entry_type, amount, currency, reference_type, reference_id, description)
             VALUES (:uuid, :entry_type, :amount, :currency, :ref_type, :ref_id, :description)'
        )->execute([
            'uuid' => uuid(),
            'entry_type' => $entryType,
            'amount' => $amount,
            'currency' => $currency,
            'ref_type' => $refType,
            'ref_id' => $refId,
            'description' => $description,
        ]);
    }

    /**
     * Net revenue between two timestamps (payments − refunds − adjustments).
     */
    public static function netBetween(string $from, string $to): float
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM revenue_ledger WHERE created_at BETWEEN :from AND :to'
        );
        $stmt->execute(['from' => $from, 'to' => $to]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $entryType = null, int $limit = 100, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($entryType !== null && $entryType !== '') {
            $where[] = 'entry_type = :type';
            $bind['type'] = $entryType;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM revenue_ledger WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM revenue_ledger WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }
}
