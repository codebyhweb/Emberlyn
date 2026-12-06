<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Services\AdminNotesService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 12 — Internal admin notes attached to any entity.
 */
final class AdminNotesController
{
    /**
     * GET /admin/notes?target_type=&target_id=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $targetType = (string) $request->input('target_type', 'user');
        $targetId = (int) $request->input('target_id', 0);
        Response::success(['notes' => AdminNotesService::listForTarget($targetType, $targetId)]);
    }

    /**
     * POST /admin/notes/create  {target_type, target_id, note, visibility}
     */
    public function create(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'content.moderation');
        $note = AdminNotesService::create(
            (int) $request->admin['id'],
            (string) $request->input('target_type', 'user'),
            (int) $request->input('target_id', 0),
            (string) $request->input('note'),
            (string) $request->input('visibility', 'internal')
        );
        Response::success(['message' => 'Note added', 'note' => $note]);
    }
}
