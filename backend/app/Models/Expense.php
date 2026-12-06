<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class Expense
{
    public const SPLIT_EQUAL = 'equal';
    public const SPLIT_PERCENTAGE = 'percentage';
    public const SPLIT_FIXED = 'fixed';
    public const SPLIT_SINGLE = 'single';

    /**
     * Create an expense and its split rows.
     *
     * @param array<int, array{user_id: int, percentage: ?float, amount: ?float}> $splits
     */
    public static function create(array $data, array $splits): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO expenses (uuid, pair_id, title, description, amount, currency, category, paid_by, split_type, expense_date, receipt_url, tags, created_at, updated_at)
             VALUES (:uuid, :pair_id, :title, :description, :amount, :currency, :category, :paid_by, :split_type, :expense_date, :receipt_url, :tags, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'USD',
            'category' => $data['category'] ?? 'other',
            'paid_by' => $data['paid_by'],
            'split_type' => $data['split_type'] ?? self::SPLIT_EQUAL,
            'expense_date' => $data['expense_date'],
            'receipt_url' => $data['receipt_url'] ?? null,
            'tags' => isset($data['tags']) && is_array($data['tags']) ? json_encode($data['tags']) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $db->lastInsertId();
        self::replaceSplits($id, $splits);
        return self::findById($id);
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, u.name AS paid_by_name FROM expenses e
             LEFT JOIN users u ON u.id = e.paid_by
             WHERE e.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM expenses WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields, ?array $splits): ?array
    {
        $allowed = ['title', 'description', 'amount', 'currency', 'category', 'paid_by', 'split_type', 'expense_date', 'receipt_url'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if (array_key_exists('tags', $fields)) {
            $sets[] = 'tags = :tags';
            $bind['tags'] = is_array($fields['tags']) ? json_encode($fields['tags']) : $fields['tags'];
        }
        if ($sets !== []) {
            Database::connection()->prepare(
                'UPDATE expenses SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id'
            )->execute($bind);
        }
        if ($splits !== null) {
            self::replaceSplits($id, $splits);
        }
        return self::findById($id);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM expenses WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Filtered expense list for a pair (newest first).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(array $params): array
    {
        $where = ['e.pair_id = :pair_id'];
        $bind = ['pair_id' => (int) $params['pair_id']];

        if (!empty($params['from'])) {
            $where[] = 'e.expense_date >= :from';
            $bind['from'] = $params['from'];
        }
        if (!empty($params['to'])) {
            $where[] = 'e.expense_date <= :to';
            $bind['to'] = $params['to'];
        }
        if (!empty($params['category']) && $params['category'] !== 'all') {
            $where[] = 'e.category = :category';
            $bind['category'] = $params['category'];
        }
        if (!empty($params['paid_by'])) {
            $where[] = 'e.paid_by = :paid_by';
            $bind['paid_by'] = (int) $params['paid_by'];
        }
        if (!empty($params['search'])) {
            $where[] = '(e.title LIKE :search OR e.description LIKE :search2)';
            $bind['search'] = '%' . $params['search'] . '%';
            $bind['search2'] = '%' . $params['search'] . '%';
        }

        $limit = max(1, min((int) ($params['limit'] ?? 100), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));

        $sql = 'SELECT e.*, u.name AS paid_by_name
                FROM expenses e
                LEFT JOIN users u ON u.id = e.paid_by
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY e.expense_date DESC, e.id DESC
                LIMIT :limit OFFSET :offset';

        $stmt = Database::connection()->prepare($sql);
        foreach ($bind as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Replace an expense's split rows.
     *
     * @param array<int, array{user_id: int, percentage: ?float, amount: ?float}> $splits
     */
    public static function replaceSplits(int $expenseId, array $splits): void
    {
        $db = Database::connection();
        $db->prepare('DELETE FROM expense_splits WHERE expense_id = :expense_id')->execute(['expense_id' => $expenseId]);
        $stmt = $db->prepare(
            'INSERT INTO expense_splits (expense_id, user_id, percentage, amount)
             VALUES (:expense_id, :user_id, :percentage, :amount)'
        );
        foreach ($splits as $split) {
            $stmt->execute([
                'expense_id' => $expenseId,
                'user_id' => $split['user_id'],
                'percentage' => $split['percentage'] ?? null,
                'amount' => $split['amount'] ?? null,
            ]);
        }
    }

    /**
     * Total spend + expense count for a pair within a window (reports).
     *
     * @return array{total: float, count: int}
     */
    public static function totalsForPairBetween(int $pairId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS cnt
             FROM expenses WHERE pair_id = :pair_id AND expense_date BETWEEN :from AND :to'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        $row = $stmt->fetch();
        return ['total' => (float) ($row['total'] ?? 0), 'count' => (int) ($row['cnt'] ?? 0)];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $splits
     * @return array<string, mixed>
     */
    public static function hydrate(array $row, array $splits = [], ?int $myUserId = null): array
    {
        $myShare = null;
        if ($myUserId !== null) {
            foreach ($splits as $split) {
                if ((int) $split['user_id'] === $myUserId) {
                    $myShare = $split['amount'] !== null ? (float) $split['amount'] : null;
                    break;
                }
            }
        }
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'pair_id' => (int) $row['pair_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'amount' => (float) $row['amount'],
            'currency' => $row['currency'],
            'category' => $row['category'],
            'paid_by' => (int) $row['paid_by'],
            'paid_by_name' => $row['paid_by_name'] ?? null,
            'split_type' => $row['split_type'],
            'expense_date' => $row['expense_date'],
            'receipt_url' => $row['receipt_url'],
            'tags' => $row['tags'] !== null && $row['tags'] !== '' ? json_decode($row['tags'], true) : [],
            'splits' => $splits,
            'my_share' => $myShare,
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
        ];
    }

    public static function toIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s', (string) $value);
        if ($dt === false) {
            $dt = new \DateTime((string) $value);
        }
        return $dt->format('c');
    }
}
