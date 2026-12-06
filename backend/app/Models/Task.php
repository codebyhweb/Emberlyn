<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;
use PDO;

final class Task
{
    public const TYPE_PERSONAL = 'personal';
    public const TYPE_SHARED = 'shared';
    public const TYPE_RECURRING = 'recurring';
    public const TYPE_EVENT = 'event';
    public const TYPE_GOAL = 'goal';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_ARCHIVED = 'archived';

    public const PRIORITY_LOW = 'low';
    public const PRIORITY_MEDIUM = 'medium';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_CRITICAL = 'critical';

    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO tasks (uuid, pair_id, task_type, title, description, assigned_to, created_by, priority, category, status, due_date, due_time, reminder_time, recurrence_rule, sort_order, created_at, updated_at)
             VALUES (:uuid, :pair_id, :task_type, :title, :description, :assigned_to, :created_by, :priority, :category, :status, :due_date, :due_time, :reminder_time, :recurrence_rule, :sort_order, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $data['pair_id'],
            'task_type' => $data['task_type'] ?? self::TYPE_SHARED,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? null,
            'created_by' => $data['created_by'],
            'priority' => $data['priority'] ?? self::PRIORITY_MEDIUM,
            'category' => $data['category'] ?? null,
            'status' => self::STATUS_PENDING,
            'due_date' => $data['due_date'] ?? null,
            'due_time' => $data['due_time'] ?? null,
            'reminder_time' => $data['reminder_time'] ?? null,
            'recurrence_rule' => $data['recurrence_rule'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.*, u.name AS assignee_name FROM tasks t
             LEFT JOIN users u ON u.id = t.assigned_to
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToPair(int $id, int $pairId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM tasks WHERE id = :id AND pair_id = :pair_id LIMIT 1');
        $stmt->execute(['id' => $id, 'pair_id' => $pairId]);
        return $stmt->fetch() !== false;
    }

    public static function update(int $id, array $fields): ?array
    {
        $allowed = ['title', 'description', 'assigned_to', 'priority', 'category', 'status', 'due_date', 'due_time', 'reminder_time', 'recurrence_rule', 'task_type'];
        $sets = [];
        $bind = ['id' => $id];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields)) {
                $sets[] = $key . ' = :' . $key;
                $bind[$key] = $fields[$key];
            }
        }
        if ($sets !== []) {
            $sql = 'UPDATE tasks SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = :id';
            Database::connection()->prepare($sql)->execute($bind);
        }
        return self::findById($id);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM tasks WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Mark a task complete (with optional next due_date for recurring tasks).
     */
    public static function markCompleted(int $id, ?string $nextDueDate): ?array
    {
        $stmt = Database::connection()->prepare(
            'UPDATE tasks
             SET status = :status, completed_at = NOW(), due_date = :next_due, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'status' => self::STATUS_COMPLETED,
            'next_due' => $nextDueDate,
            'id' => $id,
        ]);
        return self::findById($id);
    }

    /**
     * Re-activate a recurring task for its next occurrence.
     */
    public static function reactivate(int $id, string $nextDueDate): ?array
    {
        $stmt = Database::connection()->prepare(
            'UPDATE tasks
             SET status = :status, due_date = :next_due, completed_at = NULL, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute(['status' => self::STATUS_PENDING, 'next_due' => $nextDueDate, 'id' => $id]);
        return self::findById($id);
    }

    public static function setStatus(int $id, string $status): ?array
    {
        $stmt = Database::connection()->prepare(
            'UPDATE tasks SET status = :status, completed_at = IF(:status_2 = :completed, NOW(), NULL), updated_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['status' => $status, 'status_2' => $status, 'completed' => self::STATUS_COMPLETED, 'id' => $id]);
        return self::findById($id);
    }

    /**
     * Filtered list for a pair.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForPair(array $params): array
    {
        $pairId = (int) $params['pair_id'];
        $where = ['t.pair_id = :pair_id'];
        $bind = ['pair_id' => $pairId];

        $status = $params['status'] ?? null;
        if (is_string($status) && $status !== '' && $status !== 'all') {
            if (str_contains($status, ',')) {
                $placeholders = [];
                foreach (array_map('trim', explode(',', $status)) as $i => $part) {
                    $key = 'status_' . $i;
                    $placeholders[] = ':' . $key;
                    $bind[$key] = $part;
                }
                $where[] = 't.status IN (' . implode(',', $placeholders) . ')';
            } else {
                $where[] = 't.status = :status';
                $bind['status'] = $status;
            }
        } elseif (empty($params['include_completed'])) {
            $where[] = "t.status IN ('pending', 'in_progress')";
        }

        if (!empty($params['category'])) {
            $where[] = 't.category = :category';
            $bind['category'] = $params['category'];
        }
        if (!empty($params['priority'])) {
            $where[] = 't.priority = :priority';
            $bind['priority'] = $params['priority'];
        }
        if (!empty($params['assigned_to'])) {
            $where[] = 't.assigned_to = :assigned_to';
            $bind['assigned_to'] = (int) $params['assigned_to'];
        }
        if (!empty($params['search'])) {
            $where[] = '(t.title LIKE :search OR t.description LIKE :search2)';
            $bind['search'] = '%' . $params['search'] . '%';
            $bind['search2'] = '%' . $params['search'] . '%';
        }
        if (!empty($params['due_from'])) {
            $where[] = 't.due_date >= :due_from';
            $bind['due_from'] = $params['due_from'];
        }
        if (!empty($params['due_to'])) {
            $where[] = 't.due_date <= :due_to';
            $bind['due_to'] = $params['due_to'];
        }

        $limit = max(1, min((int) ($params['limit'] ?? 100), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));

        $sql = 'SELECT t.*, u.name AS assignee_name
                FROM tasks t
                LEFT JOIN users u ON u.id = t.assigned_to
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY FIELD(t.status, \'pending\', \'in_progress\', \'completed\', \'archived\'),
                         FIELD(t.priority, \'critical\', \'high\', \'medium\', \'low\'),
                         t.due_date IS NULL, t.due_date ASC, t.id DESC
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
     * Open (non-completed, non-archived) tasks for a pair, optionally due on a day.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function openForPair(int $pairId, ?string $date = null): array
    {
        $where = ['pair_id = :pair_id', "status IN ('pending', 'in_progress')"];
        $bind = ['pair_id' => $pairId];
        if ($date !== null) {
            $where[] = 'due_date = :date';
            $bind['date'] = $date;
        }
        $stmt = Database::connection()->prepare(
            'SELECT t.*, u.name AS assignee_name FROM tasks t
             LEFT JOIN users u ON u.id = t.assigned_to
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY FIELD(priority, \'critical\', \'high\', \'medium\', \'low\'), due_date IS NULL, due_date ASC'
        );
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * Distinct days with a completed task (task streak).
     *
     * @return array<int, string>
     */
    public static function distinctCompletedDatesForPair(int $pairId, int $days): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT DATE(completed_at) FROM tasks
             WHERE pair_id = :pair_id AND status = :status
               AND completed_at >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
             ORDER BY DATE(completed_at) DESC'
        );
        $stmt->bindValue('pair_id', $pairId, PDO::PARAM_INT);
        $stmt->bindValue('status', self::STATUS_COMPLETED, PDO::PARAM_STR);
        $stmt->bindValue('days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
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
            'pair_id' => (int) $row['pair_id'],
            'task_type' => $row['task_type'],
            'title' => $row['title'],
            'description' => $row['description'],
            'assigned_to' => $row['assigned_to'] !== null ? (int) $row['assigned_to'] : null,
            'assignee_name' => $row['assignee_name'] ?? null,
            'created_by' => (int) $row['created_by'],
            'priority' => $row['priority'],
            'category' => $row['category'],
            'status' => $row['status'],
            'due_date' => $row['due_date'],
            'due_time' => $row['due_time'],
            'reminder_time' => self::toIso($row['reminder_time']),
            'recurrence_rule' => $row['recurrence_rule'],
            'completed_at' => self::toIso($row['completed_at']),
            'sort_order' => (int) $row['sort_order'],
            'created_at' => self::toIso($row['created_at']),
            'updated_at' => self::toIso($row['updated_at']),
            'attachments' => [],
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
