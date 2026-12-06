<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 15 — Generic queue job ledger (notifications/ai/analytics/billing/email).
 */
final class QueueJob
{
    public const QUEUES = ['notifications', 'ai', 'analytics', 'billing', 'email', 'default'];
    public const STATUSES = ['queued', 'processing', 'succeeded', 'failed', 'retrying'];

    public static function enqueue(string $jobType, string $queue = 'default', ?array $payload = null, int $maxAttempts = 3, ?string $availableAt = null): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO queue_jobs (uuid, job_type, queue, payload, status, max_attempts, available_at)
             VALUES (:uuid, :job_type, :queue, :payload, :status, :max_attempts, :available_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'job_type' => $jobType,
            'queue' => in_array($queue, self::QUEUES, true) ? $queue : 'default',
            'payload' => $payload !== null ? json_encode($payload) : null,
            'status' => 'queued',
            'max_attempts' => max(1, $maxAttempts),
            'available_at' => $availableAt ?? date('Y-m-d H:i:s'),
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM queue_jobs WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : self::hydrate($row);
    }

    public static function mark(int $id, string $status, ?string $error = null): void
    {
        Database::connection()->prepare(
            'UPDATE queue_jobs SET status = :status, error = :error, processed_at = NOW(), attempts = attempts + 1 WHERE id = :id'
        )->execute(['id' => $id, 'status' => $status, 'error' => $error]);
    }

    public static function retry(int $id): void
    {
        Database::connection()->prepare(
            "UPDATE queue_jobs SET status = 'queued', error = NULL, available_at = NOW(), processed_at = NULL WHERE id = :id"
        )->execute(['id' => $id]);
    }

    /**
     * @return array{by_queue: array<string, array{queued: int, processing: int, failed: int, total: int}>, backlog: int, failed_total: int}
     */
    public static function summary(): array
    {
        $db = Database::connection();
        $byQueue = [];
        foreach (self::QUEUES as $queue) {
            $stmt = $db->prepare(
                'SELECT status, COUNT(*) AS total FROM queue_jobs WHERE queue = :queue GROUP BY status'
            );
            $stmt->execute(['queue' => $queue]);
            $counts = ['queued' => 0, 'processing' => 0, 'succeeded' => 0, 'failed' => 0, 'retrying' => 0, 'total' => 0];
            foreach ($stmt->fetchAll() as $row) {
                $counts[$row['status']] = (int) $row['total'];
                $counts['total'] += (int) $row['total'];
            }
            $byQueue[$queue] = $counts;
        }
        $backlog = (int) $db->query("SELECT COUNT(*) FROM queue_jobs WHERE status IN ('queued','retrying') AND available_at <= NOW()")->fetchColumn();
        $failed = (int) $db->query("SELECT COUNT(*) FROM queue_jobs WHERE status = 'failed'")->fetchColumn();
        return ['by_queue' => $byQueue, 'backlog' => $backlog, 'failed_total' => $failed];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $queue = null, ?string $status = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($queue !== null && $queue !== '') {
            $where[] = 'queue = :queue';
            $bind['queue'] = $queue;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'status = :status';
            $bind['status'] = $status;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM queue_jobs WHERE ' . implode(' AND ', $where));
        $count->execute($bind);
        $stmt = Database::connection()->prepare(
            'SELECT * FROM queue_jobs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return ['items' => array_map(static fn (array $r) => self::hydrate($r), $stmt->fetchAll()), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $payload = json_decode((string) $row['payload'], true);
        return [
            'id' => (int) $row['id'],
            'uuid' => $row['uuid'],
            'job_type' => $row['job_type'],
            'queue' => $row['queue'],
            'payload' => is_array($payload) ? $payload : null,
            'status' => $row['status'],
            'attempts' => (int) $row['attempts'],
            'max_attempts' => (int) $row['max_attempts'],
            'available_at' => $row['available_at'],
            'processed_at' => $row['processed_at'],
            'error' => $row['error'],
            'created_at' => $row['created_at'],
        ];
    }
}
