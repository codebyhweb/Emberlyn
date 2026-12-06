<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\QueueService;

/**
 * Phase 15 — Queue & worker management (admin).
 */
final class QueueController
{
    /**
     * GET /admin/queue?queue=&status=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $queue = (string) $request->input('queue', '');
        $status = (string) $request->input('status', '');
        $data = QueueService::list($queue !== '' ? $queue : null, $status !== '' ? $status : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0));
        $data['summary'] = QueueService::summary();
        $data['worker_health'] = QueueService::workerHealth();
        Response::success($data);
    }

    /**
     * POST /admin/queue/retry  {id}
     */
    public function retry(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $id = (int) $request->input('id');
        QueueService::retry($id, (int) $request->admin['id']);
        Response::success(['message' => 'Job requeued.', 'id' => $id]);
    }

    /**
     * POST /admin/queue/retry-failed  {queue?}
     */
    public function retryFailed(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'monitoring.view');
        $queue = (string) $request->input('queue', '');
        $count = QueueService::retryFailed($queue, (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'queue.retry_failed', 'queue', null, ['count' => $count, 'queue' => $queue], $request->ip());
        Response::success(['message' => 'Retried ' . $count . ' failed jobs.', 'count' => $count]);
    }
}
