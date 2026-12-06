<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AdminNote;

/**
 * Phase 12 — Internal admin notes.
 */
final class AdminNotesService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForTarget(string $targetType, int $targetId): array
    {
        return AdminNote::listForTarget($targetType, $targetId);
    }

    public static function create(int $adminId, string $targetType, int $targetId, string $note, string $visibility = 'internal'): array
    {
        $created = AdminNote::create([
            'admin_id' => $adminId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'note' => $note,
            'visibility' => in_array($visibility, ['internal', 'public'], true) ? $visibility : 'internal',
        ]);
        ActivityLogService::log($adminId, 'notes.create', $targetType, $targetId, ['note_id' => (int) $created['id']], $_SERVER['REMOTE_ADDR'] ?? null);
        return $created;
    }
}
