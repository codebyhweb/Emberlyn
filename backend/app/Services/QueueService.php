<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\QueueJob;
use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — Queue & worker management: monitor queues, retry jobs,
 * and inspect the notification/analytics/billing/email queues.
 */
final class QueueService
{
    public static function summary(): array
    {
        return QueueJob::summary();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $queue = null, ?string $status = null, int $limit = 50, int $offset = 0): array
    {
        return QueueJob::list($queue, $status, $limit, $offset);
    }

    public static function retry(int $jobId, int $adminId): void
    {
        QueueJob::retry($jobId);
        SystemLog::write('app', 'info', "Queue job retried: #{$jobId}", null, ['admin_id' => $adminId]);
        ActivityLogService::log($adminId, 'queue.retry', 'queue_job', $jobId, [], $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function retryFailed(string $queue = '', int $adminId = 0): int
    {
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            "SELECT id FROM queue_jobs WHERE status = 'failed'" . ($queue !== '' ? ' AND queue = :queue' : '') . ' LIMIT 500'
        );
        $bind = $queue !== '' ? ['queue' => $queue] : [];
        $stmt->execute($bind);
        $count = 0;
        foreach ($stmt->fetchAll() as $row) {
            QueueJob::retry((int) $row['id']);
            $count++;
        }
        SystemLog::write('app', 'info', "Retried {$count} failed queue jobs", null, ['queue' => $queue]);
        return $count;
    }

    /**
     * Enqueue a generic job (used by ops for manual scheduling).
     */
    public static function enqueue(string $jobType, string $queue = 'default', ?array $payload = null): array
    {
        return QueueJob::enqueue($jobType, $queue, $payload);
    }

    /**
     * Worker health: per-queue backlog + recent processing.
     *
     * @return array<string, mixed>
     */
    public static function workerHealth(): array
    {
        $summary = self::summary();
        $db = \Emberlyn\Config\Database::connection();
        $processed24h = (int) $db->query(
            "SELECT COUNT(*) FROM queue_jobs WHERE status IN ('succeeded','failed') AND processed_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        )->fetchColumn();
        return [
            'backlog' => $summary['backlog'],
            'failed_total' => $summary['failed_total'],
            'processed_24h' => $processed24h,
            'by_queue' => $summary['by_queue'],
        ];
    }
}
