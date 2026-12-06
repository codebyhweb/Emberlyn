<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\ModerationService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 12 — Content moderation queue & actions.
 */
final class ModerationController
{
    /**
     * GET /admin/moderation/queue
     */
    public function queue(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $params = [
            'status' => (string) $request->input('status', ''),
            'entity_type' => (string) $request->input('entity_type', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(ModerationService::queue($params));
    }

    /**
     * POST /admin/moderation/action  {entity_type, entity_id, action, reason}
     */
    public function action(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $result = ModerationService::takeAction(
            $request->admin,
            (string) $request->input('entity_type'),
            (int) $request->input('entity_id'),
            (string) $request->input('action'),
            (string) $request->input('reason', '') !== '' ? (string) $request->input('reason', '') : null
        );
        Response::success($result);
    }
}
