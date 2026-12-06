<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AdminActivityLog;

/**
 * Phase 11 — Admin activity audit trail.
 */
final class ActivityLogService
{
    public static function log(?int $adminId, string $action, ?string $targetType = null, ?int $targetId = null, ?array $metadata = null, ?string $ip = null): void
    {
        AdminActivityLog::record($adminId, $action, $targetType, $targetId, $metadata, $ip);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $action = null, ?int $adminId = null, int $limit = 50, int $offset = 0): array
    {
        return AdminActivityLog::list($action, $adminId, $limit, $offset);
    }
}
