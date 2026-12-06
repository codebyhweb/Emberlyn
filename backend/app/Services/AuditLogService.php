<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\VaultAccessLog;

/**
 * Thin wrapper over the vault audit log for the controller layer.
 */
final class AuditLogService
{
    public static function log(int $userId, string $action, ?int $itemId = null): void
    {
        VaultAccessLog::record($userId, $action, $itemId, $_SERVER['REMOTE_ADDR'] ?? null);
    }

    public static function denied(int $userId, ?int $itemId = null): void
    {
        self::log($userId, 'denied', $itemId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recentForCouple(int $userAId, int $userBId, int $limit = 100): array
    {
        return VaultAccessLog::listForPair($userAId, $userBId, $limit);
    }
}
