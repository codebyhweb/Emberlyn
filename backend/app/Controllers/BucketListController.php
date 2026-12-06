<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\BucketListItem;
use Emberlyn\Models\Pair;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 5 — Couple bucket list.
 */
final class BucketListController
{
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:5000',
            'target_date' => 'date',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $item = BucketListItem::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'target_date' => $data['target_date'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);

        Response::success(['item' => BucketListItem::hydrate($item)], 'Bucket list item added.', 201);
    }

    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $items = BucketListItem::listForPair((int) $pair['id']);
        Response::success(['items' => $items]);
    }

    public function update(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!BucketListItem::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Bucket list item not found.', 'BUCKET_ITEM_NOT_FOUND', 404);
        }
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'string|max:190',
            'description' => 'string|max:5000',
            'target_date' => 'date',
            'status' => 'in:planned,in_progress,completed',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        foreach (['title', 'description', 'target_date', 'status'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        $updated = BucketListItem::update($id, $fields);
        Response::success(['item' => BucketListItem::hydrate($updated)], 'Item updated.');
    }

    /**
     * POST /bucket-list/complete  { id, completed_note? }
     */
    public function complete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0 || !BucketListItem::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Bucket list item not found.', 'BUCKET_ITEM_NOT_FOUND', 404);
        }
        $note = isset($data['completed_note']) && trim((string) $data['completed_note']) !== ''
            ? trim((string) $data['completed_note'])
            : null;

        $item = BucketListItem::complete($id, (int) $request->user['id'], $note);
        GamificationService::completeBucket((int) $pair['id']);

        Response::success(['item' => BucketListItem::hydrate($item)], 'Dream checked off! 🎉', 201);
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use the bucket list.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
