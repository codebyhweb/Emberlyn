<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Moment;
use Emberlyn\Models\MomentCollection;
use Emberlyn\Models\Pair;
use Emberlyn\Services\MomentPresenter;
use Emberlyn\Services\Validator;

/**
 * Phase 3 — Collections: grouping memories into albums (Trips, Anniversaries…).
 */
final class CollectionsController
{
    /**
     * POST /collections/create
     */
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'title' => 'required|string|max:120',
            'description' => 'string|max:2000',
            'cover_image' => 'string|max:500',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $collection = MomentCollection::create([
            'pair_id' => (int) $pair['id'],
            'title' => trim((string) $data['title']),
            'description' => isset($data['description']) && (string) $data['description'] !== '' ? trim((string) $data['description']) : null,
            'cover_image' => $data['cover_image'] ?? null,
            'created_by' => (int) $request->user['id'],
        ]);

        Response::success(['collection' => MomentCollection::hydrate($collection)], 'Collection created.', 201);
    }

    /**
     * GET /collections/list
     */
    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $rows = MomentCollection::listForPair((int) $pair['id']);
        $collections = array_map([MomentCollection::class, 'hydrate'], $rows);
        Response::success(['collections' => $collections]);
    }

    /**
     * GET /collections/details/{id}
     */
    public function details(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        $collection = MomentCollection::findById($id);
        if ($collection === null || (int) $collection['pair_id'] !== (int) $pair['id']) {
            Response::error('Collection not found.', 'COLLECTION_NOT_FOUND', 404);
        }

        $result = Moment::listForPair([
            'pair_id' => (int) $pair['id'],
            'view' => 'collection',
            'collection_id' => $id,
            'limit' => 50,
        ]);
        $moments = MomentPresenter::many($result['rows'], (int) $request->user['id']);

        Response::success([
            'collection' => MomentCollection::hydrate($collection),
            'moments' => $moments,
            'has_more' => $result['has_more'],
        ]);
    }

    /**
     * POST /collections/add-moment  { collection_id, moment_id }
     */
    public function addMoment(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $collectionId = (int) ($data['collection_id'] ?? 0);
        $momentId = (int) ($data['moment_id'] ?? 0);
        if (!MomentCollection::belongsToPair($collectionId, (int) $pair['id'])
            || !Moment::belongsToPair($momentId, (int) $pair['id'])) {
            Response::error('Collection or moment not found.', 'NOT_FOUND', 404);
        }
        MomentCollection::addMoment($collectionId, $momentId);
        Response::success(null, 'Moment added to collection.');
    }

    /**
     * DELETE /collections/remove-moment  { collection_id, moment_id }
     */
    public function removeMoment(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $collectionId = (int) ($data['collection_id'] ?? 0);
        $momentId = (int) ($data['moment_id'] ?? 0);
        if (!MomentCollection::belongsToPair($collectionId, (int) $pair['id'])) {
            Response::error('Collection not found.', 'COLLECTION_NOT_FOUND', 404);
        }
        MomentCollection::removeMoment($collectionId, $momentId);
        Response::success(null, 'Moment removed from collection.');
    }

    /**
     * DELETE /collections/delete/{id}
     */
    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) $request->params['id'];
        if (!MomentCollection::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Collection not found.', 'COLLECTION_NOT_FOUND', 404);
        }
        MomentCollection::delete($id);
        Response::success(null, 'Collection deleted.');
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
            Response::error('You must be paired to use collections.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
