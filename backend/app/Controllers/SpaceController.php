<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Space;

/**
 * Space settings — the creator of a space can set its details
 * (name, anniversary date). The dashboard reads these to show
 * real "days together" data instead of demo numbers.
 */
final class SpaceController
{
    private static function payload(array $space, int $userId): array
    {
        return [
            'id' => (int) $space['id'],
            'uuid' => $space['uuid'],
            'name' => $space['name'],
            'code' => $space['code'],
            'pair_id' => $space['pair_id'] !== null ? (int) $space['pair_id'] : null,
            'created_by' => (int) $space['created_by'],
            'anniversary_date' => $space['anniversary_date'] ?? null,
            'created_at' => $space['created_at'],
            'is_creator' => (int) $space['created_by'] === (int) $userId,
        ];
    }

    /**
     * GET /space/settings?space_id=
     */
    public function settings(Request $request): void
    {
        $space = $this->resolveSpace($request);
        if ($space === null) {
            return;
        }
        Response::success(['space' => self::payload($space, (int) $request->user['id'])]);
    }

    /**
     * PUT /space/settings  { space_id, name?, anniversary_date? }
     */
    public function updateSettings(Request $request): void
    {
        $space = $this->resolveSpace($request);
        if ($space === null) {
            return;
        }

        // Only the creator can change these details.
        if ((int) $space['created_by'] !== (int) $request->user['id']) {
            Response::error('Only the space creator can edit these details.', 'FORBIDDEN', 403);
            return;
        }

        $fields = [];

        $name = $request->input('name');
        if (is_string($name)) {
            $name = trim($name);
            if ($name === '' || mb_strlen($name) > 120) {
                Response::error('Space name must be 1–120 characters.', 'VALIDATION_ERROR', 422);
                return;
            }
            $fields['name'] = $name;
        }

        $anniversary = $request->input('anniversary_date');
        if (is_string($anniversary)) {
            $anniversary = trim($anniversary);
            if ($anniversary !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $anniversary)) {
                Response::error('Anniversary date must be YYYY-MM-DD.', 'VALIDATION_ERROR', 422);
                return;
            }
            $fields['anniversary_date'] = $anniversary;
        }

        $updated = Space::updateSettings((int) $space['id'], $fields);
        Response::success(['space' => self::payload($updated, (int) $request->user['id'])], 'Space updated.');
    }

    private function resolveSpace(Request $request): ?array
    {
        $spaceId = (int) ($request->input('space_id') ?? 0);
        if ($spaceId <= 0) {
            Response::error('space_id is required.', 'VALIDATION_ERROR', 422);
            return null;
        }
        if (!Space::isMember($spaceId, (int) $request->user['id'])) {
            Response::error('Space not found.', 'NOT_FOUND', 404);
            return null;
        }
        $space = Space::findById($spaceId);
        if ($space === null) {
            Response::error('Space not found.', 'NOT_FOUND', 404);
            return null;
        }
        return $space;
    }
}
