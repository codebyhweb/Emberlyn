<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AbuseReport;

/**
 * Phase 12 — Abuse reporting workflow.
 */
final class ReportService
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(array $params): array
    {
        return AbuseReport::list(
            isset($params['status']) ? (string) $params['status'] : null,
            isset($params['entity_type']) ? (string) $params['entity_type'] : null,
            (int) ($params['limit'] ?? 50),
            (int) ($params['offset'] ?? 0)
        );
    }

    public static function show(int $id): ?array
    {
        return AbuseReport::findById($id);
    }

    public static function updateStatus(int $id, string $status, ?int $adminId = null): void
    {
        AbuseReport::updateStatus($id, $status);
        if ($adminId !== null) {
            AbuseReport::assign($id, $adminId);
        }
    }

    public static function submit(int $reporterUserId, array $data): array
    {
        return AbuseReport::create([
            'reporter_user_id' => $reporterUserId,
            'reported_entity_type' => $data['reported_entity_type'],
            'reported_entity_id' => (int) $data['reported_entity_id'],
            'reason' => $data['reason'] ?? 'abuse',
            'details' => $data['details'] ?? null,
        ]);
    }
}
