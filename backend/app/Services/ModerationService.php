<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;
use Emberlyn\Models\AbuseReport;
use Emberlyn\Models\InvestigationCase;
use Emberlyn\Models\Message;
use Emberlyn\Models\ModerationAction;
use Emberlyn\Models\Moment;
use Emberlyn\Models\MomentComment;

/**
 * Phase 12 — Content moderation: queue + actions.
 */
final class ModerationService
{
    /**
     * Moderation queue: open reports + recent moderation actions.
     *
     * @return array<string, mixed>
     */
    public static function queue(array $params): array
    {
        $status = (string) ($params['status'] ?? 'open');
        $entityType = (string) ($params['entity_type'] ?? '');
        $limit = (int) ($params['limit'] ?? 50);

        $reports = AbuseReport::list($status, $entityType, $limit, 0);
        $history = ModerationAction::list($entityType !== '' ? $entityType : null, 50);

        return [
            'reports' => $reports['items'],
            'reports_total' => $reports['total'],
            'moderation_history' => $history,
            'open_reports' => AbuseReport::countOpen(),
        ];
    }

    /**
     * Apply a moderation action. Records it, optionally removes content and
     * escalates to an investigation case.
     */
    public static function takeAction(array $admin, string $entityType, int $entityId, string $action, ?string $reason = null): array
    {
        $allowed = (array) config('moderation.actions', []);
        if (!in_array($action, $allowed, true)) {
            Response::error('Invalid moderation action.', 'VALIDATION_ERROR', 422);
        }
        if (!in_array($entityType, (array) config('moderation.entity_types', []), true)) {
            Response::error('Invalid entity type.', 'VALIDATION_ERROR', 422);
        }

        ModerationAction::record((int) $admin['id'], $entityType, $entityId, $action, $reason);
        ActivityLogService::log(
            (int) $admin['id'],
            'moderation.' . $action,
            $entityType,
            $entityId,
            ['reason' => $reason],
            $_SERVER['REMOTE_ADDR'] ?? null
        );

        // Remove content physically.
        if ($action === 'remove') {
            self::deleteEntity($entityType, $entityId);
        }

        // Escalation creates an investigation case.
        if ($action === 'escalate' || $action === 'flag') {
            InvestigationCase::create([
                'case_type' => 'moderation',
                'related_entity_type' => $entityType,
                'related_entity_id' => $entityId,
                'assigned_admin_id' => (int) $admin['id'],
            ]);
        }

        return ['entity_type' => $entityType, 'entity_id' => $entityId, 'action' => $action];
    }

    private static function deleteEntity(string $entityType, int $entityId): void
    {
        switch ($entityType) {
            case 'moment':
                Moment::delete($entityId);
                break;
            case 'comment':
                MomentComment::delete($entityId);
                break;
            case 'message':
                Message::delete($entityId);
                break;
            default:
                // media / ai_message / user / couple are handled contextually.
                break;
        }
    }
}
