<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — Central log aggregation: write, search, filter, trace by
 * correlation id, and retention purging.
 */
final class LogAggregationService
{
    public static function write(string $logType, string $level, string $message, ?string $correlationId = null, ?array $context = null): void
    {
        SystemLog::write($logType, $level, $message, $correlationId, $context);
    }

    public static function app(string $message, string $level = 'info', ?array $context = null, ?string $correlationId = null): void
    {
        self::write('app', $level, $message, $correlationId, $context);
    }

    public static function error(string $message, ?array $context = null, ?string $correlationId = null): void
    {
        self::write('error', 'error', $message, $correlationId, $context);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $logType = null, ?string $level = null, int $limit = 100, int $offset = 0): array
    {
        return SystemLog::list($logType, $level, $limit, $offset);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function search(string $query, ?string $logType = null, ?string $level = null, int $limit = 100, int $offset = 0): array
    {
        return SystemLog::search($query, $logType, $level, $limit, $offset);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function trace(string $correlationId, int $limit = 200): array
    {
        return SystemLog::byCorrelation($correlationId, $limit);
    }

    /**
     * @return array<string, int>
     */
    public static function errorCountsSince(string $since): array
    {
        return SystemLog::errorCountsSince($since);
    }

    public static function purgeOlderThan(int $days): int
    {
        return SystemLog::purgeOlderThan($days);
    }
}
