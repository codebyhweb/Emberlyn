<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AdminNote;
use Emberlyn\Models\InvestigationCase;
use Emberlyn\Models\ModerationAction;

/**
 * Phase 12 — Investigation case management.
 */
final class CaseManagementService
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(array $params): array
    {
        return InvestigationCase::list(
            isset($params['status']) ? (string) $params['status'] : null,
            isset($params['case_type']) ? (string) $params['case_type'] : null,
            (int) ($params['limit'] ?? 50),
            (int) ($params['offset'] ?? 0)
        );
    }

    public static function create(array $admin, array $data): array
    {
        $case = InvestigationCase::create([
            'case_type' => $data['case_type'] ?? 'other',
            'related_entity_type' => $data['related_entity_type'] ?? null,
            'related_entity_id' => isset($data['related_entity_id']) ? (int) $data['related_entity_id'] : null,
            'assigned_admin_id' => isset($data['assigned_admin_id']) ? (int) $data['assigned_admin_id'] : (int) $admin['id'],
        ]);
        ActivityLogService::log((int) $admin['id'], 'cases.create', 'investigation_case', (int) $case['id'], $data, $_SERVER['REMOTE_ADDR'] ?? null);
        return $case;
    }

    public static function show(int $id): array
    {
        $case = InvestigationCase::findById($id);
        if ($case === null) {
            return ['case' => null];
        }
        $entityType = $case['related_entity_type'];
        $entityId = (int) $case['related_entity_id'];
        return [
            'case' => $case,
            'moderation_history' => $entityType !== null && $entityId > 0 ? ModerationAction::historyForEntity((string) $entityType, $entityId) : [],
            'notes' => AdminNote::listForTarget('case', $id),
        ];
    }

    public static function update(int $id, string $status, ?int $assignedAdminId = null): void
    {
        InvestigationCase::updateStatus($id, $status);
        if ($assignedAdminId !== null) {
            InvestigationCase::assign($id, $assignedAdminId);
        }
    }
}
